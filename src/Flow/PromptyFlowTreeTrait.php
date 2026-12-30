<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Connects the seams of the flow tree to the tree of the running flow.
 *
 * @prompty-module flow
 */
trait PromptyFlowTreeTrait {

  /**
   * The tree of the running flow, created on first use.
   */
  protected ?PromptyFlowTree $flowTree = NULL;

  /**
   * Returns the tree of the running flow.
   */
  protected function flowTree(): PromptyFlowTree {
    return $this->flowTree ??= new PromptyFlowTree($this->settings, $this->text, $this->style, $this->runtime->layout, $this->runtime->note);
  }

  /**
   * Appends a step number suffix to a label when numbering is enabled.
   *
   * @param string $label
   *   The original label text.
   * @param array<string, mixed> $ctx
   *   Flow context.
   *
   * @return string
   *   The label with an optional step number suffix.
   */
  #[\Override]
  public function numberLabel(string $label, array $ctx): string {
    /** @var string|null $number */
    $number = $ctx['number'] ?? NULL;
    /** @var int|null $total */
    $total = $ctx['total'] ?? NULL;

    return $this->flowTree()->numbered(parent::numberLabel($label, $ctx), $number, $total);
  }

  /**
   * Rejects a note whose type is not one of PromptyNote::TYPES.
   *
   * @param array<string, mixed> $entry
   *   A section or note step array.
   *
   * @throws \InvalidArgumentException
   *   When the entry is a note with an unknown type.
   */
  #[\Override]
  protected function assertEntry(array $entry): void {
    $this->flowTree()->assertNote($entry);
  }

  /**
   * Opens a step's tree connector and numbers the step.
   *
   * @param array<string, mixed> $step
   *   The step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the step.
   * @param array<string, mixed> $options
   *   Flow options; only the 'numbering' key is read.
   * @param string $number_prefix
   *   Dot-separated prefix for hierarchical step numbering.
   * @param int $numbered
   *   The numbered steps before it at the same depth.
   *
   * @return array{number: string|null, total: int|null}
   *   The step's number and the total to draw with it, or NULL for none.
   */
  #[\Override]
  protected function placeStep(array $step, array $rest, int $depth, array $options, string $number_prefix, int $numbered): array {
    /** @var bool|string $numbering */
    $numbering = $options['numbering'] ?? FALSE;

    return $this->flowTree()->place($step, $rest, $depth, $numbering, $number_prefix, $numbered, $this->runtime->results);
  }

  /**
   * Settles the tree connector once the step's answer is known.
   *
   * The walk settles again from the stored value, so the next render gets
   * the exact state when that value differs from the drawn one. The widget's
   * own lines keep the state it settled, because they were drawn first.
   *
   * @param mixed $value
   *   The answer the step resolved to.
   * @param array<int, bool> $open
   *   The state to return when no flow step is being rendered.
   *
   * @return array<int, bool>
   *   The connector state for the step's own lines.
   */
  #[\Override]
  public function settleOpen(mixed $value, array $open): array {
    $pending = $this->pending;

    return $pending === NULL ? $open : $this->flowTree()->settle($pending['step'], $pending['rest'], $pending['depth'], $value, $this->runtime->results);
  }

  /**
   * Draws a section or a note.
   *
   * @param array<string, mixed> $entry
   *   A section or note step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the entry.
   */
  #[\Override]
  protected function drawEntry(array $entry, array $rest, int $depth): void {
    $lines = $this->flowTree()->entryLines($entry, $rest, $depth, $this->runtime->results, !$this->runtime->hasDrawn, $this->isReplaying());

    if ($lines === NULL) {
      return;
    }

    if ($lines !== []) {
      $this->output->printLines($lines);
    }

    $this->runtime->hasDrawn = TRUE;
  }

  /**
   * Answers NULL for skipped steps and for every step under them.
   *
   * @param list<array<string, mixed>> $steps
   *   The skipped steps. Sections and notes among them store nothing.
   */
  #[\Override]
  protected function skipSteps(array $steps): void {
    $this->runtime->results = $this->flowTree()->withSkipped($this->runtime->results, $steps);
  }

  /**
   * Walks the children of an answered step, 1 level deeper.
   *
   * @param list<array<string, mixed>> $children
   *   The step's children.
   * @param array<string, mixed> $ctx
   *   The flow context of the step.
   * @param array<string, mixed> $options
   *   Flow options; only the 'numbering' key is read.
   *
   * @return string
   *   What walkFlow() returns for the children, or 'done' when none renders.
   */
  #[\Override]
  protected function walkChildren(array $children, array $ctx, array $options): string {
    if (!$this->flowTree()->isAnyDue($children, $this->runtime->results)) {
      $this->skipSteps($children);

      return 'done';
    }

    /** @var int $depth */
    $depth = $ctx['depth'];
    /** @var string|null $number */
    $number = $ctx['number'];

    $this->output->printLines([$this->flowTree()->branch($depth)]);

    return $this->walkFlow($children, $depth + 1, $number === NULL ? [...$options, 'numbering' => FALSE] : $options, (string) $number);
  }

}
