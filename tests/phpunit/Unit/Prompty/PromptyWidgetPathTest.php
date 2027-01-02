<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyPathControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the path widget.
 *
 * Each test runs in a directory of its own, which is the working directory.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:path')]
final class PromptyWidgetPathTest extends PromptyTestCase {

  /**
   * The files of the working directory.
   */
  protected const array FILES = ['menus/summer.txt', 'menus/Spring.txt', 'menus/sunday/brunch.txt', 'menus/.draft.txt', 'menus/.old/soup.txt', 'orders/table 7.txt'];

  /**
   * The working directory of the test.
   */
  protected string $directory;

  /**
   * The working directory to return to.
   */
  protected string $previousDirectory;

  /**
   * The environment variables that name the home directory.
   *
   * @var array<string, string|false>
   */
  protected array $home;

  protected function setUp(): void {
    parent::setUp();

    $this->home = ['HOME' => getenv('HOME'), 'USERPROFILE' => getenv('USERPROFILE')];
    $this->previousDirectory = (string) getcwd();
    $this->directory = dirname(__DIR__, 4) . '/.artifacts/tmp/path-' . bin2hex(random_bytes(6));

    foreach (self::FILES as $file) {
      $this->createFile($file);
    }

    chdir($this->directory);
  }

  protected function tearDown(): void {
    chdir($this->previousDirectory);

    foreach ($this->home as $name => $value) {
      putenv($value === FALSE ? $name : $name . '=' . $value);
    }

    $entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($entries as $entry) {
      $this->assertInstanceOf(\SplFileInfo::class, $entry);
      $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }

    rmdir($this->directory);

    parent::tearDown();
  }

  /**
   * Create an empty file, with its directory, in the directory of the test.
   */
  protected function createFile(string $file): void {
    $path = $this->directory . '/' . $file;

    if (!is_dir(dirname($path))) {
      mkdir(dirname($path), 0777, TRUE);
    }

    file_put_contents($path, '');
  }

  /**
   * Tests that plain mode lists whole paths, because a line replaces a default.
   */
  #[DataProvider('dataProviderPlain')]
  public function testPlain(array $args, string $lines, string $answer, string $question): void {
    putenv('HOME=' . $this->directory . '/orders');

    $r = $this->runPath($lines, $args, ['plain' => TRUE]);

    $this->assertSame($answer, str_replace($this->normalize($this->directory), '', $this->normalize($r['result'])));
    $this->assertSame($question, $this->normalize($r['output']));
  }

  public static function dataProviderPlain(): \Iterator {
    yield 'working directory' => [[], "menus/summer.txt\n", 'menus/summer.txt', "Menu file\nSuggestions: menus/, orders/\nEnter text: \n\n"];
    yield 'default directory' => [['default' => './menus/'], "\n", './menus/', "Menu file\nSuggestions: ./menus/Spring.txt, ./menus/summer.txt, ./menus/sunday/\nEnter text [./menus/]: \n\n"];
    yield 'default file' => [['default' => 'menus/summer.txt', 'scroll' => 1], "menus/Spring.txt\n", 'menus/Spring.txt', "Menu file\nSuggestions: menus/Spring.txt, 2 more\nEnter text [menus/summer.txt]: \n\n"];
    yield 'directories only' => [['default' => 'menus/', 'directories_only' => TRUE], "\n", 'menus/', "Menu file\nSuggestions: menus/sunday/\nEnter text [menus/]: \n\n"];
    yield 'home directory' => [['default' => '~/'], "~/table 7.txt\n", '/orders/table 7.txt', "Menu file\nSuggestions: ~/table 7.txt\nEnter text [~/]: \n\n"];
    yield 'missing directory' => [['default' => 'soups/'], "\n", 'soups/', "Menu file\nEnter text [soups/]: \n\n"];
  }

