<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares the task widget the tasks module adds to Prompty.
 *
 * @prompty-module tasks
 */
interface PromptyTasksInterface {

  /**
   * Runs an action and reports how it went.
   *
   * While the action runs, the label is drawn with a spinner. Once it returns,
   * the label, the hint, any detail lines and a result line replace the
   * spinner. The spinner animates when a child process can be forked to draw
   * it, and shows 1 static frame otherwise.
   *
   * Without a live terminal - non-interactive, ANSI off, or output that is not
   * a terminal - nothing is printed while the action runs. The label, with
   * its final symbol, and the rest are printed after it. A streamed task, and
   * a task inside a streamed task's action, print the label before the
   * action, since a stream prints each line as it arrives.
   *
   * An exception from the action draws the failure line, then is rethrown.
   *
   * @param string $label
   *   The task label shown to the user.
   * @param callable $action
   *   The work to run. It returns FALSE on failure, and any other value on
   *   success. A list of strings is drawn as detail lines under the label.
   * @param string|callable $hint
   *   Optional dim line under the label, or a callable that receives the
   *   action's return value and returns the line. A callable is not called
   *   when the action throws.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the action's
   *   return value and returns the line. '' draws the 'done' label.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the action's
   *   return value, or the exception it threw, and returns the line. '' draws
   *   the exception message, or the 'failed' label when there is none.
   * @param bool $stream
   *   Draw what the action writes instead of a spinner: 'echo' and 'print'
   *   output, child process output passed through PHP's output layer, such as
   *   from passthru(), and Prompty output while a stream or callable target
   *   is configured. Each line is drawn dim and indented under the label. A
   *   live terminal shows the last lines in a window that collapses into the
   *   result on success and expands into the full output on failure.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return mixed
   *   The action's return value.
   *
   * @throws \UnexpectedValueException
   *   When a $hint, $success or $failure callable returns anything other than
   *   a string.
   */
  public static function task(
    string $label,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
    bool $stream = FALSE,
    ?array $ctx = NULL,
  ): mixed;

}
