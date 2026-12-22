<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for the line that names a build, and for build/.
 */
#[CoversNothing]
#[Group('functional')]
final class BundleTest extends EmbedTestCase {

  protected const string ALL_MODULES = 'base,input,text,select,multiselect,suggest,confirm,pause,legend,flow,flow-tree,step-back,tasks,table-box';

  /**
   * Tests the line of a class file with comments, and the command in it.
   *
   * @param list<string> $flags
   *   The flags that name the build.
   * @param string $expected
   *   The line, after the class name.
   */
  #[DataProvider('dataProviderClassFileLine')]
  public function testClassFileLine(array $flags, string $expected): void {
    $path = $this->buildSource('first', ...$flags);
    $content = $this->readFile($path);

    $this->assertSame('// Bundle: Prompty ' . $expected, $this->readLine($content));
    $this->assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n// Bundle: ", $content);

    $this->assertSame($content, $this->readFile($this->buildSource('second', ...$this->readRebuildFlags($content, 'php .util/build.php '))));
  }

  public static function dataProviderClassFileLine(): \Iterator {
    yield 'full' => [[], 'development, full edition, with comments. Modules: ' . self::ALL_MODULES . '. Rebuild: php .util/build.php --edition=full'];

    yield 'full, released' => [['--version=1.2.3-rc.1'], '1.2.3-rc.1, full edition, with comments. Modules: ' . self::ALL_MODULES . '. Rebuild: php .util/build.php --edition=full --version=1.2.3-rc.1'];

    yield 'slim, released' => [['--edition=slim', '--version=1.2.3'], '1.2.3, slim edition, with comments. Modules: base,input,text,select,multiselect,confirm,flow. Rebuild: php .util/build.php --edition=slim --version=1.2.3'];

    yield 'output' => [['--edition=output'], 'development, output edition, with comments. Modules: base,tasks,table-box. Rebuild: php .util/build.php --edition=output'];

    yield 'custom' => [['--modules=text,input'], 'development, custom modules, with comments. Modules: base,input,text. Rebuild: php .util/build.php --modules=base,input,text'];

    yield 'modules of an edition' => [['--modules=table-box,tasks'], 'development, output edition, with comments. Modules: base,tasks,table-box. Rebuild: php .util/build.php --edition=output'];
  }

  /**
   * Tests the line of minified code, and the command in it.
   *
   * @param list<string> $flags
   *   The embed.php options.
   * @param string $expected
   *   The line, after the class name and the version.
   */
  #[DataProvider('dataProviderMinifiedLine')]
  public function testMinifiedLine(array $flags, string $expected): void {
    $source = $this->buildSource('source', '--version=1.2.3');
    $payload = self::$tmp . '/first.payload';
    $standalone = self::$tmp . '/first.php';
    $rebuilt = self::$tmp . '/second.php';

    $this->runEmbed('--source', $source, ...[...$flags, '--payload', $payload]);
    $this->runEmbed('--source', $source, ...[...$flags, '--stdout', $standalone]);

    $content = $this->readFile($payload);
    $this->assertStringStartsWith('// Bundle: Prompty 1.2.3, ' . $expected . "\n/**\n", $content);
    $this->assertStringEndsWith("\n" . $content, $this->readFile($standalone));

    [$options] = explode(' --stdout ', implode(' ', $this->readRebuildFlags($content, 'php embed.php ')));
    $this->runEmbed('--source', $source, ...[...explode(' ', $options), '--stdout', $rebuilt]);
    $this->assertFileEquals($standalone, $rebuilt);
  }

  public static function dataProviderMinifiedLine(): \Iterator {
    yield 'full' => [[], 'full edition, min. Modules: ' . self::ALL_MODULES . '. Rebuild: php embed.php --edition=full --stdout Prompty.min.php'];

    yield 'full, compact' => [['--compact'], 'full edition, compact. Modules: ' . self::ALL_MODULES . '. Rebuild: php embed.php --compact --edition=full --stdout Prompty.compact.php'];

    yield 'slim' => [['--edition=slim'], 'slim edition, min. Modules: base,input,text,select,multiselect,confirm,flow. Rebuild: php embed.php --edition=slim --stdout Prompty.slim.min.php'];

    yield 'slim with modules' => [['--edition=slim', '--with=tasks,legend', '--compact'], 'custom modules, compact. Modules: base,input,text,select,multiselect,confirm,legend,flow,tasks. Rebuild: php embed.php --compact --edition=slim --with=legend,tasks --stdout Prompty.custom.compact.php'];

    yield 'output without a module' => [['--edition=output', '--without=tasks'], 'custom modules, min. Modules: base,table-box. Rebuild: php embed.php --edition=output --without=tasks --stdout Prompty.custom.min.php'];

    yield 'full without a module' => [['--without=suggest'], 'custom modules, min. Modules: base,input,text,select,multiselect,confirm,pause,legend,flow,flow-tree,step-back,tasks,table-box. Rebuild: php embed.php --edition=slim --with=pause,legend,flow-tree,step-back,tasks,table-box --stdout Prompty.custom.min.php'];
  }

