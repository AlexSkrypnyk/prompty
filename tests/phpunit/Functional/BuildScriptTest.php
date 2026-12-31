<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use AlexSkrypnyk\Prompty\Prompty;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for scripts/build.php.
 */
#[CoversNothing]
#[Group('functional')]
final class BuildScriptTest extends FunctionalTestCase {

  protected const string ALL_MODULES = 'base,input,text,textarea,password,number,select,multiselect,suggest,path,confirm,pause,flow,tasks,table-box';

  /**
   * Path to a copy of Prompty.php and src/ that a test can change.
   */
  protected string $sourceDir;

  /**
   * Path the build writes to.
   */
  protected string $output;

  protected function setUp(): void {
    parent::setUp();

    $this->sourceDir = self::$tmp . '/source';
    $this->output = self::$tmp . '/Prompty.php';

    foreach ($this->listSources() as $path) {
      $target = $this->sourceDir . '/' . $path;

      if (!is_dir(dirname($target))) {
        mkdir(dirname($target), 0755, TRUE);
      }

      copy(self::$root . '/' . $path, $target);
    }
  }

  public function testBuildIsRepeatable(): void {
    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();
    $first = file_get_contents($this->output);

    unlink($this->output);
    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();

    $this->assertIsString($first);
    $this->assertStringEqualsFile($this->output, $first);
  }

  public function testBuildWithoutPathsReplacesStaleFile(): void {
    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();

    // The script builds into the project that holds it, so a copy of the
    // project keeps the stale file away from the other tests.
    $project_dir = self::$tmp . '/project';
    $this->copyScripts($project_dir);
    rename($this->sourceDir . '/src', $project_dir . '/src');
    rename($this->sourceDir . '/Prompty.php', $project_dir . '/Prompty.php');
    mkdir($project_dir . '/dist');
    file_put_contents($project_dir . '/dist/Prompty.php', "<?php\n// Stale.\n");

    $this->processRun('php', [$project_dir . '/scripts/build.php']);

    $this->assertProcessSuccessful();
    $this->assertFileEquals($this->output, $project_dir . '/dist/Prompty.php');
    $this->assertSame([], glob($project_dir . '/dist/Prompty.php.*'));
    $this->assertFileEquals(self::$root . '/Prompty.php', $project_dir . '/Prompty.php');
  }

  public function testBuildJoinsDeclarationsUnderOnePreamble(): void {
    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();

    $content = (string) file_get_contents($this->output);
    $this->assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n// Bundle: Prompty development, full edition, ", $content);
    $this->assertMatchesRegularExpression('/^\/\/ Bundle: .+\n\n\/\*\*\n \* 🧙Prompty - /m', $content);
    $this->assertStringEndsWith("\n}\n", $content);
    $this->assertSame(1, substr_count($content, 'declare(strict_types=1);'));
    $this->assertSame(1, preg_match_all('/^namespace /m', $content));

    preg_match_all('/^(?:abstract |final )?(?:class|interface|trait) (\w+)/m', $content, $declarations);
    $this->assertSame('Prompty', $declarations[1][0] ?? NULL);
    $this->assertEqualsCanonicalizing(array_map(static fn(string $path): string => basename($path, '.php'), $this->listSources()), $declarations[1]);
  }

  public function testSourcesHoldNoFileHeader(): void {
    $this->assertStringContainsString("\n/**\n * " . self::SOURCE_SUMMARY . "\n *\n", (string) file_get_contents(self::$root . '/Prompty.php'));

    foreach ($this->listSources() as $path) {
      $this->assertDoesNotMatchRegularExpression('/🧙|zero-dependency|copyright|@license|permission is|this notice/iu', (string) file_get_contents(self::$root . '/' . $path), $path);
    }
  }

  /**
   * Tests that the header opens the docblock of the first class in every build.
   *
   * @param list<string> $flags
   *   The flags that name the build.
   */
  #[DataProvider('dataProviderBuildAddsFileHeader')]
  public function testBuildAddsFileHeader(array $flags): void {
    $this->runBuild(...$flags, ...[$this->sourceDir, $this->output]);
    $this->assertProcessSuccessful();

    $content = (string) file_get_contents($this->output);
    $this->assertHoldsFileHeaderOnce($content);
    $this->assertStringContainsString("\n/**\n" . self::FILE_HEADER . " *\n * @phpstan-type ", $content);
  }

