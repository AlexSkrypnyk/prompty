<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Functional tests for embedding some of the modules of Prompty.php.
 */
#[CoversNothing]
#[Group('functional')]
final class EmbedModulesTest extends EmbedTestCase {

  protected const string ALL = 'base,input,text,select,multiselect,suggest,confirm,pause,legend,flow,flow-tree,step-back,tasks,table-box';

  protected const string SLIM = 'base,input,text,select,multiselect,confirm,flow';

  /**
   * Tests that the flags choose the modules that are embedded.
   *
   * @param list<string> $flags
   *   The flags.
   * @param string $expected
   *   The modules, separated by commas.
   */
  #[DataProvider('dataProviderFlags')]
  public function testFlags(array $flags, string $expected): void {
    $target = $this->prepareScript('echo implode(",", Prompty::MODULES), PHP_EOL;');

    $output = $this->runEmbedWithOutput('--no-killswitch', '--source', $this->buildSource(), ...[...$flags, $target]);

    $this->assertStringContainsString('Modules: ' . $expected . PHP_EOL, $output);
    $this->assertSame($expected, $this->readMarker($target)['modules']);
    $this->assertSame($expected, trim($this->runScriptWithoutInput($target)));
  }

  public static function dataProviderFlags(): \Iterator {
    yield 'no flag' => [[], self::ALL];

    yield 'full' => [['--edition=full'], self::ALL];

    yield 'slim' => [['--edition=slim'], self::SLIM];

    yield 'output' => [['--edition=output'], 'base,tasks,table-box'];

    yield '--with alone' => [['--with=tasks'], self::ALL];

    yield '--without alone' => [['--without=legend,step-back'], 'base,input,text,select,multiselect,suggest,confirm,pause,flow,flow-tree,tasks,table-box'];

    yield 'edition and --with' => [['--edition=slim', '--with=step-back,legend'], 'base,input,text,select,multiselect,confirm,legend,flow,step-back'];

    yield 'edition and --without' => [['--edition=slim', '--without=multiselect'], 'base,input,text,select,confirm,flow'];

    yield 'all 3 flags' => [['--edition=output', '--with=input,text', '--without=table-box'], 'base,input,text,tasks'];

    yield 'flags in another order' => [['--without=table-box', '--with=input,text', '--edition=output'], 'base,input,text,tasks'];

    yield 'a flag twice' => [['--edition=output', '--with=input', '--with=text'], 'base,input,text,tasks,table-box'];

    yield 'module already in the set' => [['--edition=output', '--with=tasks,base'], 'base,tasks,table-box'];

    yield 'module already out of the set' => [['--edition=output', '--without=text'], 'base,tasks,table-box'];

    yield 'base alone' => [['--edition=output', '--without=tasks,table-box'], 'base'];
  }

  /**
   * Tests that a set that is not valid stops the embed before it writes.
   *
   * @param list<string> $flags
   *   The flags.
   * @param string $expected
   *   The error.
   */
  #[DataProvider('dataProviderErrors')]
  public function testErrors(array $flags, string $expected): void {
    $source = $this->buildSource();
    $target = $this->prepareTarget('in/starter.php');
    $before = $this->readFile($target);
    mkdir(self::$tmp . '/out');

    $this->assertEmbedFails($expected, '--source', $source, ...[...$flags, $target]);
    $this->assertSame($before, $this->readFile($target));
    $this->assertSame([$target], glob(self::$tmp . '/in/*'));

    $this->assertEmbedFails($expected, '--source', $source, ...[...$flags, $target, self::$tmp . '/out/starter.php']);
    $this->assertSame([], glob(self::$tmp . '/out/*'));

    $this->assertEmbedFails($expected, '--source', $source, ...[...$flags, '--stdout', self::$tmp . '/out/Prompty.php']);
    $this->assertEmbedFails($expected, '--source', $source, ...[...$flags, '--payload', self::$tmp . '/out/Prompty.payload']);
    $this->assertSame([], glob(self::$tmp . '/out/*'));
  }