  public function testReducedClassFileWritesSameCode(): void {
    $from_full = self::$tmp . '/full.payload';
    $from_custom = self::$tmp . '/custom.payload';

    $this->runEmbed('--source', $this->buildSource(), '--edition=output', '--with=input,text', '--payload', $from_full);
    $this->runEmbed('--source', $this->buildSource('custom', '--modules=input,text,tasks,table-box'), '--payload', $from_custom);

    $this->assertFileEquals($from_full, $from_custom);
  }

  public function testClassFileWithoutLineGetsNone(): void {
    $source = self::$tmp . '/Prompty.php';
    $payload = self::$tmp . '/Prompty.payload';
    file_put_contents($source, (string) preg_replace('/^\/\/ Bundle: .*\n\n/m', '', $this->readFile($this->buildSource())));

    $this->runEmbed('--source', $source, '--edition=slim', '--payload', $payload);

    $this->assertStringStartsWith("/**\n", $this->readFile($payload));
  }

  /**
   * Tests that a build without paths replaces the files in build/.
   */
  public function testBuildWritesReleaseDirectory(): void {
    $project_dir = $this->copyProject();
    mkdir($project_dir . '/build');
    file_put_contents($project_dir . '/build/Prompty.soup.php', '<?php');

    $this->processRun('php', [$project_dir . '/.util/build.php', '--version=1.2.3'], [], [], 120, 120);

    $this->assertProcessSuccessful();
    $this->assertFileEquals($project_dir . '/Prompty.php', $project_dir . '/build/Prompty.php');
    $this->assertFileDoesNotExist($project_dir . '/build/Prompty.soup.php');
    $this->assertStringContainsString("VERSION = '1.2.3'", $this->readFile($project_dir . '/build/Prompty.php'));
    $this->assertStringContainsString("VERSION='1.2.3'", $this->readFile($project_dir . '/build/Prompty.output.compact.php'));

    $this->processRun('php', [$project_dir . '/.util/check-embed-release.php', $project_dir . '/build'], [], [], 120, 120);
    $this->assertProcessSuccessful();
  }

  public function testBuildOfEditionKeepsReleaseDirectory(): void {
    $project_dir = $this->copyProject();
    mkdir($project_dir . '/build');
    file_put_contents($project_dir . '/build/Prompty.soup.php', '<?php');

    $this->processRun('php', [$project_dir . '/.util/build.php', '--edition=slim']);

    $this->assertProcessSuccessful();
    $this->assertFileExists($project_dir . '/build/Prompty.soup.php');
    $this->assertFileExists($project_dir . '/.artifacts/build/slim/Prompty.php');
  }

  public function testBuildRejectsDirectoryInReleaseDirectory(): void {
    $project_dir = $this->copyProject();
    mkdir($project_dir . '/build/soup', 0755, TRUE);
    file_put_contents($project_dir . '/build/Prompty.soup.php', '<?php');

    $this->processRun('php', [$project_dir . '/.util/build.php']);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('is a directory, which no build writes.');
    $this->assertProcessErrorOutputContains('Could not build the files of a release.');
    $this->assertFileExists($project_dir . '/build/Prompty.soup.php');
  }

  /**
   * Tests what each bundle draws for the same calls.
   *
   * @param string $edition
   *   The edition to build.
   * @param list<string> $expected
   *   Texts the script prints.
   * @param list<string> $unexpected
   *   Texts it does not print.
   */
  #[DataProvider('dataProviderPlaygroundQuestions')]
  public function testPlaygroundQuestions(string $edition, array $expected, array $unexpected): void {
    $source = $this->buildSource('source');

    foreach (['min' => [], 'compact' => ['--compact']] as $mode => $flags) {
      $bundle = self::$tmp . '/Prompty.' . $mode . '.php';
      $this->runEmbed('--source', $source, ...[...$flags, '--edition=' . $edition, '--stdout', $bundle]);

      $command = sprintf('php %s %s', escapeshellarg(self::$root . '/playground/09-bundles-questions.php'), escapeshellarg($bundle));
      $result = $this->runWithKeystrokes($command, "\n\n\n");
      $output = $this->stripAnsi($result['stdout']);

      $this->assertSame(0, $result['exit_code'], $result['stderr']);
      $this->assertSame('', $result['stderr']);

      foreach ($expected as $text) {
        $this->assertStringContainsString($text, $output);
      }

      foreach ($unexpected as $text) {
        $this->assertStringNotContainsString($text, $output);
      }
    }
  }