  /**
   * Run the path widget with injected keystrokes.
   *
   * @param string $keystrokes
   *   Raw keystroke bytes to feed.
   * @param array<string, mixed> $args
   *   Further named arguments for path().
   * @param array<string, mixed> $config
   *   Prompty configuration overrides.
   *
   * @return array{result: mixed, output: string}
   *   The widget return value and captured output.
   */
  protected function runPath(string $keystrokes, array $args = [], array $config = []): array {
    return $this->promptyRun(static fn(): mixed => self::askStep([], 'path', 'Menu file', ...$args), $keystrokes, $config);
  }

  /**
   * Return the rows of the input and the entries, drawn before the answer.
   *
   * @param string $output
   *   ANSI-stripped widget output.
   *
   * @return list<string>
   *   The rows, with '/' for the separator of the platform.
   */
  protected function lastRows(string $output): array {
    $frames = explode("\r", $output);
    $this->assertGreaterThan(1, count($frames));
    $lines = explode("\n", rtrim($frames[count($frames) - 2], "\n"));

    return str_replace(DIRECTORY_SEPARATOR, '/', array_slice($lines, 2, -1));
  }

  /**
   * Replace the separator of the platform with '/'.
   */
  protected function normalize(mixed $answer): string {
    $this->assertIsString($answer);

    return str_replace(DIRECTORY_SEPARATOR, '/', $answer);
  }

  #[DataProvider('dataProviderAnswer')]
  public function testAnswer(string $keystrokes, array $args, string $expected): void {
    $r = $this->runPath($keystrokes . self::KEY_ENTER, $args);

    $this->assertSame($expected, $this->normalize($r['result']));
    $this->assertStringEndsWith("\r+  Menu file\n" . '|  ' . $expected . "\n|\n", str_replace(DIRECTORY_SEPARATOR, '/', $r['output']));
  }

  public static function dataProviderAnswer(): \Iterator {
    $tab = self::KEY_TAB;
    $down = self::KEY_DOWN;

    yield 'typed path that does not exist' => ['menus/winter.txt', [], 'menus/winter.txt'];
    yield 'typed prefix of an entry is taken as typed' => ['menus/su', [], 'menus/su'];
    yield 'empty' => ['', [], ''];
    yield 'placeholder is not an answer' => ['', ['placeholder' => './menus/'], ''];
    yield 'focused entry' => ['menus/su' . $down, [], 'menus/summer.txt'];
    yield 'focused directory' => ['menus/su' . $down . $down, [], 'menus/sunday/'];
    yield 'tab completes the first entry' => ['menus/su' . $tab, [], 'menus/summer.txt'];
    yield 'tab completes the focused entry' => ['menus/su' . $down . $down . $tab, [], 'menus/sunday/'];
    yield 'tab opens a directory' => ['m' . $tab . 'sun' . $tab . 'b' . $tab, [], 'menus/sunday/brunch.txt'];
    yield 'tab takes the case of the entry' => ['MEN' . $tab . 'SUM' . $tab, [], 'menus/summer.txt'];
    yield 'tab with no entry does nothing' => ['menus/zz' . $tab, [], 'menus/zz'];
    yield 'tab replaces the text after the cursor' => ['menus/su' . self::KEY_LEFT . $tab, [], 'menus/summer.txt'];
    yield 'typing goes on after a completed name' => ['menus/sum' . $tab . '.bak', [], 'menus/summer.txt.bak'];
    yield 'entry with a space' => ['orders/t' . $tab, [], 'orders/table 7.txt'];
    yield 'parent directory' => ['menus/../ord' . $tab, [], 'menus/../orders/'];
    yield 'default' => ['', ['default' => './menus/'], './menus/'];
    yield 'typing adds to a default directory' => ['su' . $tab, ['default' => './menus/'], './menus/summer.txt'];
    yield 'typing replaces a default file' => ['orders/x', ['default' => './menus/summer.txt'], 'orders/x'];
    yield 'tab completes a default' => [$tab, ['default' => 'menus/sum'], 'menus/summer.txt'];
    yield 'pasted path' => ["\033[200~menus/sum\033[201~" . $tab, [], 'menus/summer.txt'];
    yield 'transform' => ['menus/su' . $tab, ['transform' => basename(...)], 'summer.txt'];
  }

