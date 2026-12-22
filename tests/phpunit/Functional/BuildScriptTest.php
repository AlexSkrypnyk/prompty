<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use AlexSkrypnyk\Prompty\Prompty;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for .util/build.php.
 */
#[CoversNothing]
#[Group('functional')]
final class BuildScriptTest extends FunctionalTestCase {

  protected const string ALL_MODULES = 'base,input,text,select,multiselect,suggest,confirm,pause,legend,flow,flow-tree,step-back,tasks,table-box';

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
    mkdir($project_dir . '/.util', 0755, TRUE);
    copy(self::$root . '/.util/build.php', $project_dir . '/.util/build.php');

    foreach (['.util/release.php', '.util/build-release.php', 'embed.php', 'starter.php', 'PromptyTestTrait.php'] as $file) {
      copy(self::$root . '/' . $file, $project_dir . '/' . $file);
    }

    rename($this->sourceDir, $project_dir . '/src');
    file_put_contents($project_dir . '/Prompty.php', "<?php\n// Stale.\n");

    $this->processRun('php', [$project_dir . '/.util/build.php']);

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
    $this->assertSame(['Prompty', 'PromptySeams', 'PromptyBase', 'PromptyFlowBase', 'PromptyFlow', 'PromptyStepInterface'], array_slice($declarations[1], 0, 6));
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
    yield 'missing file' => ['Flow/PromptyFlow.php', NULL, 'has no PromptyFlow.php'];

    yield 'missing trait' => ['TableBox/PromptyTableBoxTrait.php', NULL, 'has no PromptyTableBoxTrait.php'];

