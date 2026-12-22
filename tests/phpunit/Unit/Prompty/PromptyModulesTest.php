<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyBase;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyFlowTrait;
use AlexSkrypnyk\Prompty\PromptyLegendTrait;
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
    'isReplaying' => PromptyStepBackTrait::class,
    'backTarget' => PromptyStepBackTrait::class,
    'openStep' => PromptyStepBackTrait::class,
    'reopenStep' => PromptyStepBackTrait::class,
    'resetStepBack' => PromptyStepBackTrait::class,
    'renderLegend' => PromptyLegendTrait::class,
    'numberLabel' => PromptyFlowTrait::class,
    'settleOpen' => PromptyFlowTrait::class,
  ];

  public function testOnlySeamsAreOverridden(): void {
    $base_methods = $this->declaredMethods(PromptyBase::class);
    $overrides = [];

    foreach (class_uses(Prompty::class) as $trait) {
      foreach (array_intersect($this->declaredMethods($trait), $base_methods) as $method) {
        $this->assertArrayNotHasKey($method, $overrides, sprintf('More than 1 module overrides %s().', $method));
        $overrides[$method] = $trait;
      }
    }

    ksort($overrides);
    $expected = self::SEAMS;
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
    yield 'outputTarget' => ['outputTarget', [], NULL];

    yield 'captureWrite' => ['captureWrite', ['soup', NULL], FALSE];

    yield 'isCapturedByStream' => ['isCapturedByStream', [], FALSE];

    yield 'previousAnswer' => ['previousAnswer', [['previous' => 'soup'], 'salad', is_string(...)], 'salad'];

    yield 'requestBack' => ['requestBack', ['ctrl-u'], FALSE];

    yield 'recordAsked' => ['recordAsked', [], NULL];

    yield 'recordInput' => ['recordInput', ['soup'], NULL];

    yield 'isReplaying' => ['isReplaying', [], FALSE];

    yield 'backTarget' => ['backTarget', [], NULL];

    yield 'openStep' => ['openStep', ['dish', ['depth' => 1]], ['depth' => 1]];

    yield 'reopenStep' => ['reopenStep', [], FALSE];

    yield 'resetStepBack' => ['resetStepBack', [], NULL];

    yield 'renderLegend' => ['renderLegend', ['text', 1, [1 => TRUE]], []];

    yield 'numberLabel' => ['numberLabel', ["Di\x07sh", ['number' => '2']], 'Dish'];

    yield 'settleOpen' => ['settleOpen', ['soup', [1 => TRUE]], [1 => TRUE]];
  }

  public function testEverySeamIsTestedInBase(): void {
    $this->assertEqualsCanonicalizing(array_keys(self::SEAMS), array_column(iterator_to_array(self::dataProviderSeamIsNeutralInBase()), 0));
  }

  public function testBaseDrawsWithoutModules(): void {
    $base = $this->createBase();

    $output = $this->captureOutput(function () use ($base): void {
      $rows = $this->callProtected($base, 'printLines', ['soup', 'salad']);
      $this->callProtected($base, 'clearRows', $rows);
    });

    $this->assertSame("soup\nsalad\n\r", $output);
    $this->assertSame(0, $this->getProperty($base, 'rows'));
  }

  /**
   * Create an instance of the base class with no module.
   */
  protected function createBase(): PromptyBase {
    return new class() extends PromptyBase {

      public function __construct() {
        $this->cfgWidth = 80;
        parent::__construct();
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