  public static function dataProviderPlaygroundQuestions(): \Iterator {
    yield 'full' => ['full', ['Dish name (1)', 'Course (2)', 'Send order? (3)', 'Order sent!', 'enter confirm', 'Table set', 'Pear tart'], ['This bundle']];

    yield 'slim' => ['slim', ['Dish name', 'Course', 'Send order?', 'Order sent!', 'runs no tasks', 'draws no tables'], ['Dish name (1)', 'enter confirm', 'Table set']];

    yield 'output' => ['output', ['asks no questions', 'Table set', 'Pear tart'], ['Dish name', 'runs no tasks', 'draws no tables']];
  }

  public function testPlaygroundQuestionsWithoutWidget(): void {
    $bundle = self::$tmp . '/Prompty.custom.min.php';
    $this->runEmbed('--source', $this->buildSource(), '--edition=slim', '--without=confirm', '--stdout', $bundle);

    $this->processRun('php', [self::$root . '/playground/09-bundles-questions.php', $bundle]);

    $this->assertProcessSuccessful();
    $this->assertProcessOutputContains('It leaves out: confirm.');
  }

  public function testPlaygroundRunsEveryBundle(): void {
    $project_dir = $this->copyProject();
    mkdir($project_dir . '/playground');
    copy(self::$root . '/playground/09-bundles.php', $project_dir . '/playground/09-bundles.php');
    copy(self::$root . '/playground/09-bundles-questions.php', $project_dir . '/playground/09-bundles-questions.php');
    copy(self::$root . '/Prompty.php', $project_dir . '/Prompty.php');
    $command = 'php ' . escapeshellarg($project_dir . '/playground/09-bundles.php');

    $result = $this->runWithKeystrokes($command, "\n");
    $this->assertSame(1, $result['exit_code']);
    $this->assertStringContainsString('build/ holds no bundles. Run "composer build" first.', $result['stderr']);

    $this->processRun('php', [$project_dir . '/.util/build.php'], [], [], 120, 120);
    $this->assertProcessSuccessful();

    $result = $this->runWithKeystrokes($command, "\n");
    $this->assertSame(0, $result['exit_code'], $result['stderr']);
    $this->assertSame('', $result['stderr']);

    preg_match_all('/^=== (\S+), /m', $result['stdout'], $names);
    $this->assertSame([
      'Prompty.php', 'Prompty.min.php', 'Prompty.compact.php',
      'Prompty.slim.php', 'Prompty.slim.min.php', 'Prompty.slim.compact.php',
      'Prompty.output.php', 'Prompty.output.min.php', 'Prompty.output.compact.php',
    ], $names[1]);
  }

  /**
   * Copy what a build reads, so the build writes to the copy.
   */
  protected function copyProject(): string {
    $project_dir = self::$tmp . '/project';
    mkdir($project_dir . '/.util', 0755, TRUE);

    foreach (['.util/build.php', '.util/release.php', '.util/build-release.php', '.util/check-embed-release.php', 'embed.php', 'starter.php', 'PromptyTestTrait.php'] as $file) {
      copy(self::$root . '/' . $file, $project_dir . '/' . $file);
    }

    foreach (glob(self::$root . '/src/{*,*/*}.php', GLOB_BRACE) ?: [] as $path) {
      $target = $project_dir . substr($path, strlen(self::$root));

      if (!is_dir(dirname($target))) {
        mkdir(dirname($target), 0755, TRUE);
      }

      copy($path, $target);
    }

    return $project_dir;
  }

  protected function readLine(string $content): string {
    return preg_match('/^\/\/ Bundle: .*$/m', $content, $match) === 1 ? $match[0] : '';
  }

  /**
   * Read the arguments of the command in the line.
   *
   * @return list<string>
   *   The arguments.
   */
  protected function readRebuildFlags(string $content, string $command): array {
    [, $rebuild] = explode('. Rebuild: ', $this->readLine($content));
    $this->assertTrue(str_starts_with($rebuild, $command), $rebuild);

    return explode(' ', substr($rebuild, strlen($command)));
  }

}