  public static function dataProviderBuildAddsFileHeader(): \Iterator {
    yield 'no flag' => [[]];

    yield 'edition' => [['--edition=slim']];

    yield 'modules' => [['--modules=base']];

    yield 'version' => [['--version=1.2.3']];
  }

  /**
   * Tests that the package that Composer installs holds the license.
   */
  public function testPackageHoldsLicense(): void {
    $archive = self::$tmp . '/package.tar';
    $this->processRun('git', ['-C', self::$root, 'archive', '--worktree-attributes', '--format=tar', '--output=' . $archive, 'HEAD']);
    $this->assertProcessSuccessful();

    $package = new \PharData($archive);
    $this->assertTrue(isset($package['Prompty.php']));
    $this->assertTrue(isset($package['src/Core/PromptyRuntime.php']));
    $this->assertFalse(isset($package['scripts/build.php']));
    $this->assertTrue(isset($package['LICENSE']));
    $this->assertStringContainsString('Permission is hereby granted', (string) file_get_contents('phar://' . $archive . '/LICENSE'));
  }

  public function testBuildReadsDirectoryNamedLikeGlobPattern(): void {
    $source_dir = self::$tmp . '/source[1]';
    rename($this->sourceDir, $source_dir);
    file_put_contents($source_dir . '/src/.hidden', '');

    $this->runBuild($source_dir, $this->output);

    $this->assertProcessSuccessful();
    $this->assertFileEquals(self::$root . '/dist/Prompty.php', $this->output);
  }

  /**
   * Tests that a source directory the build cannot assemble is rejected.
   *
   * @param string $file
   *   The source file to write.
   * @param string|null $content
   *   The content to write, or NULL to remove the file.
   * @param string $expected
   *   Text the error holds.
   */
  #[DataProvider('dataProviderBuildRejectsSources')]
  public function testBuildRejectsSources(string $file, ?string $content, string $expected): void {
    $path = $this->sourceDir . '/' . $file;

    if ($content === NULL) {
      unlink($path);
    }
    else {
      file_put_contents($path, $content);
    }

    $this->runBuild($this->sourceDir, $this->output);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains($expected);
    $this->assertFileDoesNotExist($this->output);
  }

