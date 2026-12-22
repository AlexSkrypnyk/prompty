<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares the task step the tasks module adds to a flow builder.
 *
 * @prompty-module tasks
 */
interface PromptyTasksStepInterface {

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
  ): static;

}
