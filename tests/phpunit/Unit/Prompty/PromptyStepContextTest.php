<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\PromptyStepContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests for the context of a control or a task outside a flow.
 */
#[CoversClass(PromptyStepContext::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyStepContextTest extends PromptyTestCase {

  /**
   * Tests the neutral answer of each method.
   *
   * @param string $method
   *   The method.
   * @param list<mixed> $arguments
   *   The arguments to call it with.
   * @param mixed $expected
   *   The value it returns.
   */
  #[DataProvider('dataProviderNeutralAnswer')]
  public function testNeutralAnswer(string $method, array $arguments, mixed $expected): void {
    $context = $this->createContext();

    $output = $this->captureOutput(function () use ($context, $method, $arguments, &$actual): void {
      $actual = $this->callProtected($context, $method, ...$arguments);
    });

    $this->assertSame($expected, $actual);
    $this->assertSame('', $output);
  }

  public static function dataProviderNeutralAnswer(): \Iterator {
    $rejects = static fn(mixed $input): never => throw new \LogicException('There is no previous input to check.');

    yield 'isStandalone' => ['isStandalone', [], TRUE];

    yield 'depth' => ['depth', [], 0];

    yield 'open' => ['open', [], []];

    yield 'results' => ['results', [], []];

    yield 'discovered' => ['discovered', [], NULL];

    yield 'label' => ['label', ['Dish'], 'Dish'];

    yield 'label with control characters' => ['label', ["\033[31mDi\x07sh\033[0m\n(1)"], 'Dish (1)'];

    yield 'settle' => ['settle', ['soup'], []];

    yield 'previous' => ['previous', ['salad', $rejects], 'salad'];

    yield 'previous without a default' => ['previous', [NULL, $rejects], NULL];

    yield 'hasPrevious' => ['hasPrevious', [$rejects], FALSE];

    yield 'recordAsked' => ['recordAsked', [], NULL];

    yield 'recordInput' => ['recordInput', ['soup'], NULL];

    yield 'canStepBack' => ['canStepBack', [], FALSE];

    yield 'requestBack' => ['requestBack', ['ctrl-u'], FALSE];
  }

  public function testEveryMethodIsTested(): void {
    $methods = array_map(static fn(\ReflectionMethod $method): string => $method->getName(), (new \ReflectionClass(PromptyStepContext::class))->getMethods());
    $methods = array_values(array_diff($methods, ['__construct']));
    $tested = array_values(array_unique(array_column(iterator_to_array(self::dataProviderNeutralAnswer()), 0)));
    sort($methods);
    sort($tested);

    $this->assertSame($methods, $tested);
  }

  /**
   * Tests that nothing recorded in a context changes what it answers.
   */
  public function testContextKeepsNoState(): void {
    $context = $this->createContext();
    $context->recordAsked();
    $context->recordInput('soup');
    $context->settle('soup');

    $this->assertSame('salad', $context->previous('salad', is_string(...)));
    $this->assertFalse($context->hasPrevious(is_string(...)));
    $this->assertFalse($context->canStepBack());
    $this->assertSame([], $context->open());
    $this->assertSame([], $context->results());
  }

  protected function createContext(): PromptyStepContext {
    return new PromptyStepContext($this->promptyRuntime($this->createInstance())->text);
  }

}