    yield 'class that uses an unknown trait' => ['Prompty.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass Prompty extends PromptyBase {\n\n  use PromptyExtraTrait;\n\n}\n", 'has no PromptyExtraTrait.php'];

    yield 'class that implements an unknown interface' => ['Prompty.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass Prompty extends PromptyBase implements PromptyExtraInterface {\n\n}\n", 'has no PromptyExtraInterface.php'];

    yield 'class that uses no trait' => ['Prompty.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass Prompty extends PromptyBase {\n\n}\n", 'which no class names and .util/build.php does not list'];

    yield 'unlisted file' => ['Base/PromptyExtra.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyExtra {}\n", 'holds PromptyExtra.php'];

    yield 'name in 2 folders' => ['Text/PromptyBase.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace AlexSkrypnyk\\Prompty;\n\nabstract class PromptyBase {}\n", 'holds more than 1 PromptyBase.php'];

    yield 'no strict types' => ['Flow/PromptyFlow.php', "<?php\n\nnamespace AlexSkrypnyk\\Prompty;\n\nclass PromptyFlow {}\n", 'does not open with the preamble'];

    yield 'other namespace' => ['Flow/PromptyFlow.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace Other;\n\nclass PromptyFlow {}\n", 'does not open with the preamble'];
  }

  /**
   * Tests that a source file outside the folder of its module is rejected.
   *
   * @param string $from
   *   The file to move.
   * @param string $to
   *   Where to move it.
   * @param string|null $expected
   *   Text the error holds, or NULL when the build takes the file there.
   */
  #[DataProvider('dataProviderBuildChecksFolders')]
  public function testBuildChecksFolders(string $from, string $to, ?string $expected): void {
    if (!is_dir(dirname($this->sourceDir . '/' . $to))) {
      mkdir(dirname($this->sourceDir . '/' . $to), 0755, TRUE);
    }

    rename($this->sourceDir . '/' . $from, $this->sourceDir . '/' . $to);

    $this->runBuild($this->sourceDir, $this->output);

    if ($expected === NULL) {
      $this->assertProcessSuccessful();
      $this->assertFileEquals(self::$root . '/Prompty.php', $this->output);

      return;
    }

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains($expected);
    $this->assertFileDoesNotExist($this->output);
  }

  public static function dataProviderBuildChecksFolders(): \Iterator {
    yield 'another module' => ['Text/PromptyTextTrait.php', 'Input/PromptyTextTrait.php', 'Input/PromptyTextTrait.php is in the "text" module, so it belongs in Text/.'];

    yield 'no folder' => ['FlowTree/PromptyFlowTreeTrait.php', 'PromptyFlowTreeTrait.php', 'PromptyFlowTreeTrait.php is in the "flow-tree" module, so it belongs in FlowTree/.'];

    yield 'folder below the module' => ['Text/PromptyTextTrait.php', 'Text/Widget/PromptyTextTrait.php', 'Text/Widget/PromptyTextTrait.php is in the "text" module, so it belongs in Text/.'];

    yield 'base file in a module folder' => ['Base/PromptyBase.php', 'Text/PromptyBase.php', 'Text/PromptyBase.php is in the "base" module, so it belongs in Base/.'];

    yield 'entry class in the base folder' => ['Prompty.php', 'Base/Prompty.php', NULL];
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
    yield 'module not listed' => ['Prompty.php', "    'legend',\n", '', 'legend'];

    yield 'module without a trait' => ['Prompty.php', "    'legend',\n", "    'legend',\n    'soup',\n", 'soup'];

    yield 'tag with another name' => ['Legend/PromptyLegendTrait.php', '@prompty-module legend', '@prompty-module soup', 'legend, soup'];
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
    $this->assertSame($expected_names, $declarations[1]);

    $this->processRun('php', ['-r', 'require $argv[1]; echo implode(",", ' . Prompty::class . '::MODULES);', $this->output]);
    $this->assertProcessSuccessful();
    $this->assertSame($expected, $this->processGet()->getOutput());

    // Every trait is used by a class of the build, and every class uses only
    // traits the build has. The same goes for the interfaces, except the one an
    // application implements.
    preg_match_all('/^trait (\w+)/m', $content, $traits);
    preg_match_all('/^  use (\w+);/m', $content, $used);
    $this->assertSame($used[1], $traits[1]);

    preg_match_all('/^interface (\w+)/m', $content, $interfaces);
    preg_match_all('/^(?:abstract )?class .+ implements\s+([^{]+?)\s*\{/m', $content, $implemented);
    $this->assertEqualsCanonicalizing(preg_split('/,\s*/', implode(', ', $implemented[1])), array_values(array_diff($interfaces[1], ['PromptyStepInterface'])));
    $this->assertDoesNotMatchRegularExpression('/\n\n\n/', $content);
  }

  public static function dataProviderBuildModules(): \Iterator {
    $core = ['Prompty', 'PromptySeams', 'PromptyBase'];
    $flow = [...$core, 'PromptyFlowBase', 'PromptyFlow'];
    $tree = [...$flow, 'PromptyStepInterface'];
    $base = ['PromptyInterface', 'PromptyManifestInterface'];
    $all = [
      ...$tree,
      ...$base,
      ...self::interfaces('Text', 'Select', 'Multiselect', 'Suggest', 'Confirm', 'Pause', 'Flow', 'Tasks', 'TableBox'),
      'PromptyFlowBuilderInterface',
      ...self::interfaces('TextStep', 'SelectStep', 'MultiselectStep', 'SuggestStep', 'ConfirmStep', 'PauseStep', 'TasksStep', 'FlowTreeStep'),
    ];
    $slim = [
      ...$flow,
      ...$base,
      ...self::interfaces('Text', 'Select', 'Multiselect', 'Confirm', 'Flow'),
      'PromptyFlowBuilderInterface',
      ...self::interfaces('TextStep', 'SelectStep', 'MultiselectStep', 'ConfirmStep'),
    ];

    yield 'no flag' => [[], self::ALL_MODULES, $all];

    yield 'full' => [['--edition=full'], self::ALL_MODULES, $all];

    yield 'slim' => [['--edition=slim'], 'base,input,text,select,multiselect,confirm,flow', $slim];

    yield 'output' => [['--edition=output'], 'base,tasks,table-box', [...$core, ...$base, ...self::interfaces('Tasks', 'TableBox')]];

    yield 'base alone' => [['--modules=base'], 'base', [...$core, ...$base]];

    yield 'base added, other order' => [['--modules=text,input'], 'base,input,text', [...$core, ...$base, 'PromptyTextInterface']];

    yield 'flow without a widget' => [['--modules=flow,input'], 'base,input,flow', [...$flow, ...$base, 'PromptyFlowInterface', 'PromptyFlowBuilderInterface']];

    yield 'flow-tree' => [['--modules=flow-tree,flow,input'], 'base,input,flow,flow-tree', [...$tree, ...$base, 'PromptyFlowInterface', 'PromptyFlowBuilderInterface', 'PromptyFlowTreeStepInterface']];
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
    yield 'unknown module' => [['--modules=text,soup'], 'Unknown module "soup". The modules in the class file are: base, input, text, select, multiselect, suggest, confirm, pause, legend, flow, flow-tree, step-back, tasks, table-box.'];

    yield 'unknown edition' => [['--edition=soup'], 'Unknown edition "soup". The editions are: full, slim, output.'];

    yield 'unmet dependency' => [['--modules=text'], 'Module "text" needs "input", which the set leaves out.'];

    yield 'unmet dependencies of 2 modules' => [['--modules=suggest,step-back'], 'Module "suggest" needs "input" and "select", which the set leaves out. Module "step-back" needs "flow", which the set leaves out.'];
  }

  #[DataProvider('dataProviderBuildRejectsSharedSeam')]
  public function testBuildRejectsSharedSeam(string $flag): void {
    $this->changeSource('Tasks/PromptyTasksTrait.php', "trait PromptyTasksTrait {\n", "trait PromptyTasksTrait {\n\n  protected function renderLegend(string \$widget, int \$depth = 0, array \$open = []): array {\n    return [];\n  }\n");

    $this->runBuild($flag, $this->sourceDir, $this->output);

    $this->assertProcessFailed();
    $this->assertProcessErrorOutputContains('Modules "legend" and "tasks" both override Prompty::renderLegend(). Only 1 module can override a method.');
    $this->assertFileDoesNotExist($this->output);

    $this->runBuild('--modules=tasks', $this->sourceDir, $this->output);
    $this->assertProcessSuccessful();
  }

  public static function dataProviderBuildRejectsSharedSeam(): \Iterator {
    yield 'every module' => ['--edition=full'];

    yield 'the 2 modules' => ['--modules=legend,tasks'];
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
    $this->assertProcessErrorOutputContains('Usage: php .util/build.php');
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

  /**
   * List the files in src/, relative to it.
   *
   * @return list<string>
   *   The paths, with '/' between folders.
   */
  protected function listSources(): array {
    $root = self::$root . '/src';
    $paths = [];

    /** @var \SplFileInfo $file */
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
      if ($file->getExtension() === 'php') {
        $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
      }
    }

    sort($paths);

    return $paths;
  }

  protected function changeSource(string $file, string $from, string $to): void {
    $path = $this->sourceDir . '/' . $file;
    $content = (string) file_get_contents($path);
    $this->assertSame(1, substr_count($content, $from));
    file_put_contents($path, str_replace($from, $to, $content));
  }

  protected function runBuild(string ...$args): void {
    $this->processRun('php', [self::$root . '/.util/build.php', ...$args]);
  }

}