  public static function dataProviderErrors(): \Iterator {
    $known = 'The modules in the class file are: base, input, text, select, multiselect, suggest, confirm, pause, legend, flow, flow-tree, step-back, tasks, table-box.';

    yield 'unknown edition' => [['--edition=soup'], 'Error: Unknown edition "soup". The editions are: full, slim, output.'];

    yield 'unknown module added' => [['--with=soup'], 'Error: Unknown module "soup". ' . $known];

    yield 'unknown module left out' => [['--without=soup,stew'], 'Error: Unknown module "soup", "stew". ' . $known];

    yield 'unmet dependency of an added module' => [['--edition=output', '--with=text'], 'Error: Module "text" needs "input", which the set leaves out.'];

    yield 'dependency left out' => [['--edition=slim', '--without=select'], 'Error: Module "multiselect" needs "select", which the set leaves out.'];

    yield 'flow left out' => [['--without=flow,step-back'], 'Error: Module "flow-tree" needs "flow", which the set leaves out.'];

    yield 'module both added and left out' => [['--edition=slim', '--with=tasks,legend', '--without=tasks'], 'Error: Module "tasks" is in both --with and --without.'];

    yield 'base left out' => [['--without=base'], 'Error: Module "base" is in every build, so --without cannot leave it out.'];

    yield '--edition without a name' => [['--edition'], 'Error: --edition requires a value, such as --edition=slim.'];

    yield '--with without a list' => [['--with='], 'Error: --with requires a value, such as --with=tasks,legend.'];

    yield '--without without a list' => [['--without'], 'Error: --without requires a value, such as --without=tasks,legend.'];
  }

  #[DataProvider('dataProviderSharedSeam')]
  public function testSharedSeam(string $flag): void {
    $source = $this->buildSource();
    $content = str_replace("trait PromptyTasksTrait {\n", "trait PromptyTasksTrait {\n\n  protected function renderLegend(string \$widget, int \$depth = 0, array \$open = []): array {\n    return [];\n  }\n", $this->readFile($source), $count);
    $this->assertSame(1, $count);
    file_put_contents($source, $content);
    $target = $this->prepareTarget('in/starter.php');

    $this->assertEmbedFails('Error: Modules "legend" and "tasks" both override Prompty::renderLegend(). Only 1 module can override a method.', '--source', $source, $flag, $target);

    $this->assertSame([$target], glob(self::$tmp . '/in/*'));
  }

  public static function dataProviderSharedSeam(): \Iterator {
    yield 'every module' => ['--edition=full'];

    yield 'some modules' => ['--without=pause'];
  }

  #[DataProvider('dataProviderCheckRejectsFlags')]
  public function testCheckRejectsFlags(string $flag): void {
    $this->assertEmbedFails('Error: --edition, --with and --without are not used with --check', $flag, '--check', $this->prepareTarget());
  }

  public static function dataProviderCheckRejectsFlags(): \Iterator {
    yield '--edition' => ['--edition=slim'];

    yield '--with' => ['--with=tasks'];

    yield '--without' => ['--without=tasks'];
  }

  /**
   * Tests that a class file without module tags has only 1 set of modules.
   *
   * @param string $source
   *   The class file: 'minified' for a minified copy, or 'fixture' for a class
   *   with no module.
   * @param string $expected
   *   The error.
   */
  #[DataProvider('dataProviderSourceWithoutTags')]
  public function testSourceWithoutTags(string $source, string $expected): void {
    $path = self::$root . '/tests/phpunit/Fixtures/EmbedSource.php';

    if ($source === 'minified') {
      $path = self::$tmp . '/Prompty.min.php';
      $this->runEmbed('--source', $this->buildSource(), '--stdout', $path);
    }

    $target = $this->prepareTarget();
    $this->assertEmbedFails($expected, '--source', $path, '--without=tasks', $target);

    $this->runEmbed('--no-verify', '--source', $path, $target);
    $this->assertSame($source === 'minified' ? self::ALL : NULL, $this->readMarker($target)['modules'] ?? NULL);
  }