  public static function dataProviderBuildRejectsSources(): \Iterator {
    yield 'missing entry class' => ['Prompty.php', NULL, 'has no Prompty.php'];

    $preamble = "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n";
    $unplaced = 'Could not add the file header. Prompty.php has to open with a docblock directly above its class';

    yield 'entry class without a docblock' => ['Prompty.php', $preamble . "final class Prompty {}\n", $unplaced];

    yield 'entry class with a docblock of 1 line' => ['Prompty.php', $preamble . "/** Takes orders. */\nfinal class Prompty {}\n", $unplaced];

    yield 'entry class with a summary of 2 lines' => ['Prompty.php', $preamble . "/**\n * Takes orders\n * for the kitchen.\n */\nfinal class Prompty {}\n", $unplaced];

    yield 'entry class with code under its docblock' => ['Prompty.php', $preamble . "/**\n * Takes orders.\n */\nconst DISH = 'soup';\n\nfinal class Prompty {}\n", $unplaced];

    yield 'missing parent' => ['src/Control/PromptyControl.php', NULL, 'has no PromptyControl.php'];

    yield 'file without a declaration' => ['src/Core/PromptyExtra.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n", 'Core/PromptyExtra.php holds 0 declarations, and a source file has to hold 1.'];

    yield 'file with 2 declarations' => ['src/Core/PromptyExtra.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyExtra {}\n\nclass PromptyOther {}\n", 'Core/PromptyExtra.php holds 2 declarations, and a source file has to hold 1.'];

    yield 'file with a class and an enum' => ['src/Core/PromptyExtra.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyExtra {}\n\nenum Soup {}\n", 'Core/PromptyExtra.php holds an enum, and a source file has to hold a class, a trait or an interface.'];

    yield 'name in 2 folders' => ['src/Control/PromptyText.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyText {}\n", 'holds more than 1 PromptyText.php'];

    yield 'name without the prefix' => ['src/Core/Soup.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass Soup {}\n", 'Core/Soup.php declares Soup, and a source file has to declare a name that starts with Prompty and matches the name of the file.'];

    yield 'name that differs from the file' => ['src/Core/PromptySoup.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyStew {}\n", 'Core/PromptySoup.php declares PromptyStew, and a source file has to declare a name'];

    yield 'entry class in src/ too' => ['src/Prompty.php', $preamble . "final class Prompty {}\n", 'holds more than 1 Prompty.php'];

    yield 'no strict types' => ['src/Flow/PromptyFlow.php', "<?php\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyFlow {}\n", 'does not open with the preamble'];

    yield 'other namespace' => ['src/Flow/PromptyFlow.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace Other;\n\nclass PromptyFlow {}\n", 'does not open with the preamble'];
  }

  /**
   * Tests the order of the declarations in the assembled file.
   *
   * @param array<string, string> $files
   *   The declarations to add, keyed by the path of the file.
   * @param list<string> $expected
   *   The names of the added classes, in the order of the assembled file.
   */
  #[DataProvider('dataProviderBuildOrder')]
  public function testBuildOrder(array $files, array $expected): void {
    foreach ($files as $path => $declaration) {
      if (!is_dir(dirname($this->sourceDir . '/' . $path))) {
        mkdir(dirname($this->sourceDir . '/' . $path), 0755, TRUE);
      }

      file_put_contents($this->sourceDir . '/' . $path, "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n" . $declaration . " {}\n");
    }

    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();

    preg_match_all('/^(?:abstract |final )?class (\w+)/m', (string) file_get_contents($this->output), $declarations);
    $this->assertSame('Prompty', $declarations[1][0]);
    $this->assertSame($expected, array_values(array_intersect($declarations[1], $expected)));

    $this->processRun('php', ['-r', 'require $argv[1]; echo ' . Prompty::class . '::version();', $this->output]);
    $this->assertProcessSuccessful();
    $this->assertSame('development', $this->processGet()->getOutput());
  }

  public static function dataProviderBuildOrder(): \Iterator {
    yield 'by path, in a new folder' => [['src/Zest/PromptySoup.php' => 'class PromptySoup', 'src/Core/PromptyStew.php' => 'class PromptyStew'], ['PromptyStew', 'PromptySoup']];

    yield 'parent below its child' => [['src/Core/PromptySoup.php' => 'class PromptySoup extends PromptyStew', 'src/Zest/PromptyStew.php' => 'class PromptyStew'], ['PromptyStew', 'PromptySoup']];

    yield 'chain of 3' => [['src/Core/PromptyA.php' => 'class PromptyA extends PromptyB', 'src/Core/PromptyB.php' => 'class PromptyB extends PromptyC', 'src/Core/PromptyC.php' => 'abstract class PromptyC'], ['PromptyC', 'PromptyB', 'PromptyA']];

    yield 'child of a class of PHP' => [['src/Core/PromptySoup.php' => 'class PromptySoup extends \RuntimeException'], ['PromptySoup']];

    yield 'final class' => [['src/Core/PromptySoup.php' => 'final class PromptySoup extends PromptyStew', 'src/Core/PromptyStew.php' => 'abstract class PromptyStew'], ['PromptyStew', 'PromptySoup']];
  }

  /**
   * Tests that a method with a module of its own leaves with the module.
   */
  public function testBuildRemovesTaggedMethod(): void {
    $method = "\n  /**\n   * Serve a dish.\n   *\n   * @prompty-module tasks\n   */\n  public static function serve(): string {\n    return 'soup';\n  }\n\n";
    $this->changeSource('Prompty.php', "    'table-box',\n  ];\n\n", "    'table-box',\n  ];\n" . $method);

    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();
    $this->assertStringContainsString($method, (string) file_get_contents($this->output));

    $this->runBuild('--edition=slim', $this->sourceDir, $this->output);
    $this->assertProcessSuccessful();
    $content = (string) file_get_contents($this->output);
    $this->assertStringNotContainsString('function serve()', $content);
    $this->assertStringContainsString("    'serve' => 'tasks',\n", $content);
  }

  /**
   * Tests that MODULES has to list the modules the docblocks name.
   *
   * @param string $file
   *   The source file to change.
   * @param string $from
   *   The text to replace.
   * @param string $to
   *   The replacement.
   * @param string $expected
   *   The module the error names.
   */
  #[DataProvider('dataProviderBuildRejectsModuleList')]
  public function testBuildRejectsModuleList(string $file, string $from, string $to, string $expected): void {
    $this->changeSource($file, $from, $to);

    $this->runBuild($this->sourceDir, $this->output);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('Prompty::MODULES and the @prompty-module tags do not both name ' . $expected . '.');
    $this->assertFileDoesNotExist($this->output);
  }

  public static function dataProviderBuildRejectsModuleList(): \Iterator {
    yield 'module not listed' => ['Prompty.php', "    'tasks',\n", '', 'tasks'];

    yield 'module without code' => ['Prompty.php', "    'tasks',\n", "    'tasks',\n    'soup',\n", 'soup'];

    yield 'module listed under another name' => ['Prompty.php', "    'tasks',\n", "    'soup',\n", 'soup, tasks'];

    yield 'tag with another name' => ['src/Task/PromptySpinner.php', '@prompty-module tasks', '@prompty-module soup', 'soup'];

    yield 'method tag with another name' => ['Prompty.php', "  public const array MODULES = [", "  public const array KITCHEN = [];\n\n  /**\n   * Serve a dish.\n   *\n   * @prompty-module soup\n   */\n  protected function serve(): void {}\n\n  public const array MODULES = [", 'soup'];
  }

  /**
   * Tests the modules and declarations of a build.
   *
   * @param list<string> $flags
   *   The flags that name the build.
   * @param string $expected
   *   The modules, separated by commas.
   * @param list<string> $expected_names
   *   The classes and interfaces the build declares.
   */
  #[DataProvider('dataProviderBuildModules')]
  public function testBuildModules(array $flags, string $expected, array $expected_names): void {
    $this->runBuild(...$flags, ...[$this->sourceDir, $this->output]);
    $this->assertProcessSuccessful();

    $content = (string) file_get_contents($this->output);
    preg_match_all('/^(?:abstract |final )?(?:class|interface) (\w+)/m', $content, $declarations);
    $this->assertEqualsCanonicalizing($expected_names, $declarations[1]);

    $this->processRun('php', ['-r', 'require $argv[1]; echo implode(",", ' . Prompty::class . '::MODULES);', $this->output]);
    $this->assertProcessSuccessful();
    $this->assertSame($expected, $this->processGet()->getOutput());

    $this->assertDoesNotMatchRegularExpression('/\n\n\n/', $content);
  }

  public static function dataProviderBuildModules(): \Iterator {
    $core = ['Prompty', 'PromptyConfig', 'PromptySettings', 'PromptyRuntime', 'PromptyTerminal', 'PromptyOutput', 'PromptyCapture', 'PromptyText', 'PromptyStyle', 'PromptyLayout', 'PromptyBanner', 'PromptyNote', 'PromptyStepContext'];
    $flow = [...$core, 'PromptyFlow', 'PromptyFlowRunner', 'PromptyFlowStep', 'PromptyFlowTree', 'PromptyStepBack', 'PromptyStepInterface'];
    $input = ['PromptyControl', 'PromptyEditor', 'PromptyInputBuffer', 'PromptyKeyReader'];
    $frames = ['PromptyFrame', 'PromptyTable', 'PromptyBox'];
    $tasks = ['PromptyProgress', 'PromptyRunningTasks', 'PromptySpinner', 'PromptyTask', 'PromptyTaskStreams'];
    $select = ['PromptyOptionsControl', 'PromptySelectControl', 'PromptyMultiselectControl'];
    $all = [
      ...$flow,
      ...$input,
      'PromptyTextControl',
      'PromptyTextareaBuffer',
      'PromptyTextareaControl',
      'PromptyMaskedBuffer',
      'PromptyNumberControl',
      'PromptyPasswordControl',
      ...$select,
      'PromptySuggestControl',
      'PromptyPathControl',
      'PromptyConfirmControl',
      'PromptyPauseControl',
      ...$frames,
      ...$tasks,
    ];
    $slim = [...$flow, ...$input, 'PromptyTextControl', ...$select, 'PromptyConfirmControl'];

    yield 'no flag' => [[], self::ALL_MODULES, $all];

    yield 'full' => [['--edition=full'], self::ALL_MODULES, $all];

    yield 'slim' => [['--edition=slim'], 'base,input,text,select,multiselect,confirm,flow', $slim];

    yield 'output' => [['--edition=output'], 'base,tasks,table-box', [...$core, ...$frames, ...$tasks]];

    yield 'base alone' => [['--modules=base'], 'base', $core];

    yield 'base added, other order' => [['--modules=text,input'], 'base,input,text', [...$core, ...$input, 'PromptyTextControl']];

    yield 'flow without a widget' => [['--modules=flow,input'], 'base,input,flow', [...$flow, ...$input]];
  }

  /**
   * Tests that a set of modules that does not resolve stops the build.
   *
   * @param list<string> $flags
   *   The flags that name the build.
   * @param string $expected
   *   Text the error holds.
   */
  #[DataProvider('dataProviderBuildRejectsModules')]
  public function testBuildRejectsModules(array $flags, string $expected): void {
    $this->runBuild(...$flags, ...[$this->sourceDir, $this->output]);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains($expected);
    $this->assertFileDoesNotExist($this->output);
  }

  public static function dataProviderBuildRejectsModules(): \Iterator {
    yield 'unknown module' => [['--modules=text,soup'], 'Unknown module "soup". The modules in the class file are: base, input, text, textarea, password, number, select, multiselect, suggest, path, confirm, pause, flow, tasks, table-box.'];

    yield 'unknown edition' => [['--edition=soup'], 'Unknown edition "soup". The editions are: full, slim, output.'];

    yield 'unmet dependency' => [['--modules=text'], 'Module "text" needs "input", which the set leaves out.'];

    yield 'unmet dependencies of 2 modules' => [['--modules=suggest,flow'], 'Module "suggest" needs "input" and "select", which the set leaves out. Module "flow" needs "input", which the set leaves out.'];
  }

  /**
   * Tests that arguments the script does not take print its usage.
   *
   * @param list<string> $args
   *   The arguments.
   */
  #[DataProvider('dataProviderBuildRejectsArguments')]
  public function testBuildRejectsArguments(array $args): void {
    $this->runBuild(...$args);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('Usage: php scripts/build.php');
  }

  public static function dataProviderBuildRejectsArguments(): \Iterator {
    yield 'source without output' => [['src']];

    yield 'unknown option' => [['--unknown', 'Prompty.php']];

    yield 'too many paths' => [['src', 'Prompty.php', 'extra']];

    yield 'edition and modules' => [['--edition=slim', '--modules=text']];

    yield 'edition without a name' => [['--edition=']];

    yield 'modules without a list' => [['--modules']];

    yield 'version without a value' => [['--version=']];

    yield 'version with a quote' => [["--version=1.2.3'"]];

    yield 'version with a line break' => [["--version=1.2.3\n"]];
  }

  protected function changeSource(string $file, string $from, string $to): void {
    $path = $this->sourceDir . '/' . $file;
    $content = (string) file_get_contents($path);
    $this->assertSame(1, substr_count($content, $from));
    file_put_contents($path, str_replace($from, $to, $content));
  }

  protected function runBuild(string ...$args): void {
    $this->processRun('php', [self::$root . '/scripts/build.php', ...$args]);
  }

}