  #[DataProvider('dataProviderEntries')]
  public function testEntries(string $keystrokes, array $args, array $config, array $expected): void {
    $r = $this->runPath($keystrokes . self::KEY_ENTER, $args, $config);

    $this->assertSame($expected, $this->lastRows($r['output']));
  }

  public static function dataProviderEntries(): \Iterator {
    yield 'working directory' => ['', [], [], ['|  █', '|  menus/', '|  orders/']];
    yield 'natural order, hidden entries left out' => ['menus/', [], [], ['|  menus/█', '|  Spring.txt', '|  summer.txt', '|  sunday/']];
    yield 'start of the name, ignoring case' => ['menus/SU', [], [], ['|  menus/SU█', '|  summer.txt', '|  sunday/']];
    yield 'only the start of the name' => ['menus/day', [], [], ['|  menus/day█']];
    yield 'dot shows the hidden entries' => ['menus/.', [], [], ['|  menus/.█', '|  .draft.txt', '|  .old/']];
    yield 'directories only' => ['menus/', ['directories_only' => TRUE], [], ['|  menus/█', '|  sunday/']];
    yield 'opens on the default' => ['', ['default' => './menus/sunday/'], [], ['|  ./menus/sunday/█', '|  brunch.txt']];
    yield 'focused entry' => ['menus/su' . self::KEY_DOWN, [], [], ['|  menus/su█', '|> summer.txt', '|  sunday/']];
    yield 'completed directory' => ['menus/sund' . self::KEY_TAB, [], [], ['|  menus/sunday/█', '|  brunch.txt']];
    yield 'missing directory' => ['soups/', [], [], ['|  soups/█']];
    yield 'file in place of a directory' => ['menus/summer.txt/', [], [], ['|  menus/summer.txt/█']];
    yield 'stream wrapper' => ['glob://menus/', [], [], ['|  glob://menus/█']];
    yield 'data wrapper' => ['data:text/', [], [], ['|  data:text/█']];
    yield 'scroll' => ['menus/', ['scroll' => 1], [], ['|  menus/█', '|', '|  Spring.txt', '|  v 2 more']];
    yield 'configured scroll' => ['menus/', [], ['scroll' => 2], ['|  menus/█', '|', '|  Spring.txt', '|  summer.txt', '|  v 1 more']];
  }

  public function testAbsolutePath(): void {
    $r = $this->runPath($this->directory . '/menus/sum' . self::KEY_TAB . self::KEY_ENTER);

    $this->assertSame($this->directory . '/menus/summer.txt', $r['result']);
  }

  #[DataProvider('dataProviderManyEntries')]
  public function testManyEntries(array $args, int $expected): void {
    for ($i = 1; $i <= 30; $i++) {
      $this->createFile('tables/table ' . $i . '.txt');
    }

    $r = $this->runPath('tables/' . self::KEY_ENTER, $args);
    $entries = array_values(array_filter($this->lastRows($r['output']), static fn(string $row): bool => str_contains($row, 'table ')));

    $this->assertCount($expected, $entries);
    $this->assertSame(['|  table 1.txt', '|  table 2.txt', '|  table 3.txt'], array_slice($entries, 0, 3));
  }

  public static function dataProviderManyEntries(): \Iterator {
    yield 'draws 10 by default' => [[], 10];
    yield 'draws every entry on request' => [['scroll' => 0], 30];
  }

  /**
   * Tests that a listing stops at the most entries.
   */
  public function testEntriesAreLimited(): void {
    $runtime = $this->promptyRuntime($this->createInstance());
    $control = new class($runtime, new PromptyStepContextStub($runtime->text, []), 'Menu file') extends PromptyPathControl {

      /**
       * {@inheritdoc}
       */
      protected const int MAX_ENTRIES = 4;

    };

    for ($i = 1; $i <= 10; $i++) {
      $this->createFile('tables/table ' . $i . '.txt');
    }

    $entries = $this->callProtected($control, 'suggestions', 'tables/');

    // The system returns '.' and '..' among the names it lists.
    $this->assertIsArray($entries);
    $this->assertGreaterThanOrEqual(2, count($entries));
    $this->assertLessThanOrEqual(4, count($entries));
  }