  public static function dataProviderSourceWithoutTags(): \Iterator {
    yield 'minified copy' => ['minified', 'The class file does not say which code belongs to which module'];

    yield 'class without modules' => ['fixture', 'The class file has no modules to choose from.'];
  }

  /**
   * Tests that a build and an embed of the same modules hold the same code.
   */
  #[DataProvider('dataProviderBuildAndEmbedMatch')]
  public function testBuildAndEmbedMatch(string $edition, bool $is_compact): void {
    $from_full = self::$tmp . '/from-full.payload';
    $from_edition = self::$tmp . '/from-edition.payload';

    $this->runEmbed(...$this->withMode($is_compact, ['--source', $this->buildSource(), '--edition=' . $edition, '--payload', $from_full]));
    $this->runEmbed(...$this->withMode($is_compact, ['--source', $this->buildSource('edition', '--edition=' . $edition), '--payload', $from_edition]));

    $this->assertFileEquals($from_full, $from_edition);
  }

  public static function dataProviderBuildAndEmbedMatch(): \Iterator {
    foreach (['full', 'slim', 'output'] as $edition) {
      yield $edition . ', min' => [$edition, FALSE];

      yield $edition . ', compact' => [$edition, TRUE];
    }
  }

  /**
   * Tests the interfaces that a payload holds.
   *
   * @param string $edition
   *   The edition.
   * @param bool $is_compact
   *   Whether to compact.
   * @param string $code
   *   Code to add to the class file.
   * @param list<string> $expected
   *   The interfaces.
   */
  #[DataProvider('dataProviderPayloadInterfaces')]
  public function testPayloadInterfaces(string $edition, bool $is_compact, string $code, array $expected): void {
    $source = $this->buildSource();
    $content = str_replace("  use PromptyTextStepTrait;\n", "  use PromptyTextStepTrait;\n" . $code, $this->readFile($source), $count);
    $this->assertSame(1, $count);
    file_put_contents($source, $content);
    $path = self::$tmp . '/Prompty.payload';

    $this->runEmbed(...$this->withMode($is_compact, ['--source', $source, '--edition=' . $edition, '--payload', $path]));

    $payload = $this->readFile($path);
    preg_match_all('/\binterface (\w+)/', $payload, $declared);
    $this->assertSame($expected, $declared[1]);
    $this->assertSame(array_values(array_diff($expected, ['PromptyStepInterface'])) === [] ? 0 : 1, preg_match_all('/\bclass \w+ extends \w+ implements /', $payload));
  }

  public static function dataProviderPayloadInterfaces(): \Iterator {
    // A type that names an interface needs the interface.
    $types = [
      'short name' => 'PromptyTextStepInterface',
      'other case' => 'promptytextstepinterface',
      'relative name' => 'namespace\PromptyTextStepInterface',
    ];

    foreach (['min' => FALSE, 'compact' => TRUE] as $mode => $is_compact) {
      yield 'full, ' . $mode => ['full', $is_compact, '', ['PromptyStepInterface']];

      yield 'slim, ' . $mode => ['slim', $is_compact, '', []];

      yield 'output, ' . $mode => ['output', $is_compact, '', []];

      foreach ($types as $form => $type) {
        yield 'interface used as a type, ' . $form . ', ' . $mode => ['slim', $is_compact, sprintf("\n  public function soup(%s \$soup): void {\n  }\n\n", $type), ['PromptyTextStepInterface']];
      }
    }
  }

  /**
   * Tests the modules an embedded script has after it is embedded again.
   *
   * @param list<string> $flags
   *   The flags of the second embed.
   * @param string $expected
   *   The modules, separated by commas.
   */
  #[DataProvider('dataProviderReEmbed')]
  public function testReEmbed(array $flags, string $expected): void {
    $source = $this->buildSource();
    $target = $this->prepareTarget();
    $this->runEmbed('--no-verify', '--source', $source, '--edition=slim', $target);
    $first = $this->readFile($target);

    $this->runEmbed('--no-verify', '--source', $source, ...[...$flags, $target]);

    $this->assertSame($expected, $this->readMarker($target)['modules']);

    if ($flags === []) {
      $this->assertSame($first, $this->readFile($target));
    }
  }

