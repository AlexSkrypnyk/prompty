<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Tells a control or a task about the flow step it runs in.
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 *
 * @prompty-module flow
 * @prompty-internal
 */
class PromptyFlowStep extends PromptyStepContext {

  /**
   * The tree the step is placed in.
   */
  protected PromptyFlowTree $tree;

  /**
   * The steps to go back to.
   */
  protected PromptyStepBack $stepBack;

  /**
   * The step array.
   *
   * @var array<string, mixed>
   */
  protected array $step;

  /**
   * The steps after it at the same depth.
   *
   * @var list<array<string, mixed>>
   */
  protected array $rest;

  /**
   * The nesting depth of the step.
   */
  protected int $depth;

  /**
   * The number of the step and the total to draw with it.
   *
   * @var array{number: string|null, total: int|null}
   */
  protected array $place;

  /**
   * The answers given before the step.
   *
   * @var PromptyAnswers
   */
  protected array $results;

  /**
   * The answer the environment holds for the step, or NULL.
   */
  protected ?string $discovered;

  /**
   * Constructs the context of a step that is reached.
   *
   * @param PromptyRuntime $runtime
   *   What the library shares.
   * @param PromptyFlowTree $tree
   *   The tree the step is placed in.
   * @param PromptyStepBack $step_back
   *   The journal the step is started in.
   * @param array<string, mixed> $step
   *   The step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the step.
   * @param array{number: string|null, total: int|null} $place
   *   The number of the step and the total, from PromptyFlowTree::place().
   * @param PromptyAnswers $results
   *   The answers given before the step.
   */
  public function __construct(PromptyRuntime $runtime, PromptyFlowTree $tree, PromptyStepBack $step_back, array $step, array $rest, int $depth, array $place, array $results) {
    parent::__construct($runtime->text);

    $this->tree = $tree;
    $this->stepBack = $step_back;
    $this->step = $step;
    $this->rest = $rest;
    $this->depth = $depth;
    $this->place = $place;
    $this->results = $results;

    $value = getenv($runtime->settings->current()->envPrefix . strtoupper($this->key()));
    $this->discovered = $value === FALSE ? NULL : $value;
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
    return $this->tree->open();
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
    return $this->discovered;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function label(string $label): string {
    return $this->tree->numbered(parent::label($label), $this->place['number'], $this->place['total']);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function settle(mixed $answer): array {
    return $this->tree->settle($this->step, $this->rest, $this->depth, $answer, $this->results);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function previous(mixed $default, \Closure $accepts): mixed {
    return $this->hasPrevious($accepts) ? $this->stepBack->keptInput($this->key()) : $default;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function hasPrevious(\Closure $accepts): bool {
    $input = $this->stepBack->keptInput($this->key());

    return $input !== NULL && $accepts($input);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function recordAsked(): void {
    $this->stepBack->markAsked();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function recordInput(mixed $input): void {
    $this->stepBack->keepInput($this->key(), $input);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function canStepBack(): bool {
    return $this->stepBack->canStepBack();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function requestBack(string $key): bool {
    return $this->stepBack->request($key);
  }

  /**
   * Returns the key of the step.
   */
  protected function key(): string {
    /** @var string $key */
    $key = $this->step['__key'];

    return $key;
  }

}
