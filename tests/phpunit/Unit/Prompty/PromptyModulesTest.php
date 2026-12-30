<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyBase;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyFlowBase;
use AlexSkrypnyk\Prompty\PromptyFlowTreeStepTrait;
use AlexSkrypnyk\Prompty\PromptyFlowTreeTrait;
use AlexSkrypnyk\Prompty\PromptyLegendTrait;
use AlexSkrypnyk\Prompty\PromptyOutput;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptySeams;
use AlexSkrypnyk\Prompty\PromptyStepBackTrait;
use AlexSkrypnyk\Prompty\PromptyTasksTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how the base class and the module traits fit together.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyFlow::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyModulesTest extends PromptyTestCase {

  /**
   * The methods a module overrides, with the trait that overrides each.
   */
  protected const array SEAMS = [
    'outputTarget' => PromptyTasksTrait::class,
    'captureWrite' => PromptyTasksTrait::class,
    'isCapturedByStream' => PromptyTasksTrait::class,
    'previousAnswer' => PromptyStepBackTrait::class,
    'requestBack' => PromptyStepBackTrait::class,
    'recordAsked' => PromptyStepBackTrait::class,
    'recordInput' => PromptyStepBackTrait::class,
    'backTarget' => PromptyStepBackTrait::class,
    'openStep' => PromptyStepBackTrait::class,
    'reopenStep' => PromptyStepBackTrait::class,
    'resetStepBack' => PromptyStepBackTrait::class,
    'renderLegend' => PromptyLegendTrait::class,
    'numberLabel' => PromptyFlowTreeTrait::class,
    'settleOpen' => PromptyFlowTreeTrait::class,
    'assertEntry' => PromptyFlowTreeTrait::class,
    'drawEntry' => PromptyFlowTreeTrait::class,
    'placeStep' => PromptyFlowTreeTrait::class,
    'skipSteps' => PromptyFlowTreeTrait::class,
    'walkChildren' => PromptyFlowTreeTrait::class,
  ];

  /**
   * The builder methods a module overrides, with the trait that overrides each.
   */
  protected const array FLOW_SEAMS = [
    'assertClosed' => PromptyFlowTreeStepTrait::class,
    'emptyScopeMessage' => PromptyFlowTreeStepTrait::class,
  ];

  public function testOnlySeamsAreOverridden(): void {
    $this->assertOnlySeamsAreOverridden(PromptyBase::class, Prompty::class, self::SEAMS);
  }

  #[Group('module:flow')]
  public function testOnlyFlowSeamsAreOverridden(): void {
    $this->assertOnlySeamsAreOverridden(PromptyFlowBase::class, PromptyFlow::class, self::FLOW_SEAMS);
  }

  /**
   * Tests that a script cannot obtain the instance the controls draw through.
   */
  public function testInstanceIsNotPublic(): void {
    $this->assertFalse((new \ReflectionMethod(Prompty::class, 'instance'))->isPublic());
    $this->assertFalse((new \ReflectionMethod(Prompty::class, '__construct'))->isPublic());
  }

  public function testEverySeamIsDeclaredInOneClass(): void {
    $this->assertEqualsCanonicalizing(array_keys(self::SEAMS), $this->declaredMethods(PromptySeams::class));
  }

  /**
   * The modules of the controls, which have no interface.
   */
  protected const array CONTROLS = ['text', 'select', 'multiselect', 'suggest', 'confirm', 'pause'];

  /**
   * Tests that the contract of a module declares what the module adds.
   */
  public function testEveryPublicMethodHasContract(): void {
    $this->assertMethodsHaveContracts(Prompty::class);
  }

  #[Group('module:flow')]
  public function testEveryPublicStepHasContract(): void {
    $this->assertMethodsHaveContracts(PromptyFlow::class);
  }

  /**
   * Assert that each public method of a class is documented in 1 place.
   *
   * Exactly 1 interface declares the method, except that of a control, which
   * the trait documents, and one with a module tag, which documents itself.
   *
   * PHP does not compare parameter names, and callers pass arguments by name,
   * so the names are compared here.
   *
   * @param class-string $class
   *   The composed class.
   */
  protected function assertMethodsHaveContracts(string $class): void {
    $reflection = new \ReflectionClass($class);
    $modules = $this->moduleMethods($class);
    $tagged = $this->taggedMethods($class);
    $names = static fn(\ReflectionMethod $method): array => array_map(static fn(\ReflectionParameter $parameter): string => $parameter->getName(), $method->getParameters());

    foreach ($this->publicApi($reflection) as $method) {
      $name = $method->getName();

      if (str_starts_with($name, '__')) {
        continue;
      }

      $contracts = array_values(array_filter($reflection->getInterfaces(), static fn(\ReflectionClass $interface): bool => $interface->hasMethod($name)));

      if (in_array($modules[$name] ?? NULL, self::CONTROLS, TRUE)) {
        $this->assertSame([], $contracts, sprintf('An interface declares %s::%s().', $class, $name));
        $this->assertMatchesRegularExpression('/@param \S+ \$label\n/', (string) $method->getDocComment(), sprintf('%s::%s() is not documented.', $class, $name));

        continue;
      }

      if (isset($tagged[$name])) {
        $this->assertSame([], $contracts, sprintf('An interface declares %s::%s().', $class, $name));
        preg_match_all('/@param \S+ \$(\w+)\n/', (string) $method->getDocComment(), $documented);
        $this->assertSame($names($method), $documented[1], sprintf('%s::%s() does not document its parameters.', $class, $name));

        continue;
      }

      $this->assertCount(1, $contracts, sprintf('%s::%s() is not declared by exactly 1 interface.', $class, $name));
      $this->assertSame($names($method), $names($contracts[0]->getMethod($name)), sprintf('%s::%s() and its interface name the parameters differently.', $class, $name));

      if (isset($modules[$name])) {
        $this->assertSame($modules[$name], $this->moduleOf($contracts[0]->getName()));
      }
    }
  }

  /**
   * List the public methods an application calls.
   *
   * Those of Prompty are static. The controls call its other public methods.
   *
   * @param \ReflectionClass<object> $class
   *   The class or the trait.
   *
   * @return list<\ReflectionMethod>
   *   The methods.
   */
  protected function publicApi(\ReflectionClass $class): array {
    $is_flow = $class->getName() === PromptyFlow::class || str_ends_with($class->getName(), 'StepTrait');

    return array_values(array_filter($class->getMethods(\ReflectionMethod::IS_PUBLIC), static fn(\ReflectionMethod $method): bool => $is_flow || $method->isStatic()));
  }

  /**
   * Assert that each seam has 1 module that overrides it, and nothing else has.
   *
   * @param class-string $base
   *   The base class.
   * @param class-string $class
   *   The composed class.
   * @param array<string, class-string> $seams
   *   The seams, with the trait that overrides each.
   */
  protected function assertOnlySeamsAreOverridden(string $base, string $class, array $seams): void {
    $base_methods = $this->declaredMethods($base);
    $traits = class_uses($class) ?: [];
    $overrides = [];

    foreach ($traits as $trait) {
      foreach (array_intersect($this->declaredMethods($trait), $base_methods) as $method) {
        $this->assertArrayNotHasKey($method, $overrides, sprintf('More than 1 module overrides %s().', $method));
        $overrides[$method] = $trait;
      }
    }

    ksort($overrides);
    $expected = array_intersect($seams, $traits);
    ksort($expected);

    $this->assertSame($expected, $overrides);
  }

  /**
   * Tests what a seam does in a build without the module that overrides it.
   *
   * @param string $method
   *   The seam.
   * @param list<mixed> $arguments
   *   The arguments to call it with.
   * @param mixed $expected
   *   The value it returns.
   */
  #[DataProvider('dataProviderSeamIsNeutralInBase')]
  public function testSeamIsNeutralInBase(string $method, array $arguments, mixed $expected): void {
    $base = $this->createBase();

    $output = $this->captureOutput(function () use ($base, $method, $arguments, &$actual): void {
      $actual = $this->callProtected($base, $method, ...$arguments);
    });

    $this->assertSame($expected, $actual);
    $this->assertSame('', $output);
  }

  public static function dataProviderSeamIsNeutralInBase(): \Iterator {
    yield 'outputTarget' => ['outputTarget', ['soup'], 'soup'];

    yield 'captureWrite' => ['captureWrite', ['soup', NULL], FALSE];

    yield 'isCapturedByStream' => ['isCapturedByStream', [], FALSE];

    yield 'previousAnswer' => ['previousAnswer', [['previous' => 'soup'], 'salad', is_string(...)], 'salad'];

    yield 'requestBack' => ['requestBack', ['ctrl-u'], FALSE];

    yield 'recordAsked' => ['recordAsked', [], NULL];

    yield 'recordInput' => ['recordInput', ['soup'], NULL];

    yield 'backTarget' => ['backTarget', [], NULL];

    yield 'openStep' => ['openStep', ['dish', ['depth' => 1]], ['depth' => 1]];

    yield 'reopenStep' => ['reopenStep', [], FALSE];

    yield 'resetStepBack' => ['resetStepBack', [], NULL];

    yield 'renderLegend' => ['renderLegend', ['text', 1, [1 => TRUE]], []];

    yield 'numberLabel' => ['numberLabel', ["Di\x07sh", ['number' => '2']], 'Dish'];

    yield 'settleOpen' => ['settleOpen', ['soup', [1 => TRUE]], [1 => TRUE]];

    yield 'assertEntry' => ['assertEntry', [['__note' => 'Soup is off', '__type' => 'soup']], NULL];

    yield 'drawEntry' => ['drawEntry', [['__section' => 'Soup'], [], 0], NULL];

    yield 'placeStep' => ['placeStep', [['__key' => 'dish'], [], 0, ['numbering' => 'total'], '1', 2], ['number' => NULL, 'total' => NULL]];

    yield 'skipSteps' => ['skipSteps', [[['__key' => 'dish']]], NULL];

    yield 'walkChildren' => ['walkChildren', [[['__key' => 'dish']], ['depth' => 0, 'number' => '1'], []], 'done'];
  }

  public function testEverySeamIsTestedInBase(): void {
    $this->assertEqualsCanonicalizing(array_keys(self::SEAMS), array_column(iterator_to_array(self::dataProviderSeamIsNeutralInBase()), 0));
  }

  public function testBaseDrawsWithoutModules(): void {
    $output = $this->getProperty($this->createBase(), 'output');
    $this->assertInstanceOf(PromptyOutput::class, $output);

    $drawn = $this->captureOutput(function () use ($output): void {
      $output->clearRows($output->printLines(['soup', 'salad']));
    });

    $this->assertSame("soup\nsalad\n\r", $drawn);
    $this->assertSame(0, $output->rows());
  }

  #[DataProvider('dataProviderHas')]
  public function testHas(string $module, bool $expected): void {
    $this->assertSame($expected, Prompty::has($module));
  }

  public static function dataProviderHas(): \Iterator {
    foreach (Prompty::MODULES as $module) {
      yield $module => [$module, TRUE];
    }

    yield 'unknown name' => ['soup', FALSE];

    yield 'empty name' => ['', FALSE];

    yield 'other case' => ['Base', FALSE];
  }

  public function testModulesNameTheTraitsAndMethods(): void {
    $modules = ['base'];

    foreach (class_uses(Prompty::class) as $trait) {
      $modules[] = $this->moduleOf($trait);
    }

    array_push($modules, ...array_values($this->taggedMethods(Prompty::class)));

    $this->assertSame(Prompty::MODULES, array_values(array_unique($modules)));
  }

  /**
   * Tests that a build lists only the methods it lost, and a full build none.
   */
  public function testMissingMethodsAreLeftOut(): void {
    $this->assertMissingMethodsAreLeftOut(Prompty::class);
  }

  #[Group('module:flow')]
  public function testMissingStepsAreLeftOut(): void {
    $this->assertMissingMethodsAreLeftOut(PromptyFlow::class);
  }

  #[DataProvider('dataProviderMissingMethod')]
  public function testMissingMethod(string $method, string $module): void {
    // No build leaves out the module 'kitchen', so a class stands in for one.
    $class = $module === 'kitchen' ? (new class() extends PromptyBase {

      protected const array MISSING = ['soup' => 'kitchen'];

      public function __construct() {}

    })::class : Prompty::class;

    $this->expectException(\BadMethodCallException::class);
    $this->expectExceptionMessage(sprintf('Prompty::%s() is in the "%s" module, which this build leaves out. To add it, embed again with --with=%2$s and any module it needs, or use the full Prompty.php.', $method, $module));

    $this->callStatic($class, $method);
  }

  public static function dataProviderMissingMethod(): \Iterator {
    yield 'stand-in' => ['soup', 'kitchen'];

    yield 'stand-in, other case' => ['SOUP', 'kitchen'];

    yield from self::leftOut([...self::WIDGETS, 'flow' => 'flow', 'table' => 'table-box', 'box' => 'table-box', 'TASK' => 'tasks']);
  }

  #[DataProvider('dataProviderMissingStep')]
  #[Group('module:flow')]
  public function testMissingStep(string $method, string $module): void {
    $runner = static fn(array $steps, array $options): ?array => NULL;
    // No build leaves out the module 'kitchen', so a class stands in for one.
    $flow = $module === 'kitchen' ? new class($runner) extends PromptyFlowBase {

      protected const array MISSING = ['soup' => 'kitchen'];

    } : new PromptyFlow($runner);

    $this->expectException(\BadMethodCallException::class);
    $this->expectExceptionMessage(sprintf('PromptyFlow::%s() is in the "%s" module, which this build leaves out. To add it, embed again with --with=%2$s and any module it needs, or use the full Prompty.php.', $method, $module));

    $this->callInstance($flow, $method, 'dish', label: 'Dish name');
  }

  public static function dataProviderMissingStep(): \Iterator {
    yield 'stand-in' => ['soup', 'kitchen'];

    yield 'stand-in, other case' => ['SOUP', 'kitchen'];

    yield from self::leftOut([...self::WIDGETS, 'TASK' => 'tasks']);
  }

  public function testUndefinedMethod(): void {
    $this->expectException(\Error::class);
    $this->expectExceptionMessage('Call to undefined method Prompty::soup().');

    $this->callStatic(Prompty::class, 'soup');
  }

  #[Group('module:flow')]
  public function testUndefinedStep(): void {
    $this->expectException(\Error::class);
    $this->expectExceptionMessage('Call to undefined method PromptyFlow::soup().');

    $this->callInstance(Prompty::flow(), 'soup');
  }

  public function testOptionsOfEveryModuleAreAccepted(): void {
    $this->createAndSetInstance();

    Prompty::configure(scroll: 3, legend: TRUE, back_key: 'ctrl-b');

    $config = Prompty::config();
    $this->assertSame('ctrl-b', $config['back_key']);
    $this->assertTrue($config['legend']);
    $this->assertSame(3, $config['scroll']);
  }

  /**
   * Tests that a test class belongs to a module.
   *
   * A build excludes the tests of the modules it leaves out by group, so a
   * class without one would run against every build.
   */
  public function testEveryUnitTestClassHasModule(): void {
    foreach (glob(__DIR__ . '/*Test.php') ?: [] as $path) {
      $this->assertMatchesRegularExpression('/^#\[Group\(\'module:[a-z-]+\'\)\]$/m', (string) file_get_contents($path), basename($path) . ' has no module group.');
    }
  }

  /**
   * The modules of the methods and steps that widget modules add.
   */
  protected const array WIDGETS = [
    'text' => 'text',
    'select' => 'select',
    'multiselect' => 'multiselect',
    'suggest' => 'suggest',
    'confirm' => 'confirm',
    'pause' => 'pause',
    'task' => 'tasks',
  ];

  /**
   * The methods of modules this build leaves out, as data provider rows.
   *
   * @param array<string, string> $methods
   *   The module of each method, keyed by the method name.
   */
  protected static function leftOut(array $methods): \Iterator {
    foreach ($methods as $method => $module) {
      if (!Prompty::has($module)) {
        yield $method => [$method, $module];
      }
    }
  }

  /**
   * Call a static method by name, which static analysis cannot resolve.
   */
  protected function callStatic(string $class, string $method): mixed {
    /** @var callable $callable */
    $callable = [$class, $method];

    return $callable();
  }

  /**
   * Call a method by name, which static analysis cannot resolve.
   */
  protected function callInstance(object $instance, string $method, mixed ...$arguments): mixed {
    /** @var callable $callable */
    $callable = [$instance, $method];

    return $callable(...$arguments);
  }

  /**
   * Read the module a trait or an interface names in its docblock.
   *
   * @param class-string $trait
   *   The trait or the interface.
   *
   * @return string
   *   The module name.
   */
  protected function moduleOf(string $trait): string {
    if (preg_match('/@prompty-module (\S+)/', (string) (new \ReflectionClass($trait))->getDocComment(), $match) !== 1) {
      $this->fail(sprintf('%s names no module.', $trait));
    }

    return $match[1];
  }

  /**
   * List the public methods of a class whose docblock names a module.
   *
   * @param class-string $class
   *   The composed class.
   *
   * @return array<string, string>
   *   The module of each method, keyed by the method name.
   */
  protected function taggedMethods(string $class): array {
    $methods = [];

    foreach ($this->publicApi(new \ReflectionClass($class)) as $method) {
      if (preg_match('/@prompty-module (\S+)/', (string) $method->getDocComment(), $match) === 1) {
        $methods[$method->getName()] = $match[1];
      }
    }

    return $methods;
  }

  /**
   * List the public methods that the modules of the build add to a class.
   *
   * @param class-string $class
   *   The composed class.
   *
   * @return array<string, string>
   *   The module of each method, keyed by the method name.
   */
  protected function moduleMethods(string $class): array {
    $methods = [];

    foreach (class_uses($class) ?: [] as $trait) {
      foreach ($this->publicApi(new \ReflectionClass($trait)) as $method) {
        $methods[$method->getName()] = $this->moduleOf($trait);
      }
    }

    return $methods;
  }

  /**
   * Assert that MISSING lists methods the class lacks, of modules left out.
   *
   * @param class-string $class
   *   The composed class.
   */
  protected function assertMissingMethodsAreLeftOut(string $class): void {
    $missing = (new \ReflectionClassConstant($class, 'MISSING'))->getValue();
    $this->assertIsArray($missing);

    foreach ($missing as $method => $module) {
      $this->assertIsString($module);
      $this->assertFalse(Prompty::has($module), sprintf('This build has the "%s" module, and lists %s() as missing.', $module, $method));
      $this->assertFalse(method_exists($class, (string) $method), sprintf('%s has %s(), and lists it as missing.', $class, $method));
    }
  }

  /**
   * Create an instance of the base class with no module.
   */
  protected function createBase(): PromptyBase {
    return new class() extends PromptyBase {

      public function __construct() {
        parent::__construct(new PromptyRuntime(new PromptyConfig(width: 80)));
      }

    };
  }

  /**
   * List the methods a class or a trait declares itself.
   *
   * @param class-string $name
   *   The class or the trait.
   *
   * @return list<string>
   *   The method names.
   */
  protected function declaredMethods(string $name): array {
    return array_map(static fn(\ReflectionMethod $method): string => $method->getName(), (new \ReflectionClass($name))->getMethods());
  }

}
