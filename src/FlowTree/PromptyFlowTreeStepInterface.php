<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares the methods that shape the tree of a flow.
 *
 * @prompty-module flow-tree
 */
interface PromptyFlowTreeStepInterface {

  /**
   * Adds a heading over the top-level steps that follow it.
   *
   * The heading is drawn only when a step before the next section renders.
   *
   * @param string $title
   *   The heading text, drawn bold. A newline starts another heading line.
   * @param string $description
   *   Optional description drawn dim below the title.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When a child scope is open.
   * @throws \InvalidArgumentException
   *   When the title is blank.
   */
  public function section(string $title, string $description = ''): static;

  /**
   * Adds a note drawn in the tree where it sits.
   *
   * A closure given for the message or the type receives the answers so far
   * and runs when the note is reached.
   *
   * @param string|\Closure $message
   *   The message. A newline starts another line, and SGR styling is kept.
   * @param string|\Closure $type
   *   One of 'info', 'success', 'warning' or 'error'. run() rejects any other
   *   string, and a closure's return value is checked when the note is drawn.
   *
   * @return static
   *   The flow.
   */
  public function note(string|\Closure $message, string|\Closure $type = 'info'): static;

  /**
   * Adds a step an application describes as an object.
   *
   * @param \AlexSkrypnyk\Prompty\PromptyStepInterface $step
   *   The step. A when() after it replaces its condition().
   *
   * @return static
   *   The flow.
   */
  public function add(PromptyStepInterface $step): static;

  /**
   * Leaves the step added last out of the step numbering.
   *
   * The step draws no number and is not counted in the 'total' numbering.
   * Its children draw no numbers either.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the entry added last is not a step.
   */
  public function unnumbered(): static;

  /**
   * Opens a scope for the children of the step added last.
   *
   * Steps added until the matching end() run after the step, nested under it.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the entry added last is not a step.
   */
  public function children(): static;

  /**
   * Closes the scope the last children() opened.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When no scope is open.
   */
  public function end(): static;

}