  public static function dataProviderReEmbed(): \Iterator {
    yield 'no flag' => [[], self::SLIM];

    yield '--with' => [['--with=tasks'], self::SLIM . ',tasks'];

    yield '--without' => [['--without=confirm'], 'base,input,text,select,multiselect,flow'];

    yield '--edition' => [['--edition=full'], self::ALL];

    yield 'other mode' => [['--compact'], self::SLIM];
  }

  public function testMarkerWithoutModulesReadsAsFull(): void {
    $source = $this->buildSource();
    $target = $this->prepareTarget();
    $this->runEmbed('--no-verify', '--source', $source, '--edition=slim', $target);
    file_put_contents($target, (string) preg_replace('/ modules=\S+/', '', $this->readFile($target)));

    $this->runEmbed('--no-verify', '--source', $source, $target);

    $this->assertSame(self::ALL, $this->readMarker($target)['modules']);
  }

  public function testReEmbedRejectsRecordedModule(): void {
    $source = $this->buildSource();
    $target = $this->prepareTarget('in/starter.php');
    $this->runEmbed('--no-verify', '--no-payload-file', '--source', $source, '--edition=slim', $target);
    file_put_contents($target, str_replace(',flow ', ',flow,soup ', $this->readFile($target)));
    $before = $this->readFile($target);

    $this->assertEmbedFails('Error: Unknown module "soup".', '--source', $source, $target);

    $this->assertSame($before, $this->readFile($target));
    $this->assertSame([$target], glob(self::$tmp . '/in/*'));
  }

  /**
   * Tests a marker written before a release moved code into a new module.
   *
   * @param list<string> $flags
   *   The flags of the second embed.
   * @param string|null $expected
   *   The modules, separated by commas, or NULL when the embed stops.
   * @param bool $is_compact
   *   Whether to compact.
   */
  #[DataProvider('dataProviderReEmbedOfMovedCode')]
  public function testReEmbedOfMovedCode(array $flags, ?string $expected, bool $is_compact): void {
    $source = $this->buildSource();
    $target = $this->prepareTarget('in/starter.php');
    $this->runEmbed(...$this->withMode($is_compact, ['--no-verify', '--no-payload-file', '--source', $source, $target]));
    file_put_contents($target, str_replace(',flow,flow-tree,', ',flow,', $this->readFile($target)));
    $before = $this->readFile($target);

    if ($expected === NULL) {
      $this->assertEmbedFails('Error: Module "flow-tree" holds code that the script has, and the start marker does not list it. Pass --with=flow-tree to keep the code, or --without=flow-tree to leave it out.', '--source', $source, ...[...$flags, $target]);
      $this->assertSame($before, $this->readFile($target));
      $this->assertSame([$target], glob(self::$tmp . '/in/*'));

      return;
    }

    $this->runEmbed(...$this->withMode($is_compact, ['--no-verify', '--source', $source, ...$flags, $target]));
    $this->assertSame($expected, $this->readMarker($target)['modules']);

    // The new marker settles the choice for the next embed.
    $this->runEmbed(...$this->withMode($is_compact, ['--no-verify', '--source', $source, $target]));
    $this->assertSame($expected, $this->readMarker($target)['modules']);
  }

  public static function dataProviderReEmbedOfMovedCode(): \Iterator {
    $without = str_replace(',flow-tree', '', self::ALL);

    foreach (['min' => FALSE, 'compact' => TRUE] as $mode => $is_compact) {
      yield 'no flag, ' . $mode => [[], NULL, $is_compact];

      yield 'another module left out, ' . $mode => [['--without=legend'], NULL, $is_compact];

      yield '--with, ' . $mode => [['--with=flow-tree'], self::ALL, $is_compact];

      yield '--without, ' . $mode => [['--without=flow-tree'], $without, $is_compact];

      yield '--edition=full, ' . $mode => [['--edition=full'], self::ALL, $is_compact];

      yield '--edition=slim, ' . $mode => [['--edition=slim'], self::SLIM, $is_compact];
    }
  }

