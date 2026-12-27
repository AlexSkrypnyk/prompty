<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares every method of the base that a module can override.
 *
 * A seam is the only way the base reaches a module. Here it returns what a
 * build without that module needs, and exactly 1 module overrides it. A seam
 * whose result needs the state of the base is abstract, and PromptyBase
 * implements it.
 *
 * A seam that a control calls is public. The others are protected, so this is
 * a class and not an interface, which can declare only public methods.
 */
abstract class PromptySeams {

  /**
   * Seam: renders the keys a widget accepts. The legend module overrides it.
   *
   * @param string $widget
   *   The widget type.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   No lines.
   */
  public function renderLegend(string $widget, int $depth = 0, array $open = []): array {
    return [];
  }

  /**
   * Seam: returns where output is drawn now. The tasks module extends it.
   *
   * @return resource|\Closure|null
   *   The configured output target (NULL = echo).
   */
  abstract protected function outputTarget();

  /**
   * Seam: takes a chunk instead of its target. The tasks module overrides it.
   *
   * @param string $chunk
   *   The bytes to write, escape sequences included.
   * @param resource|\Closure|null $target
   *   The target the chunk is drawn on (NULL = echo).
   *
   * @return bool
   *   FALSE, since nothing takes the chunk.
   */
  protected function captureWrite(string $chunk, $target): bool {
    return FALSE;
  }

  /**
   * Seam: checks whether output is captured. The tasks module overrides it.
   *
   * @return bool
   *   FALSE, since nothing captures output.
   */
  protected function isCapturedByStream(): bool {
    return FALSE;
  }

  /**
   * Seam: returns a reopened step's input. The step-back module overrides it.
   *
   * @param array<string, mixed> $ctx
   *   The flow context.
   * @param mixed $default
   *   The widget's declared default.
   * @param \Closure $accepts
   *   Receives the previous input and returns whether the widget can start
   *   from it.
   *
   * @return mixed
   *   The default, since no step is reopened.
   */
  public function previousAnswer(array $ctx, mixed $default, \Closure $accepts): mixed {
    return $default;
  }

  /**
   * Seam: checks whether a key steps back. The step-back module overrides it.
   *
   * @param string $key
   *   The key name.
   *
   * @return bool
   *   FALSE, since no key steps back.
   */
  public function requestBack(string $key): bool {
    return FALSE;
  }

  /**
   * Seam: notes that the running step read a key.
   *
   * The step-back module overrides it.
   */
  protected function recordAsked(): void {
  }

  /**
   * Seam: notes the input a step was accepted with.
   *
   * The step-back module overrides it.
   *
   * @param mixed $input
   *   The input before the widget's transform.
   */
  public function recordInput(mixed $input): void {
  }

  /**
   * Seam: checks for a replay. The step-back module overrides it.
   *
   * @return bool
   *   FALSE, since no step is replayed.
   */
  protected function isReplaying(): bool {
    return FALSE;
  }

  /**
   * Seam: finds the step to reopen. The step-back module overrides it.
   *
   * @return int|null
   *   NULL, since no step can be reopened.
   */
  protected function backTarget(): ?int {
    return NULL;
  }

  /**
   * Seam: prepares the context of a step. The step-back module overrides it.
   *
   * @param string $key
   *   The step key.
   * @param array<string, mixed> $ctx
   *   The flow context.
   *
   * @return array<string, mixed>
   *   The context as given.
   */
  protected function openStep(string $key, array $ctx): array {
    return $ctx;
  }

  /**
   * Seam: reopens the requested step. The step-back module overrides it.
   *
   * @return bool
   *   FALSE, since nothing requested it.
   */
  protected function reopenStep(): bool {
    return FALSE;
  }

  /**
   * Seam: clears the state of stepping back. The step-back module overrides it.
   */
  protected function resetStepBack(): void {
  }

  /**
   * Seam: returns a widget's label.
   *
   * The flow-tree module extends it with the step number.
   *
   * @param string $label
   *   The original label text.
   * @param array<string, mixed> $ctx
   *   Flow context.
   *
   * @return string
   *   The label as printable text.
   */
  abstract public function numberLabel(string $label, array $ctx): string;

  /**
   * Seam: settles the tree connector. The flow-tree module overrides it.
   *
   * @param mixed $value
   *   The answer the step resolved to.
   * @param array<int, bool> $open
   *   The connector state the widget was given.
   *
   * @return array<int, bool>
   *   The state as given.
   */
  public function settleOpen(mixed $value, array $open): array {
    return $open;
  }

  /**
   * Seam: checks a flow entry that is not a step.
   *
   * The flow-tree module overrides it.
   *
   * @param array<string, mixed> $entry
   *   The entry.
   */
  protected function assertEntry(array $entry): void {
  }

  /**
   * Seam: draws a flow entry that is not a step.
   *
   * The flow-tree module overrides it.
   *
   * @param array<string, mixed> $entry
   *   The entry.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the entry.
   */
  protected function drawEntry(array $entry, array $rest, int $depth): void {
  }

  /**
   * Seam: places a step in the tree. The flow-tree module overrides it.
   *
   * @param array<string, mixed> $step
   *   The step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the step.
   * @param array<string, mixed> $options
   *   Flow options.
   * @param string $number_prefix
   *   The number of the step's parent.
   * @param int $numbered
   *   The numbered steps before it at the same depth.
   *
   * @return array{number: string|null, total: int|null}
   *   NULL for both, since no step is numbered.
   */
  protected function placeStep(array $step, array $rest, int $depth, array $options, string $number_prefix, int $numbered): array {
    return ['number' => NULL, 'total' => NULL];
  }

  /**
   * Seam: answers skipped children. The flow-tree module overrides it.
   *
   * @param list<array<string, mixed>> $steps
   *   The skipped steps.
   */
  protected function skipSteps(array $steps): void {
  }

  /**
   * Seam: walks the children of a step. The flow-tree module overrides it.
   *
   * @param list<array<string, mixed>> $children
   *   The step's children.
   * @param array<string, mixed> $ctx
   *   The flow context of the step.
   * @param array<string, mixed> $options
   *   Flow options.
   *
   * @return string
   *   'done', since no step has children.
   */
  protected function walkChildren(array $children, array $ctx, array $options): string {
    return 'done';
  }

}
