<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Connects the seams of stepping back to the state of the running flow.
 *
 * @prompty-module flow
 */
trait PromptyStepBackTrait {

  /**
   * The steps, inputs and replay of the running flow, created on first use.
   */
  protected ?PromptyStepBack $stepBack = NULL;

  /**
   * Returns the step back state of the running flow.
   */
  protected function stepBack(): PromptyStepBack {
    return $this->stepBack ??= new PromptyStepBack($this->settings, $this->output);
  }

  /**
   * Checks whether a key steps back, and records the request when it does.
   *
   * The key steps back only in a flow step that has an earlier step to
   * reopen; anywhere else it does nothing.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE when the widget ends so the flow can reopen an earlier step.
   */
  #[\Override]
  public function requestBack(string $key): bool {
    return $this->pending !== NULL && $this->stepBack()->request($key);
  }

  /**
   * Checks whether the back key reopens an earlier step.
   *
   * @return bool
   *   TRUE when a back key is configured and a flow step runs that has an
   *   earlier step to reopen.
   */
  public function canStepBack(): bool {
    return $this->settings->current()->backKey !== '' && $this->pending !== NULL && $this->backTarget() !== NULL;
  }

  /**
   * Finds the journal entry of the step to reopen when stepping back.
   *
   * @return int|null
   *   The index of the entry in the journal, or NULL when there is none.
   */
  #[\Override]
  protected function backTarget(): ?int {
    return $this->stepBack()->target();
  }

  /**
   * Prepares a step's context, and decides whether the step is replayed.
   *
   * @param string $key
   *   The step key.
   * @param array<string, mixed> $ctx
   *   The flow context.
   *
   * @return array<string, mixed>
   *   The context, with 'previous' set to the input an answered step was
   *   accepted with, and 'replayed' to the answer of a step to replay.
   */
  #[\Override]
  protected function openStep(string $key, array $ctx): array {
    /** @var int $depth */
    $depth = $ctx['depth'];
    $previous = $this->stepBack()->keptInput($key);
    $replayed = $this->stepBack()->startStep($key, $depth);

    if ($previous !== NULL) {
      $ctx['previous'] = $previous;
    }

    if ($replayed !== NULL) {
      $ctx['replayed'] = $replayed;
    }

    return $ctx;
  }

  /**
   * Checks whether the walk replays steps before the reopened one.
   *
   * @return bool
   *   TRUE until the walk reaches the reopened step.
   */
  protected function isReplaying(): bool {
    return $this->stepBack()->isReplaying();
  }

  /**
   * Erases the steps drawn since the step to reopen, and plans the replay.
   *
   * @return bool
   *   TRUE when requestBack() chose a step to reopen.
   */
  #[\Override]
  protected function reopenStep(): bool {
    return $this->stepBack()->reopen($this->runtime->results);
  }

  /**
   * Clears the state stepping back keeps for the running flow.
   */
  #[\Override]
  protected function resetStepBack(): void {
    $this->stepBack()->reset();
  }

  /**
   * Marks the running flow step as one that read a key.
   */
  #[\Override]
  public function recordAsked(): void {
    $this->stepBack()->markAsked();
  }

  /**
   * Records the input an asked flow step was accepted with.
   *
   * @param mixed $input
   *   The input before the widget's transform.
   */
  #[\Override]
  public function recordInput(mixed $input): void {
    if ($this->pending !== NULL) {
      $this->stepBack()->keepInput($this->pending['key'], $input);
    }
  }

  /**
   * Returns the input a reopened step was accepted with, when it suits.
   *
   * @param array<string, mixed> $ctx
   *   The flow context, carrying 'previous' when the step was answered
   *   before the user stepped back.
   * @param mixed $default
   *   The widget's declared default.
   * @param \Closure $accepts
   *   Receives the previous input and returns whether the widget can start
   *   from it.
   *
   * @return mixed
   *   The previous input, or $default when there is none or it does not
   *   suit the widget.
   */
  #[\Override]
  public function previousAnswer(array $ctx, mixed $default, \Closure $accepts): mixed {
    if (!array_key_exists('previous', $ctx) || !$accepts($ctx['previous'])) {
      return $default;
    }

    return $ctx['previous'];
  }

}
