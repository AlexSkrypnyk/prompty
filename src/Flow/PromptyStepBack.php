<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Finds the step to go back to, and replays the steps before it.
 *
 * Every step of the running flow is started here. After the user steps back,
 * the flow starts its steps again from the first one.
 *
 * @prompty-module flow
 * @prompty-internal
 */
class PromptyStepBack {

  /**
   * The configuration in force, which has the back key.
   */
  protected PromptySettings $settings;

  /**
   * Erases the reopened steps, and is muted during a replay.
   */
  protected PromptyOutput $output;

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
   * @var array<string, string|int|bool|list<string>>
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
  protected ?int $requested = NULL;

  /**
   * Constructs the step back state of a flow with no step started.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param PromptyOutput $output
   *   The output the steps are drawn on.
   */
  public function __construct(PromptySettings $settings, PromptyOutput $output) {
    $this->settings = $settings;
    $this->output = $output;
  }

  /**
   * Starts a step, or returns the answer it is replayed with.
   *
   * @param string $key
   *   The step key.
   * @param int $depth
   *   The nesting depth of the step.
   *
   * @return string|int|bool|list<string>|null
   *   The answer of a step to replay, or NULL when the step runs.
   */
  public function startStep(string $key, int $depth): string|int|bool|array|null {
    // A step before the reopened one takes its previous answer without
    // being drawn or built again. A step with no previous answer, which a
    // condition that changes on its own can produce, ends the replay.
    if ($this->isReplaying() && $this->replay !== $key && array_key_exists($key, $this->previous)) {
      return $this->previous[$key];
    }

    $this->replayTo(NULL);
    $this->journal[] = ['key' => $key, 'depth' => $depth, 'rows' => $this->output->rows(), 'asked' => FALSE];

    return NULL;
  }

  /**
   * Marks the step started last as one that read a key.
   */
  public function markAsked(): void {
    $last = array_key_last($this->journal);

    if ($last !== NULL) {
      $this->journal[$last]['asked'] = TRUE;
    }
  }

  /**
   * Keeps the input a step was accepted with.
   *
   * @param string $key
   *   The step key.
   * @param mixed $input
   *   The input before the widget's transform: the typed text or number, the
   *   focused option key, the checked option keys or the focused answer.
   */
  public function keepInput(string $key, #[\SensitiveParameter] mixed $input): void {
    $this->inputs[$key] = $input;
  }

  /**
   * Returns the input a step was last accepted with.
   *
   * @param string $key
   *   The step key.
   *
   * @return mixed
   *   The input, or NULL when there is none.
   */
  public function keptInput(string $key): mixed {
    return $this->inputs[$key] ?? NULL;
  }

  /**
   * Checks whether a key steps back, and records the request when it does.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE when the key is the back key and there is a step to reopen.
   */
  public function request(string $key): bool {
    if ($key !== $this->settings->current()->backKey || !$this->canStepBack()) {
      return FALSE;
    }

    $this->requested = $this->target();

    return TRUE;
  }

  /**
   * Checks whether the back key reopens an earlier step.
   *
   * @return bool
   *   TRUE when a back key is configured and there is a step to reopen.
   */
  public function canStepBack(): bool {
    return $this->settings->current()->backKey !== '' && $this->target() !== NULL;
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
  protected function target(): ?int {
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
   * Erases the steps drawn since the step to reopen, and plans the replay.
   *
   * The answers so far are kept, and the walk that follows replays the steps
   * before the reopened one without drawing them.
   *
   * @param array<string, string|int|bool|list<string>|null> $results
   *   The answers so far, with NULL for a skipped step.
   *
   * @return bool
   *   TRUE when request() chose a step to reopen.
   */
  public function reopen(#[\SensitiveParameter] array $results): bool {
    if ($this->requested === NULL) {
      return FALSE;
    }

    $entry = $this->journal[$this->requested];

    // A skipped step's NULL would replay as a cancellation, and would hide the
    // answer the step had before it was skipped.
    $this->previous = array_replace($this->previous, array_filter($results, fn(mixed $value): bool => $value !== NULL));
    $this->output->clearRows($this->output->rows() - $entry['rows']);
    $this->journal = array_slice($this->journal, 0, $this->requested);
    $this->replayTo($entry['key']);
    $this->requested = NULL;

    return TRUE;
  }

  /**
   * Checks whether the walk replays steps before the reopened one.
   *
   * @return bool
   *   TRUE until the walk reaches the reopened step.
   */
  public function isReplaying(): bool {
    return $this->replay !== NULL;
  }

  /**
   * Ends a replay, so the output prints again.
   */
  public function endReplay(): void {
    $this->replayTo(NULL);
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

}
