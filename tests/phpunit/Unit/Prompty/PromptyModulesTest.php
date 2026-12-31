<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests how the classes and the methods of the modules fit together.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyRuntime::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyModulesTest extends PromptyTestCase {

  /**
   * Tests that a script cannot obtain the instance.
   */
  public function testInstanceIsNotPublic(): void {
    $this->assertFalse((new \ReflectionMethod(Prompty::class, 'runtime'))->isPublic());
    $this->assertFalse((new \ReflectionMethod(Prompty::class, '__construct'))->isPublic());
  }

  /**
   * Tests that PHP can declare the classes before it runs the file.
   */
  #[Group('module:flow')]
  public function testPublicClassesArePlain(): void {
    foreach ([Prompty::class, PromptyFlow::class] as $class) {
      $reflection = new \ReflectionClass($class);

      $this->assertTrue($reflection->isFinal(), $class);
      $this->assertFalse($reflection->getParentClass(), $class);
      $this->assertSame([], $reflection->getInterfaceNames(), $class);
    }
  }

  /**
   * Tests the rules that each file of the source follows.
   */
  #[Group('source')]
  public function testSourceRules(): void {
    $root = dirname(__DIR__, 4);
    $paths = ['Prompty' => $root . '/Prompty.php'];

    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
      $this->assertInstanceOf(\SplFileInfo::class, $file);
      $paths[$file->getBasename('.php')] = $file->getPathname();
    }

    $this->assertArrayHasKey('PromptyFlowRunner', $paths);
    $public = ['Prompty', 'PromptyFlow', 'PromptyStepInterface'];
    $interfaces = [];

    foreach ($paths as $name => $path) {
      $source = (string) file_get_contents($path);
      $tokens = array_values(array_filter(\PhpToken::tokenize($source), static fn(\PhpToken $token): bool => !$token->isIgnorable()));

      $this->assertSame(!in_array($name, $public, TRUE), str_contains($source, "\n * @prompty-internal\n"), $name . ' is either part of the public API or tagged as internal.');

      foreach ($tokens as $index => $token) {
        $this->assertFalse($token->is(T_TRAIT), $name . ' is a trait.');
        $is_name = $token->is(['Prompty', '\Prompty', '\\' . Prompty::class]) && !$tokens[$index - 1]->is([T_NAMESPACE, T_OBJECT_OPERATOR]);
        $this->assertFalse($is_name && $name !== 'Prompty', $name . ' names Prompty.');

        if ($token->is(T_INTERFACE)) {
          $interfaces[] = $name;
        }
      }
    }

    $this->assertSame(['PromptyStepInterface'], $interfaces);
  }

  /**
   * Tests that each public method documents its parameters.
   */
  public function testEveryPublicMethodIsDocumented(): void {
    $this->assertMethodsAreDocumented(Prompty::class);
  }

  #[Group('module:flow')]
  public function testEveryPublicStepIsDocumented(): void {
    $this->assertMethodsAreDocumented(PromptyFlow::class);
  }

  /**
   * Assert that each public method of a class documents its parameters.
   *
   * @param class-string $class
   *   The class.
   */
  protected function assertMethodsAreDocumented(string $class): void {
    foreach ($this->publicApi(new \ReflectionClass($class)) as $method) {
      if (str_starts_with($method->getName(), '__')) {
        continue;
      }

      $names = array_map(static fn(\ReflectionParameter $parameter): string => $parameter->getName(), $method->getParameters());
      preg_match_all('/@param [^$\n]+ (?:\.{3})?\$(\w+)\n/', (string) $method->getDocComment(), $documented);
      $this->assertSame($names, $documented[1], sprintf('%s::%s() does not document its parameters.', $class, $method->getName()));
    }
  }

  /**
   * List the public methods an application calls.
   *
   * Those of Prompty are static.
   *
   * @param \ReflectionClass<object> $class
   *   The class.
   *
   * @return list<\ReflectionMethod>
   *   The methods.
   */
  protected function publicApi(\ReflectionClass $class): array {
    $is_flow = $class->getName() === PromptyFlow::class;

    return array_values(array_filter($class->getMethods(\ReflectionMethod::IS_PUBLIC), static fn(\ReflectionMethod $method): bool => $is_flow || $method->isStatic()));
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

  public function testModulesNameTheMethods(): void {
    $modules = ['base', ...array_values($this->taggedMethods(Prompty::class))];

    // The input module holds only classes.
    $this->assertEqualsCanonicalizing(array_values(array_diff(Prompty::MODULES, ['input'])), array_values(array_unique($modules)));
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
    $this->expectException(\BadMethodCallException::class);
    $this->expectExceptionMessage(sprintf('Prompty::%s() is in the "%s" module, which this build leaves out. To add it, embed again with --with=%2$s and any module it needs, or use the full Prompty.php.', $method, $module));

    // No build leaves out the module 'kitchen', so a list stands in for one.
    if ($module === 'kitchen') {
      PromptyRuntime::rejectCall('Prompty', $method, ['soup' => 'kitchen']);
    }

    $this->callStatic(Prompty::class, $method);
  }

  public static function dataProviderMissingMethod(): \Iterator {
    yield 'stand-in' => ['soup', 'kitchen'];

    yield 'stand-in, other case' => ['SOUP', 'kitchen'];

    yield from self::leftOut([...self::WIDGETS, 'flow' => 'flow', 'table' => 'table-box', 'box' => 'table-box', 'TASK' => 'tasks']);
  }

  /**
   * Tests that a step of a module left out names the module.
   *
   * A full build leaves out no step, so this checks only that it lists none.
   */
  #[Group('module:flow')]
  public function testMissingStep(): void {
    $missing = (new \ReflectionClassConstant(PromptyFlow::class, 'MISSING'))->getValue();
    $left_out = iterator_to_array(self::leftOut(self::WIDGETS));
    $this->assertIsArray($missing);
    $this->assertEqualsCanonicalizing(array_keys($left_out), array_keys($missing));

    foreach ($left_out as [$method, $module]) {
      // PHP matches method names without case.
      foreach ([$method, strtoupper($method)] as $name) {
        try {
          $this->callInstance(Prompty::flow(), $name, 'dish', label: 'Dish name');
          $this->fail(sprintf('PromptyFlow::%s() was called.', $name));
        }
        catch (\BadMethodCallException $bad_method_call_exception) {
          $this->assertSame(sprintf('PromptyFlow::%s() is in the "%s" module, which this build leaves out. To add it, embed again with --with=%2$s and any module it needs, or use the full Prompty.php.', $name, $module), $bad_method_call_exception->getMessage());
        }
      }
    }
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
    'textarea' => 'textarea',
    'password' => 'password',
    'number' => 'number',
    'select' => 'select',
    'multiselect' => 'multiselect',
    'suggest' => 'suggest',
    'path' => 'path',
    'confirm' => 'confirm',
    'pause' => 'pause',
    'task' => 'tasks',
    'progress' => 'tasks',
  ];

  /**
   * The methods of modules this build leaves out, as data provider rows.
   *
   * @param array<string, string> $methods
   *   The module of each method, keyed by the method name.
   *
   * @return \Iterator<string, array{string, string}>
   *   The method and its module, keyed by the method name.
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

}
