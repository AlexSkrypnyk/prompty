<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\PromptyStepInterface;

/**
 * A step provider whose widget and arguments a test can choose.
 */
final class PromptyFlowBuilderTestStep implements PromptyStepInterface {

  /**
   * The methods the flow called, in order.
   *
   * @var list<string>
   */
  public array $calls = [];

  /**
   * The answers arguments() received.
   *
   * @var list<array<string, mixed>>
   */
  public array $results = [];

  /**
   * Constructs the step.
   *
   * @param string $widget
   *   The widget the step names.
   * @param array<array-key, mixed>|null $arguments
   *   The arguments the step returns, or NULL for a select built from the
   *   dish answer.
   */
  public function __construct(
    protected string $widget = 'select',
    protected ?array $arguments = NULL,
  ) {
  }

  public function key(): string {
    return 'dessert';
  }

  public function widget(): string {
    $this->calls[] = 'widget';

    return $this->widget;
  }

  public function arguments(array $results): array {
    $this->calls[] = 'arguments';
    $this->results[] = $results;
    $dish = is_string($results['dish'] ?? NULL) ? $results['dish'] : '';

    /** @var array<string, mixed> $arguments */
    $arguments = $this->arguments ?? ['label' => 'Dessert for ' . $dish, 'options' => ['tart' => 'Tart', 'compote' => 'Compote']];

    return $arguments;
  }

  public function condition(array $results): bool {
    $this->calls[] = 'condition';

    return $results['dish'] !== '';
  }

}