  /**
   * Tests that the text typed in a directory filters 1 listing of it.
   */
  public function testDirectoryIsReadOnce(): void {
    $this->createAndSetInstance();
    $control = self::createControl([], 'path', 'Menu file');

    $this->assertSame(['summer.txt'], $this->callProtected($control, 'suggestions', 'menus/sum'));
    $this->createFile('menus/supper.txt');
    $this->assertSame(['summer.txt', 'sunday/'], $this->callProtected($control, 'suggestions', 'menus/su'));
    $this->callProtected($control, 'suggestions', 'orders/');
    $this->assertSame(['summer.txt', 'sunday/', 'supper.txt'], $this->callProtected($control, 'suggestions', 'menus/su'));
  }

  /**
   * Tests that a handler which throws for a warning is not called.
   */
  public function testUnreadableDirectoryRaisesNoWarning(): void {
    if (DIRECTORY_SEPARATOR === '\\') {
      $this->markTestSkipped('Windows ignores the mode of a directory.');
    }

    chmod($this->directory . '/orders', 0);
    set_error_handler(static function (int $severity, string $message): never {
      throw new \ErrorException($message, 0, $severity);
    });

    try {
      $r = $this->runPath('orders/' . self::KEY_ENTER);
    }
    finally {
      restore_error_handler();
      chmod($this->directory . '/orders', 0777);
    }

    $this->assertSame('orders/', $r['result']);

    // The superuser reads a directory whatever its mode.
    if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) {
      $this->assertSame(['|  orders/█'], $this->lastRows($r['output']));
    }
  }

  public function testNamesWithControlCharactersAreLeftOut(): void {
    if (DIRECTORY_SEPARATOR === '\\') {
      $this->markTestSkipped('Windows has no such file names.');
    }

    foreach (["\033[2Jbread.txt", "bread\nolives.txt", "bread\rherbs.txt", "bread\u{9b}2J.txt", "bread\u{202E}txt.hs", 'bread.txt'] as $name) {
      $this->createFile('extras/' . $name);
    }

    $r = $this->runPath('extras/' . self::KEY_ENTER);

    $this->assertSame(['|  extras/█', '|  bread.txt'], $this->lastRows($r['output']));
  }

  #[DataProvider('dataProviderHome')]
  public function testHome(string $keystrokes, array $args, string $expected): void {
    $this->setHome($this->directory);

    $r = $this->runPath($keystrokes, $args);

    $this->assertSame($this->normalize(str_replace('HOME', $this->directory, $expected)), $this->normalize($r['result']));
  }

  public static function dataProviderHome(): \Iterator {
    yield 'typed' => ['~/menus/winter.txt' . self::KEY_ENTER, [], 'HOME/menus/winter.txt'];
    yield 'completed' => ['~/men' . self::KEY_TAB . 'sum' . self::KEY_TAB . self::KEY_ENTER, [], 'HOME/menus/summer.txt'];
    yield 'alone' => ['~' . self::KEY_ENTER, [], 'HOME'];
    yield 'default' => [self::KEY_ENTER, ['default' => '~/menus/'], 'HOME/menus/'];
    yield 'discovered' => ['', ['discovered' => '~/menus/'], 'HOME/menus/'];
    yield 'name of another user' => ['~jane/menus' . self::KEY_ENTER, [], '~jane/menus'];
    yield 'not at the start' => ['menus/~/x' . self::KEY_ENTER, [], 'menus/~/x'];
  }

  public function testHomeStaysAsTypedInTheInput(): void {
    $this->setHome($this->directory . '/');

    $r = $this->runPath('~/menus/su' . self::KEY_ENTER);

    $this->assertSame(['|  ~/menus/su█', '|  summer.txt', '|  sunday/'], $this->lastRows($r['output']));
    $this->assertSame($this->directory . '/menus/su', $r['result']);
  }

  #[DataProvider('dataProviderHomeVariables')]
  public function testHomeVariables(string $home, string $profile, string $expected): void {
    putenv($home);
    putenv($profile);

    $r = $this->runPath('~/menus' . self::KEY_ENTER);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderHomeVariables(): \Iterator {
    yield 'HOME wins' => ['HOME=/kitchen', 'USERPROFILE=/pantry', '/kitchen/menus'];
    yield 'USERPROFILE' => ['HOME', 'USERPROFILE=/pantry', '/pantry/menus'];
    yield 'root' => ['HOME=/', 'USERPROFILE', '/menus'];
    yield 'neither' => ['HOME', 'USERPROFILE', '~/menus'];
  }

  /**
   * Tests that a directory named '~' is not suggested as the home directory.
   */
  public function testDirectoryNamedAsHomeIsLeftOut(): void {
    $this->createFile('~/soup.txt');
    $this->createFile('~old/soup.txt');

    $r = $this->runPath('~' . self::KEY_ENTER);

    $this->assertSame(['|  ~█', '|  ~old/'], $this->lastRows($r['output']));
  }

  #[DataProvider('dataProviderWindowsPaths')]
  public function testWindowsPaths(string $typed, array $expected): void {
    $runtime = $this->promptyRuntime($this->createAndSetInstance());
    $control = new PromptyPathControlWindows($runtime, new PromptyStepContextStub($runtime->text, []), 'Menu file');

    $this->assertSame($expected, $this->callProtected($control, 'suggestions', $typed));
  }

  public static function dataProviderWindowsPaths(): \Iterator {
    yield 'slash' => ['menus/su', ['summer.txt', 'sunday/']];
    yield 'backslash after a slash' => ['menus/sunday/..\\su', DIRECTORY_SEPARATOR === '\\' ? ['summer.txt', 'sunday\\'] : []];
    yield 'network share' => ['\\\\host\\share\\', []];
    yield 'network share with slashes' => ['//host/share/', []];
    yield 'device path of a network share' => ['\\??\\UNC\\host\\share\\', []];
    yield 'device path with slashes' => ['/??/UNC/host/share/', []];
  }

  public function testWindowsNamesLinksWithoutFollowingThem(): void {
    if (DIRECTORY_SEPARATOR === '\\') {
      $this->markTestSkipped('Creating a link on Windows needs a privilege.');
    }

    symlink($this->directory . '/menus/sunday', $this->directory . '/menus/supper');
    $runtime = $this->promptyRuntime($this->createAndSetInstance());
    $context = new PromptyStepContextStub($runtime->text, []);

    $control = new PromptyPathControl($runtime, $context, 'Menu file');
    $this->assertSame(['summer.txt', 'sunday/', 'supper/'], $this->callProtected($control, 'suggestions', 'menus/su'));

    $control = new PromptyPathControlWindows($runtime, $context, 'Menu file');
    $this->assertSame(['summer.txt', 'sunday/', 'supper'], $this->callProtected($control, 'suggestions', 'menus/su'));

    $control = new PromptyPathControlWindows($runtime, $context, 'Menu folder', directories_only: TRUE);
    $this->assertSame(['sunday/'], $this->callProtected($control, 'suggestions', 'menus/su'));
  }

  public function testWindowsSeparatorsSplitThePath(): void {
    $runtime = $this->promptyRuntime($this->createAndSetInstance());
    $control = new PromptyPathControlWindows($runtime, new PromptyStepContextStub($runtime->text, []), 'Menu file');

    foreach (['C:\\menus\\su' => 'C:\\menus\\', 'C:su' => '', 'menus\\sunday/b' => 'menus\\sunday/', '\\su' => '\\'] as $typed => $directory) {
      $this->callProtected($control, 'suggestions', $typed);
      $this->assertSame($directory, $this->getProperty($control, 'directory'), $typed);
    }
  }

  #[DataProvider('dataProviderDiscovered')]
  public function testDiscovered(mixed $discovered, ?string $environment, array $args, string $expected): void {
    $r = $this->promptyRun(fn(): mixed => self::askStep(['discovered' => $environment], 'path', 'Menu file', ...array_merge(['discovered' => $discovered], $args)));

    $this->assertSame($expected, $r['result']);
    $this->assertSame("+  Menu file\n|  " . $expected . "\n|\n", $r['output']);
  }

  public static function dataProviderDiscovered(): \Iterator {
    yield 'argument' => ['menus/none.txt', NULL, [], 'menus/none.txt'];
    yield 'trimmed' => [' menus/ ', NULL, [], 'menus/'];
    yield 'environment' => [NULL, 'orders/', [], 'orders/'];
    yield 'blank takes the default' => ['', NULL, ['default' => './menus/'], './menus/'];
    yield 'made printable' => ["menus/\033[2Jsoup", NULL, [], 'menus/soup'];
  }

  public function testNonInteractiveAnswersWithDefault(): void {
    $r = $this->runPath('', ['default' => './menus/'], ['interactive' => FALSE]);

    $this->assertSame('./menus/', $r['result']);
  }

  public function testCompletingClearsTheError(): void {
    $validate = static fn(string $path): ?string => is_file($path) ? NULL : 'No such menu.';

    $r = $this->runPath('menus/sum' . self::KEY_ENTER . self::KEY_TAB . self::KEY_ENTER, ['validate' => $validate]);

    $this->assertSame('menus/summer.txt', $r['result']);
    $this->assertStringContainsString("|  ! No such menu.\n", $r['output']);
    $this->assertSame(['|  menus/summer.txt█', '|  summer.txt'], $this->lastRows($r['output']));
  }

  public function testCancelShowsTheFocusedPath(): void {
    $r = $this->runPath('menus/su' . self::KEY_DOWN . self::KEY_ESCAPE);

    $this->assertNull($r['result']);
    $this->assertStringEndsWith("o  Menu file\n|  menus/summer.txt (cancelled)\n|\n", $r['output']);
  }

  public function testRejectsNegativeScroll(): void {
    $this->assertWidgetRejects(static fn(): mixed => Prompty::path('Menu file', scroll: -1), 'Scroll size -1 for "Menu file" is not valid. Use 0 to show every option, or the number of options to show at once.');
  }

  #[DataProvider('dataProviderInFlow')]
  #[Group('module:flow')]
  public function testInFlow(\Closure $build, string $keystrokes, array $expected): void {
    $r = $this->promptyRun(static fn(): mixed => $build(Prompty::flow())->run(), $keystrokes);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderInFlow(): \Iterator {
    yield 'arguments from the answers' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->path('from', 'Menu folder', directories_only: TRUE)
        ->path('file', 'Menu file', default: static fn(array $results): string => $results['from'] . '/'),
      'menus' . self::KEY_ENTER . 'sum' . self::KEY_TAB . self::KEY_ENTER,
      ['from' => 'menus', 'file' => 'menus/summer.txt'],
    ];
    yield 'typing adds to the answer of a reopened step' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->path('file', 'Menu file')
        ->path('copy', 'Copy to'),
      'menus/su' . self::KEY_ENTER . self::KEY_CTRL_U . 'm' . self::KEY_TAB . self::KEY_ENTER . 'x' . self::KEY_ENTER,
      ['file' => 'menus/summer.txt', 'copy' => 'x'],
    ];
    yield 'step provider' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow->add(new PromptyFlowBuilderTestStep('path', ['label' => 'Menu file', 'default' => 'menus/'])),
      'sum' . self::KEY_TAB . self::KEY_ENTER,
      ['dessert' => 'menus/summer.txt'],
    ];
  }

  /**
   * Set the home directory until the test ends.
   */
  protected function setHome(string $directory): void {
    putenv('HOME=' . $directory);
  }

}