  /**
   * Tests that --check rebuilds a set of modules no release lists.
   *
   * @param list<string> $flags
   *   The flags that choose the modules.
   * @param bool $is_compact
   *   Whether to compact.
   */
  #[DataProvider('dataProviderCheckRebuilds')]
  public function testCheckRebuilds(array $flags, bool $is_compact): void {
    $source = $this->copyReleasedSource();
    $target = $this->prepareTarget('install.php');
    $sums = self::$tmp . '/SHA256SUMS';
    file_put_contents($sums, sprintf("%s  Prompty.php\n%s  embed.php\n", hash_file('sha256', $source), hash_file('sha256', self::$root . '/embed.php')));
    $this->runEmbed(...$this->withMode($is_compact, ['--no-verify', '--source', $source, ...$flags, $target]));

    $output = $this->runEmbedWithOutput('--check', $target, '--sums', $sums, '--source', $source);
    $this->assertStringContainsString('OK    The embedded code matches a rebuild from Prompty.php.', $output);
    $embedded = $this->readFile($target);

    // 1 byte of the code, with the marker hash updated to match it.
    $region = $this->readRegion($target);
    $changed_region = str_replace("'Required.'", "'Required!'", $region, $count);
    $this->assertGreaterThan(0, $count);
    file_put_contents($target, str_replace([$region, hash('sha256', $region)], [$changed_region, hash('sha256', $changed_region)], $embedded));
    $this->assertEmbedFails('FAIL  The embedded code does not match a rebuild', '--check', $target, '--sums', $sums, '--source', $source);

    // Another valid list of modules.
    file_put_contents($target, (string) preg_replace('/ modules=\S+/', ' modules=base,legend', $embedded));
    $this->assertEmbedFails('FAIL  The embedded code does not match a rebuild', '--check', $target, '--sums', $sums, '--source', $source);

    // A class file that differs from the release.
    file_put_contents($target, $embedded);
    file_put_contents($source, str_replace("'Required.'", "'Required!'", $this->readFile($source)));
    $this->assertEmbedFails('does not match Prompty.php in SHA256SUMS.', '--check', $target, '--sums', $sums, '--source', $source);
  }

  public static function dataProviderCheckRebuilds(): \Iterator {
    foreach (['min' => FALSE, 'compact' => TRUE] as $mode => $is_compact) {
      yield 'slim, ' . $mode => [['--edition=slim'], $is_compact];

      yield 'custom set, ' . $mode => [['--edition=slim', '--with=tasks', '--without=confirm'], $is_compact];
    }
  }

  #[DataProvider('dataProviderStarterRunsOnSlim')]
  public function testStarterRunsOnSlim(?bool $is_compact): void {
    $source = $this->buildSource('slim', '--edition=slim');
    $target = $this->prepareTarget('slim/starter.php');

    if ($is_compact !== NULL) {
      $this->runEmbed(...$this->withMode($is_compact, ['--source', $source, $target]));
      unlink($source);
      $this->assertSame(self::SLIM, $this->readMarker($target)['modules']);
    }

    $this->assertStarterFlowWorks($target);
  }

  public static function dataProviderStarterRunsOnSlim(): \Iterator {
    yield 'required file' => [NULL];

    yield 'min embed' => [FALSE];

    yield 'compact embed' => [TRUE];
  }

  /**
   * Tests what a script gets for a feature its build leaves out.
   *
   * @param string $code
   *   The script, which prints the message of the exception it catches.
   * @param string $expected
   *   What it prints.
   * @param list<string> $flags
   *   Flags that change the slim edition.
   */
  #[DataProvider('dataProviderLeftOutFeature')]
  public function testLeftOutFeature(string $code, string $expected, array $flags = []): void {
    foreach ([FALSE, TRUE] as $is_compact) {
      $target = $this->prepareScript('try { ' . $code . ' } catch (\BadMethodCallException $exception) { echo $exception->getMessage(); }');
      $this->runEmbed(...$this->withMode($is_compact, ['--no-killswitch', '--source', $this->buildSource(), '--edition=slim', ...$flags, $target]));

      $this->assertStringContainsString($expected, $this->runScriptWithoutInput($target));
    }
  }

