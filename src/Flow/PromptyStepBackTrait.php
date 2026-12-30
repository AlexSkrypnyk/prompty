<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Reopens an earlier step of a flow, and replays the steps before it.
 *
 * @prompty-module flow
 */
trait PromptyStepBackTrait {

  /**
   * The steps the running flow has started, in order.
   *
   * Each entry holds the step key, its depth, the rows printed before it and
   * whether its widget read a key.
   *
   * @var list<array{key: string, depth: int, rows: int, asked: bool}>
   */
  protected array $journal = [];

  /**
   * Answers from before the user stepped back, which replayed steps take.
   *
   * @var array<string, string|bool|list<string>>
   */
  protected array $previous = [];

  /**
   * The input each asked step was accepted with, before its transform.
   *
   * A reopened step and the steps after it start from these.
   *
   * @var array<string, mixed>
   */
  protected array $inputs = [];

  /**
   * The step key the flow replays up to after stepping back, or NULL.
   *
   * Steps before it take their previous answers without being drawn.
   */
  protected ?string $replay = NULL;

  /**
   * The journal index of the step to reopen, set when the user steps back.
   */
  protected ?int $stepBack = NULL;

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
    $back_key = $this->settings->current()->backKey;

    if ($back_key === '' || $key !== $back_key || $this->pending === NULL) {
      return FALSE;
    }

    $this->stepBack = $this->backTarget();

    return $this->stepBack !== NULL;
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
   * The step to reopen is the latest earlier step that read a key, at the
   * running step's depth or shallower: a previous sibling, else the parent.
   * When there is none, it is the latest earlier step that read a key.
   *
   * @return int|null
   *   The index of the entry in the journal, or NULL when there is none.
   */
  #[\Override]
  protected function backTarget(): ?int {
    $earlier = $this->journal;
    $current = array_pop($earlier);
    $depth = $current['depth'] ?? 0;
    $deeper = NULL;

    for ($index = count($earlier) - 1; $index >= 0; $index--) {
      if (!$earlier[$index]['asked']) {
        continue;
      }

      if ($earlier[$index]['depth'] <= $depth) {
        return $index;
      }

      $deeper ??= $index;
    }

    // A parent that asked nothing, such as one answered from the environment,
    // leaves only its children to go back to.
    return $deeper;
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
    if (array_key_exists($key, $this->inputs)) {
      $ctx['previous'] = $this->inputs[$key];
    }

    // A step before the reopened one takes its previous answer without
    // being drawn or built again. A step with no previous answer, which a
    // condition that changes on its own can produce, ends the replay.
    if ($this->replay !== NULL && $this->replay !== $key && array_key_exists($key, $this->previous)) {
      $ctx['replayed'] = $this->previous[$key];

      return $ctx;
    }

    /** @var int $depth */
    $depth = $ctx['depth'];
    $this->replayTo(NULL);
    $this->journal[] = ['key' => $key, 'depth' => $depth, 'rows' => $this->output->rows(), 'asked' => FALSE];

    return $ctx;
  }

  /**
   * Checks whether the walk replays steps before the reopened one.
   *
   * @return bool
   *   TRUE until the walk reaches the reopened step.
   */
  protected function isReplaying(): bool {
    return $this->replay !== NULL;
  }

  /**
   * Starts or ends the replay, and mutes the output while it runs.
   *
   * @param string|null $key
   *   The step key to replay up to, or NULL to end the replay.
   */
  protected function replayTo(?string $key): void {
    $this->replay = $key;
    // A replayed step is already on screen.
    $this->output->mute($key !== NULL);
  }

  /**
   * Erases the steps drawn since the step to reopen, and plans the replay.
   *
   * The answers so far are kept as defaults, and the walk that follows
   * replays the steps before the reopened one without drawing them.
   *
   * @return bool
   *   TRUE when requestBack() chose a step to reopen.
   */
  #[\Override]
  protected function reopenStep(): bool {
    if ($this->stepBack === NULL) {
      return FALSE;
    }

    $entry = $this->journal[$this->stepBack];

    // A skipped step's NULL would replay as a cancellation, and would hide the
    // answer the step had before it was skipped.
    $this->previous = array_replace($this->previous, array_filter($this->results, fn(mixed $value): bool => $value !== NULL));
    $this->output->clearRows($this->output->rows() - $entry['rows']);
    $this->journal = array_slice($this->journal, 0, $this->stepBack);
    $this->replayTo($entry['key']);
    $this->stepBack = NULL;

    return TRUE;
  }

  /**
   * Clears the state stepping back keeps for the running flow.
   */
  #[\Override]
  protected function resetStepBack(): void {
    $this->journal = [];
    $this->previous = [];
    $this->inputs = [];
    $this->replayTo(NULL);
    $this->stepBack = NULL;
  }

  /**
   * Marks the running flow step as one that read a key.
   */
  #[\Override]
  public function recordAsked(): void {
    $last = array_key_last($this->journal);

    if ($last !== NULL) {
      $this->journal[$last]['asked'] = TRUE;
    }
  }

  /**
   * Records the input an asked flow step was accepted with.
   *
   * @param mixed $input
   *   The input before the widget's transform: the typed text, the focused
   *   option key, the checked option keys or the focused answer.
   */
  #[\Override]
  public function recordInput(mixed $input): void {
    if ($this->pending !== NULL) {
      $this->inputs[(string) $this->pending['key']] = $input;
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
