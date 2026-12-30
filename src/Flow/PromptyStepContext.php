<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Tells a control or a task about the flow step it runs in.
 *
 * This class is the context of a call outside a flow, and answers every
 * question neutrally. A flow passes a subclass that knows the step, and
 * overrides each method that depends on it. The docblocks describe both.
 *
 * A context belongs to 1 run of 1 step. A control or a task that a callback of
 * the step calls gets a neutral context of its own, so it draws at the top
 * level and leaves the state of the step alone.
 *
 * It says nothing about the terminal: a call outside a flow can still run
 * while PromptyTerminal has a session open.
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 *
 * @prompty-internal
 */
class PromptyStepContext {

  /**
   * Makes labels printable.
   */
  protected PromptyText $text;

  /**
   * Constructs a context.
   *
   * @param PromptyText $text
   *   Makes labels printable.
   */
  public function __construct(PromptyText $text) {
    $this->text = $text;
  }

  /**
   * Checks whether the call is outside a flow.
   *
   * @return bool
   *   TRUE here, and FALSE for a step of a flow.
   */
  public function isStandalone(): bool {
    return TRUE;
  }

  /**
   * Returns the nesting depth to draw at.
   *
   * @return int
   *   The depth of the step, or 0 at the top level and outside a flow.
   */
  public function depth(): int {
    return 0;
  }

  /**
   * Returns which depth levels have siblings to come.
   *
   * It is the $open argument of PromptyLayout. Before settle(), every later
   * step at the same depth counts as one to come, whatever its condition.
   * After settle(), only those whose condition passes count.
   *
   * @return array<int, bool>
   *   TRUE for each such level, keyed by the depth from 1. A level with none
   *   to come is missing. Outside a flow the array is empty.
   */
  public function open(): array {
    return [];
  }

  /**
   * Returns the answers given before the step was reached.
   *
   * It is the second argument of a validator.
   *
   * @return PromptyAnswers
   *   The answers keyed by step key, with NULL for a skipped step. Outside a
   *   flow the array is empty.
   */
  public function results(): array {
    return [];
  }

  /**
   * Returns the answer the environment holds for the step.
   *
   * A value the caller passed as 'discovered' takes precedence over it. The
   * value is not checked, trimmed or made printable.
   *
   * @return mixed
   *   The string in the variable, which can be empty, or NULL when the
   *   variable is not set and outside a flow.
   */
  public function discovered(): mixed {
    return NULL;
  }

  /**
   * Returns the label to draw.
   *
   * An override has to call this one, which is what keeps the escape sequences
   * of the caller out of the label. It adds the number of the step after it.
   *
   * @param string $label
   *   The label as the caller gave it.
   *
   * @return string
   *   The label as printable text. The number of a numbered step follows it,
   *   after a space and dim.
   */
  public function label(string $label): string {
    return $this->text->printable($label);
  }

  /**
   * Decides from the answer whether the step has siblings to come.
   *
   * Call it once the answer is final and before the answered state is drawn,
   * and draw that state with the result. Don't call it when the answer cancels
   * the flow or the action of a task threw, because it runs the conditions of
   * the later steps at the same depth. Each condition receives results() with
   * the answer added.
   *
   * @param mixed $answer
   *   The answer after the transform. For a task it is whether the action
   *   succeeded.
   *
   * @return array<int, bool>
   *   What open() returns from now on.
   */
  public function settle(mixed $answer): array {
    return $this->open();
  }

  /**
   * Returns the input to start from.
   *
   * A step that is reached again after the user stepped back starts from the
   * input it was accepted with.
   *
   * @param mixed $default
   *   The default the caller gave.
   * @param \Closure $accepts
   *   Receives the previous input and returns whether the control can start
   *   from it. It is not called when there is none.
   *
   * @return mixed
   *   The input recordInput() was given last for the step when $accepts
   *   returns TRUE for it. Otherwise $default, unchanged.
   */
  public function previous(mixed $default, \Closure $accepts): mixed {
    return $default;
  }

  /**
   * Checks whether previous() returns the previous input.
   *
   * A text field uses it to edit that input, where the first key typed
   * replaces a default.
   *
   * @param \Closure $accepts
   *   The closure given to previous().
   *
   * @return bool
   *   TRUE when there is a previous input and $accepts returns TRUE for it. It
   *   does not depend on whether previous() was called.
   */
  public function hasPrevious(\Closure $accepts): bool {
    return FALSE;
  }

  /**
   * Notes that the step reads a key as part of its question.
   *
   * Stepping back reopens only a step that did. Call it before each such key
   * is read. A pause asks nothing and does not call it, and neither does a
   * task. Calling it again changes nothing.
   */
  public function recordAsked(): void {
  }

  /**
   * Notes the input the step was accepted with, for previous().
   *
   * Call it once a submitted answer has passed its checks. An answer given
   * without reading a key is not recorded.
   *
   * @param mixed $input
   *   The input before the transform: the typed text, the key of the focused
   *   option, the keys of the checked options or the focused boolean.
   */
  public function recordInput(mixed $input): void {
  }

  /**
   * Checks whether the back key would step back from here.
   *
   * @return bool
   *   TRUE when a back key is configured and an earlier step can be reopened.
   */
  public function canStepBack(): bool {
    return FALSE;
  }

  /**
   * Checks whether a key steps back, and asks the flow to do so when it does.
   *
   * Call it for each key before the key is handled in any other way.
   *
   * @param string $key
   *   A key name, such as 'enter' or 'ctrl-u'.
   *
   * @return bool
   *   TRUE when $key is the back key and canStepBack() is TRUE. The control
   *   then returns NULL at once and draws nothing, and the flow erases its
   *   rows. FALSE when the key means nothing to the flow.
   */
  public function requestBack(string $key): bool {
    return FALSE;
  }

}
