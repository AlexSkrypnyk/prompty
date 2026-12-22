<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Adds the task step to a flow builder.
 *
 * @prompty-module tasks
 */
trait PromptyTasksStepTrait {

  /**
   * Adds a step that runs an action under a spinner, or with its output drawn.
   *
   * The flow stores TRUE when the action succeeded and FALSE when it failed.
   *
   * @param string $key
   *   The step key the outcome is stored under.
   * @param string|\Closure $label
   *   The task label.
   * @param callable $action
   *   The work to run. Receives the answers collected so far, with NULL for a
   *   skipped step, and returns FALSE on failure.
   * @param string|callable $hint
   *   Optional dim line under the label, or a callable that receives the
   *   action's return value.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the action's
   *   return value.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the action's
   *   return value, or the exception it threw.
   * @param bool|\Closure $stream
   *   Draw what the action writes instead of a spinner.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::task()
   */
  public function task(
    string $key,
    string|\Closure $label,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
    bool|\Closure $stream = FALSE,
  ): static {
    // Prompty::task() calls the action with no arguments, so the action is
    // resolved to a closure bound to the answers.
    $bind = static fn(array $results): \Closure => static fn(): mixed => $action($results);
    $resolved = ['label' => $label, 'action' => $bind, 'stream' => $stream];
    $fixed = ['hint' => $hint, 'success' => $success, 'failure' => $failure];

    // A flow stores the outcome rather than the return value, which can be
    // NULL, the value a cancelled step answers with.
    return $this->addWidget($key, Prompty::task(...), $resolved, $fixed, static fn(mixed $value): bool => $value !== FALSE);
  }

}
