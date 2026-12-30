<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\PromptyStepContext;
use AlexSkrypnyk\Prompty\PromptyText;

/**
 * Places a control at a step of a flow that does not run.
 */
class PromptyStepContextStub extends PromptyStepContext {

  /**
   * Constructs a stub.
   *
   * @param \AlexSkrypnyk\Prompty\PromptyText $text
   *   Makes labels printable.
   * @param array{depth?: int, open?: array<int, bool>, number?: string|null, discovered?: mixed} $step
   *   What the context returns. A missing key returns what a context outside a
   *   flow does.
   */
  public function __construct(PromptyText $text, protected array $step) {
    parent::__construct($text);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function isStandalone(): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function depth(): int {
    return $this->step['depth'] ?? 0;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function open(): array {
    return $this->step['open'] ?? [];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function discovered(): mixed {
    return $this->step['discovered'] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function label(string $label): string {
    $number = $this->step['number'] ?? NULL;

    return parent::label($label) . ($number === NULL ? '' : ' (' . $number . ')');
  }

}
