<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * A flow step an application describes as an object.
 *
 * PromptyFlow::add() asks widget() with arguments() when the flow reaches the
 * step, and skips the step when condition() returns FALSE.
 *
 * @prompty-module flow
 */
interface PromptyStepInterface {

  /**
   * Returns the step key the answer is stored under.
   *
   * @return string
   *   The step key.
   */
  public function key(): string;

  /**
   * Returns the widget that asks the step.
   *
   * @return string
   *   'text', 'textarea', 'password', 'number', 'select', 'multiselect',
   *   'suggest', 'path' or 'confirm'.
   */
  public function widget(): string;

  /**
   * Returns the widget's named arguments for the answers collected so far.
   *
   * @param array<string, mixed> $results
   *   The answers collected so far, with NULL for a skipped step.
   *
   * @return array<string, mixed>
   *   The arguments keyed by parameter name, including 'label'.
   */
  public function arguments(array $results): array;

  /**
   * Returns whether the step is asked, for the answers collected so far.
   *
   * @param array<string, mixed> $results
   *   The answers collected so far, with NULL for a skipped step.
   *
   * @return bool
   *   TRUE to ask the step, FALSE to skip it and its children.
   */
  public function condition(array $results): bool;

}
