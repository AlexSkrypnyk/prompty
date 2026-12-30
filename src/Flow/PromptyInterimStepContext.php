<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Tells a control or a task about the flow step it runs in.
 *
 * Reads the context array of the walk, and asks the instance that runs the
 * flow for the rest.
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 *
 * @prompty-module flow
 * @prompty-internal
 */
class PromptyInterimStepContext extends PromptyStepContext {

  /**
   * The instance that runs the flow.
   */
  protected Prompty $prompty;

  /**
   * The context array of the step.
   *
   * @var array<string, mixed>
   */
  protected array $ctx;

  /**
   * Which depth levels have siblings to come.
   *
   * @var array<int, bool>
   */
  protected array $open;

  /**
   * The nesting depth of the step.
   */
  protected int $depth;

  /**
   * The answers collected so far.
   *
   * @var PromptyAnswers
   */
  protected array $results;

  /**
   * Constructs the context of a step.
   *
   * @param \AlexSkrypnyk\Prompty\Prompty $prompty
   *   The instance that runs the flow.
   * @param PromptyText $text
   *   Makes labels printable.
   * @param array<string, mixed> $ctx
   *   The context array of the step.
   */
  public function __construct(Prompty $prompty, PromptyText $text, array $ctx) {
    parent::__construct($text);

    $this->prompty = $prompty;
    $this->ctx = $ctx;
    /** @var array<int, bool> $open */
    $open = $ctx['open'];
    $this->open = $open;
    /** @var int $depth */
    $depth = $ctx['depth'];
    $this->depth = $depth;
    /** @var PromptyAnswers $results */
    $results = $ctx['results'];
    $this->results = $results;
  }

  /**
   * Returns the context array of the step.
   *
   * @return array<string, mixed>
   *   The array, for a task that takes it as its 'ctx' argument.
   */
  public function ctx(): array {
    return $this->ctx;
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
    return $this->depth;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function open(): array {
    return $this->open;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function results(): array {
    return $this->results;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function discovered(): mixed {
    return $this->ctx['discovered'];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function label(string $label): string {
    return $this->prompty->numberLabel(parent::label($label), $this->ctx);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function settle(mixed $answer): array {
    return $this->open = $this->prompty->settleOpen($answer, $this->open);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function previous(mixed $default, \Closure $accepts): mixed {
    return $this->prompty->previousAnswer($this->ctx, $default, $accepts);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function hasPrevious(\Closure $accepts): bool {
    return array_key_exists('previous', $this->ctx) && $accepts($this->ctx['previous']);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function recordAsked(): void {
    $this->prompty->recordAsked();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function recordInput(mixed $input): void {
    $this->prompty->recordInput($input);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function canStepBack(): bool {
    return $this->prompty->canStepBack();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function requestBack(string $key): bool {
    return $this->prompty->requestBack($key);
  }

}