  public static function dataProviderLeftOutFeature(): \Iterator {
    $hint = ' module, which this build leaves out. To add it, embed again with --with=';

    yield 'method' => ["Prompty::task('Ring the bell', fn(): bool => TRUE);", 'Prompty::task() is in the "tasks"' . $hint . 'tasks and any module it needs'];

    yield 'method with another module name' => ["Prompty::box('Soup');", 'Prompty::box() is in the "table-box"' . $hint . 'table-box and any module it needs'];

    yield 'step' => ["Prompty::flow()->suggest('dish', 'Dish name', options: ['pear tart']);", 'PromptyFlow::suggest() is in the "suggest"' . $hint . 'suggest and any module it needs'];

    yield 'step provider' => [<<<'PHP'
      Prompty::flow()->add(new class() implements PromptyStepInterface {
        public function key(): string { return 'dish'; }
        public function widget(): string { return 'suggest'; }
        public function arguments(array $results): array { return ['label' => 'Dish name', 'options' => ['pear tart']]; }
        public function condition(array $results): bool { return TRUE; }
      })->run();
      PHP, 'Prompty::suggest() is in the "suggest"' . $hint . 'suggest and any module it needs', ['--with=flow-tree']];

    yield 'children' => ["Prompty::flow()->confirm('dessert', 'Add dessert?')->children()->text('dish', 'Dish name')->end()->run();", 'PromptyFlow::children() is in the "flow-tree"' . $hint . 'flow-tree and any module it needs'];

    yield 'flow note' => ["Prompty::flow()->note('Soup is off')->run();", 'PromptyFlow::note() is in the "flow-tree"' . $hint . 'flow-tree and any module it needs'];

    yield 'numbering' => ["Prompty::configure(unicode: FALSE, ansi: FALSE); Prompty::flow()->text('dish', 'Dish name', default: 'soup')->run(numbering: TRUE, interactive: FALSE);", '+  Dish name' . PHP_EOL];

    yield 'numbering with flow-tree' => ["Prompty::configure(unicode: FALSE, ansi: FALSE); Prompty::flow()->text('dish', 'Dish name', default: 'soup')->run(numbering: TRUE, interactive: FALSE);", '+  Dish name (1)' . PHP_EOL, ['--with=flow-tree']];

    yield 'has()' => ["echo json_encode([Prompty::has('text'), Prompty::has('tasks'), Prompty::has('soup')]);", '[true,false,false]'];

    yield 'options of modules left out' => ["Prompty::configure(back_key: 'ctrl-b', legend: TRUE, scroll: 2); echo json_encode(Prompty::flow()->text('dish', 'Dish name', default: 'soup')->run(interactive: FALSE));", '{"dish":"soup"}'];
  }

  public function testOutputEditionDraws(): void {
    $target = $this->prepareScript("Prompty::configure(unicode: FALSE, width: 80); Prompty::task('Ring the bell', fn(): bool => TRUE, success: 'Rung'); Prompty::table([['Dish', 'pear tart']]);");

    $this->runEmbed('--no-killswitch', '--source', $this->buildSource(), '--edition=output', $target);

    $output = $this->runScriptWithoutInput($target);
    $this->assertStringContainsString('Ring the bell', $output);
    $this->assertStringContainsString('pear tart', $output);
  }

  /**
   * Write a script that embeds Prompty and then runs the given code.
   */
  protected function prepareScript(string $code): string {
    $target = self::$tmp . '/script.php';
    file_put_contents($target, "<?php\n\n// @embed-start\n// @embed-end\n" . $code . "\n");

    return $target;
  }

  /**
   * Run embed.php and assert that it fails with an error.
   */
  protected function assertEmbedFails(string $expected, string ...$args): void {
    $this->processRun('php', [self::$root . '/embed.php', ...$args]);
    $this->assertProcessFailed();
    $this->assertStringContainsString($expected, $this->processGet()->getOutput() . $this->processGet()->getErrorOutput());
  }

}
