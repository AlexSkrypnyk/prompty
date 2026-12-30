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

  protected const string ALL_MODULES = 'base,input,text,select,multiselect,suggest,confirm,pause,flow,tasks,table-box';

  /**
   * Path to a copy of src/ that a test can change.
   */
  protected string $sourceDir;

  /**
   * Path the build writes to.
   */
  protected string $output;

  protected function setUp(): void {
    parent::setUp();

    $this->sourceDir = self::$tmp . '/src';
    $this->output = self::$tmp . '/Prompty.php';

    foreach ($this->listSources() as $path) {
      $target = $this->sourceDir . '/' . $path;

      if (!is_dir(dirname($target))) {
        mkdir(dirname($target), 0755, TRUE);
      }

      copy(self::$root . '/src/' . $path, $target);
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

  public function testBuildWithoutPathsReplacesStaleRootFile(): void {
    $this->runBuild($this->sourceDir, $this->output);
    $this->assertProcessSuccessful();

    // The script builds into the project that holds it, so a copy of the
    // project keeps the stale file away from the other tests.
    $project_dir = self::$tmp . '/project';
    $this->copyScripts($project_dir);
    rename($this->sourceDir, $project_dir . '/src');
    file_put_contents($project_dir . '/Prompty.php', "<?php\n// Stale.\n");

    $this->processRun('php', [$project_dir . '/scripts/build.php']);

    $this->assertProcessSuccessful();
    $this->assertFileEquals($this->output, $project_dir . '/Prompty.php');
    $this->assertSame([], glob($project_dir . '/Prompty.php.*'));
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

    preg_match_all('/^(?:abstract )?(?:class|interface|trait) (\w+)/m', $content, $declarations);
    $this->assertSame(['Prompty', 'PromptySeams', 'PromptyBase'], array_slice($declarations[1], 0, 3));
    $this->assertEqualsCanonicalizing(array_map(static fn(string $path): string => basename($path, '.php'), $this->listSources()), $declarations[1]);
  }

  public function testBuildReadsDirectoryNamedLikeGlobPattern(): void {
    $source_dir = self::$tmp . '/src[1]';
    rename($this->sourceDir, $source_dir);
    file_put_contents($source_dir . '/.hidden', '');

    $this->runBuild($source_dir, $this->output);

    $this->assertProcessSuccessful();
    $this->assertFileEquals(self::$root . '/Prompty.php', $this->output);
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

    yield 'missing parent' => ['Flow/PromptyFlowBase.php', NULL, 'has no PromptyFlowBase.php'];

    yield 'missing trait' => ['Flow/PromptyFlowTreeTrait.php', NULL, 'has no PromptyFlowTreeTrait.php'];

    yield 'class that uses an unknown trait' => ['Prompty.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass Prompty extends PromptyBase {\n\n  use PromptyExtraTrait;\n\n}\n", 'has no PromptyExtraTrait.php'];

    yield 'class that implements an unknown interface' => ['Prompty.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass Prompty extends PromptyBase implements PromptyExtraInterface {\n\n}\n", 'has no PromptyExtraInterface.php'];

    yield 'file without a declaration' => ['Base/PromptyExtra.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n", 'Base/PromptyExtra.php holds 0 declarations, and a source file has to hold 1.'];

    yield 'file with 2 declarations' => ['Base/PromptyExtra.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyExtra {}\n\nclass PromptyOther {}\n", 'Base/PromptyExtra.php holds 2 declarations, and a source file has to hold 1.'];

    yield 'name in 2 folders' => ['Control/PromptyBase.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nabstract class PromptyBase {}\n", 'holds more than 1 PromptyBase.php'];

    yield 'no strict types' => ['Flow/PromptyFlow.php', "<?php\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyFlow {}\n", 'does not open with the preamble'];

    yield 'other namespace' => ['Flow/PromptyFlow.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace Other;\n\nclass PromptyFlow {}\n", 'does not open with the preamble'];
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
    yield 'by path, in a new folder' => [['Zest/PromptySoup.php' => 'class PromptySoup', 'Base/PromptyStew.php' => 'class PromptyStew'], ['PromptyStew', 'PromptySoup']];

    yield 'parent below its child' => [['Base/PromptySoup.php' => 'class PromptySoup extends PromptyStew', 'Zest/PromptyStew.php' => 'class PromptyStew'], ['PromptyStew', 'PromptySoup']];

    yield 'chain of 3' => [['Base/PromptyA.php' => 'class PromptyA extends PromptyB', 'Base/PromptyB.php' => 'class PromptyB extends PromptyC', 'Base/PromptyC.php' => 'abstract class PromptyC'], ['PromptyC', 'PromptyB', 'PromptyA']];

    yield 'child of a class of PHP' => [['Base/PromptySoup.php' => 'class PromptySoup extends \RuntimeException'], ['PromptySoup']];

    yield 'final class' => [['Base/PromptySoup.php' => 'final class PromptySoup extends PromptyStew', 'Base/PromptyStew.php' => 'abstract class PromptyStew'], ['PromptyStew', 'PromptySoup']];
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

    yield 'module without a trait' => ['Prompty.php', "    'tasks',\n", "    'tasks',\n    'soup',\n", 'soup'];

    yield 'module listed under another name' => ['Prompty.php', "    'tasks',\n", "    'soup',\n", 'soup, tasks'];

    yield 'tag with another name' => ['Task/PromptySpinner.php', '@prompty-module tasks', '@prompty-module soup', 'soup'];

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
    preg_match_all('/^(?:abstract )?(?:class|interface) (\w+)/m', $content, $declarations);
    $this->assertEqualsCanonicalizing($expected_names, $declarations[1]);

    $this->processRun('php', ['-r', 'require $argv[1]; echo implode(",", ' . Prompty::class . '::MODULES);', $this->output]);
    $this->assertProcessSuccessful();
    $this->assertSame($expected, $this->processGet()->getOutput());

    // Every trait is used by a class of the build, and every class uses only
    // traits the build has. The same goes for the interfaces, except the one an
    // application implements.
    preg_match_all('/^trait (\w+)/m', $content, $traits);
    preg_match_all('/^  use (\w+);/m', $content, $used);
    $this->assertEqualsCanonicalizing($used[1], $traits[1]);

    preg_match_all('/^interface (\w+)/m', $content, $interfaces);
    preg_match_all('/^(?:abstract )?class .+ implements\s+([^{]+?)\s*\{/m', $content, $implemented);
    $this->assertEqualsCanonicalizing(preg_split('/,\s*/', implode(', ', $implemented[1])), array_values(array_diff($interfaces[1], ['PromptyStepInterface'])));
    $this->assertDoesNotMatchRegularExpression('/\n\n\n/', $content);
  }

  public static function dataProviderBuildModules(): \Iterator {
    $core = ['Prompty', 'PromptySeams', 'PromptyBase', 'PromptyConfig', 'PromptySettings', 'PromptyRuntime', 'PromptyTerminal', 'PromptyOutput', 'PromptyCapture', 'PromptyText', 'PromptyStyle', 'PromptyLayout', 'PromptyBanner', 'PromptyNote', 'PromptyStepContext'];
    $flow = [...$core, 'PromptyFlowBase', 'PromptyFlow', 'PromptyFlowRunner', 'PromptyFlowTree', 'PromptyInterimStepContext', 'PromptyStepBack', 'PromptyStepInterface'];
    $flow_contracts = ['PromptyFlowInterface', 'PromptyFlowBuilderInterface', 'PromptyFlowTreeStepInterface'];
    $base = ['PromptyInterface', 'PromptyManifestInterface'];
    $input = ['PromptyControl', 'PromptyInputBuffer', 'PromptyKeyReader'];
    $frames = ['PromptyFrame', 'PromptyTable', 'PromptyBox'];
    $tasks = ['PromptyRunningTasks', 'PromptySpinner', 'PromptyTask', 'PromptyTaskStreams'];
    $select = ['PromptyOptionsControl', 'PromptySelectControl', 'PromptyMultiselectControl'];
    $all = [
      ...$flow,
      ...$input,
      'PromptyTextControl',
      ...$select,
      'PromptySuggestControl',
      'PromptyConfirmControl',
      'PromptyPauseControl',
      ...$frames,
      ...$tasks,
      ...$base,
      ...self::interfaces('Flow'),
      'PromptyFlowBuilderInterface',
      ...self::interfaces('TasksStep', 'FlowTreeStep'),
    ];
    $slim = [...$flow, ...$input, 'PromptyTextControl', ...$select, 'PromptyConfirmControl', ...$base, ...$flow_contracts];

    yield 'no flag' => [[], self::ALL_MODULES, $all];

    yield 'full' => [['--edition=full'], self::ALL_MODULES, $all];

    yield 'slim' => [['--edition=slim'], 'base,input,text,select,multiselect,confirm,flow', $slim];

    yield 'output' => [['--edition=output'], 'base,tasks,table-box', [...$core, ...$frames, ...$tasks, ...$base]];

    yield 'base alone' => [['--modules=base'], 'base', [...$core, ...$base]];

    yield 'base added, other order' => [['--modules=text,input'], 'base,input,text', [...$core, ...$input, 'PromptyTextControl', ...$base]];

    yield 'flow without a widget' => [['--modules=flow,input'], 'base,input,flow', [...$flow, ...$input, ...$base, ...$flow_contracts]];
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
    yield 'unknown module' => [['--modules=text,soup'], 'Unknown module "soup". The modules in the class file are: base, input, text, select, multiselect, suggest, confirm, pause, flow, tasks, table-box.'];

    yield 'unknown edition' => [['--edition=soup'], 'Unknown edition "soup". The editions are: full, slim, output.'];

    yield 'unmet dependency' => [['--modules=text'], 'Module "text" needs "input", which the set leaves out.'];

    yield 'unmet dependencies of 2 modules' => [['--modules=suggest,flow'], 'Module "suggest" needs "input" and "select", which the set leaves out. Module "flow" needs "input", which the set leaves out.'];
  }

  #[DataProvider('dataProviderBuildRejectsSharedSeam')]
  public function testBuildRejectsSharedSeam(string $flag): void {
    file_put_contents($this->sourceDir . '/Task/PromptyBellTrait.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\n/**\n * Rings the bell.\n *\n * @prompty-module tasks\n */\ntrait PromptyBellTrait {\n\n  public function settleOpen(mixed \$value, array \$open): array {\n    return \$open;\n  }\n\n}\n");
    $this->changeSource('Prompty.php', "  use PromptyStepBackTrait;\n", "  use PromptyStepBackTrait;\n  use PromptyBellTrait;\n");

    $this->runBuild($flag, $this->sourceDir, $this->output);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('Modules "flow" and "tasks" both override Prompty::settleOpen(). Only 1 module can override a method.');
    $this->assertFileDoesNotExist($this->output);

    $this->runBuild('--modules=tasks', $this->sourceDir, $this->output);
    $this->assertProcessSuccessful();
  }

  public static function dataProviderBuildRejectsSharedSeam(): \Iterator {
    yield 'every module' => ['--edition=full'];

    yield 'the 2 modules' => ['--modules=input,flow,tasks'];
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

  /**
   * Name the interfaces of some modules.
   *
   * @param string ...$names
   *   What each name holds between 'Prompty' and 'Interface'.
   *
   * @return list<string>
   *   The interface names.
   */
  protected static function interfaces(string ...$names): array {
    return array_map(static fn(string $name): string => 'Prompty' . $name . 'Interface', array_values($names));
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
