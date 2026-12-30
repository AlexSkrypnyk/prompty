<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Nests the steps of a flow, numbers them and draws its sections and notes.
 *
 * @prompty-module flow
 */
trait PromptyFlowTreeTrait {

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
    $label = parent::numberLabel($label, $ctx);

    if (!isset($ctx['number'])) {
      return $label;
    }

    /** @var string $number */
    $number = $ctx['number'];
    $suffix = is_int($ctx['total'] ?? NULL) ? sprintf($this->style->label('step_total'), (int) $number, $ctx['total']) : '(' . $number . ')';

    return $label . ' ' . $this->style->color($suffix, 'dim');
  }

  /**
   * Renders the heading lines of a flow section.
   *
   * @param string $title
   *   The section title. A newline starts another title line.
   * @param string $description
   *   The section description, or '' for none. A newline starts another
   *   description line.
   * @param bool $is_first
   *   Whether nothing has been drawn above the heading in the flow. The
   *   heading then opens the tree as an intro does.
   *
   * @return array<int, string>
   *   The rendered heading lines.
   */
  protected function renderSection(string $title, string $description, bool $is_first): array {
    $lines = $is_first ? [''] : [];
    $symbol = $this->style->mark($is_first ? 'intro' : 'section', 'gray');

    $indent = $this->settings->current()->spacing['indent'];
    $gutter = $this->runtime->layout->gutter(0, []);

    foreach (explode("\n", $title) as $index => $text_line) {
      $lines = array_merge($lines, $this->text->wrap(($index === 0 ? $symbol : $this->runtime->layout->bar()) . $indent, $this->style->color($this->text->printable($text_line), 'bold'), $gutter));
    }

    if ($description !== '') {
      foreach (explode("\n", $description) as $text_line) {
        $lines = array_merge($lines, $this->text->wrapIndented($gutter, $this->style->color($this->text->printable($text_line), 'dim'), $gutter));
      }
    }

    $lines[] = $this->runtime->layout->bar();

    return $lines;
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
    $type = $entry['__type'] ?? NULL;

    // A closure type is checked when the note is drawn.
    if (is_string($type)) {
      PromptyNote::assertType($type);
    }
  }

  /**
   * Checks whether a flow step is a section heading.
   *
   * @param array<string, mixed> $step
   *   A flow step array.
   *
   * @return bool
   *   TRUE when the step was declared with PromptyFlow::section().
   */
  protected function isSection(array $step): bool {
    return array_key_exists('__section', $step);
  }

  /**
   * Checks whether a flow step is a note.
   *
   * @param array<string, mixed> $step
   *   A flow step array.
   *
   * @return bool
   *   TRUE when the step was declared with PromptyFlow::note().
   */
  protected function isNote(array $step): bool {
    return array_key_exists('__note', $step);
  }

  /**
   * Checks whether a flow step takes a number when numbering is on.
   *
   * @param array<string, mixed> $step
   *   A flow step array.
   *
   * @return bool
   *   FALSE when the step was declared with PromptyFlow::unnumbered().
   */
  protected function isNumbered(array $step): bool {
    return ($step['__numbered'] ?? TRUE) !== FALSE;
  }

  /**
   * Checks whether any of the given steps would render against the results.
   *
   * A step whose condition fails answers NULL for the conditions after it, as
   * it does when the walk skips it.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps to test.
   * @param array<string, mixed> $results
   *   The answers each condition is tested against.
   *
   * @return bool
   *   TRUE when at least 1 step is unconditional or its condition passes.
   */
  protected function isAnyStepVisible(array $steps, array $results): bool {
    foreach ($steps as $step) {
      $condition = $this->stepCondition($step);

      if ($condition === NULL || $condition($results)) {
        return TRUE;
      }

      $results = $this->withSkipped($results, [$step]);
    }

    return FALSE;
  }

  /**
   * Counts the steps that are due against the current results.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps still to come at 1 depth.
   *
   * @return int
   *   The number of numbered steps whose condition is absent or passes.
   */
  protected function dueStepCount(array $steps): int {
    $count = 0;

    foreach ($steps as $step) {
      if ($this->isSection($step) || $this->isNote($step) || !$this->isNumbered($step)) {
        continue;
      }

      $condition = $this->stepCondition($step);

      if ($condition === NULL || $this->predictCondition($condition)) {
        $count++;
      }
    }

    return $count;
  }

  /**
   * Tests a condition ahead of its step against the current results.
   *
   * The condition may read an answer that has not been collected yet, so a
   * warning or an exception counts as a failed condition. The step's own
   * evaluation in walkFlow() runs unguarded.
   *
   * @param callable $condition
   *   The step condition.
   *
   * @return bool
   *   TRUE when the condition returns a truthy value without an error.
   */
  protected function predictCondition(callable $condition): bool {
    set_error_handler(static function (int $severity, string $message): never {
      throw new \ErrorException($message, 0, $severity);
    });

    try {
      return (bool) $condition($this->results);
    }
    catch (\Throwable) {
      return FALSE;
    }
    finally {
      restore_error_handler();
    }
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
   *   The step's number, or NULL when it takes none, and the number of steps
   *   due at the top level, or NULL when it is not drawn.
   */
  #[\Override]
  protected function placeStep(array $step, array $rest, int $depth, array $options, string $number_prefix, int $numbered): array {
    // A later sibling's condition cannot be decided until this step is
    // answered, so every remaining step counts as one that may render. The
    // widget settles the connector from its answer before it draws.
    $this->markOpen($depth, $rest === []);

    $numbering = $options['numbering'] ?? FALSE;

    if (!$numbering || !$this->isNumbered($step)) {
      return ['number' => NULL, 'total' => NULL];
    }

    $number = $numbered + 1;

    return [
      'number' => $number_prefix !== '' ? $number_prefix . '.' . $number : (string) $number,
      'total' => $depth === 0 && $numbering === 'total' ? $number + $this->dueStepCount($rest) : NULL,
    ];
  }

  /**
   * Marks whether a depth level still has siblings to come.
   *
   * @param int $depth
   *   The nesting depth to mark. Depth 0 has no connector.
   * @param bool $is_last
   *   Whether the step being rendered is the last visible one at that depth.
   */
  protected function markOpen(int $depth, bool $is_last): void {
    if ($depth < 1) {
      return;
    }

    if ($is_last) {
      unset($this->open[$depth]);

      return;
    }

    $this->open[$depth] = TRUE;
  }

  /**
   * Settles the tree connector once the step's answer is known.
   *
   * Later siblings' conditions run against the results each will see when
   * reached, except that the step's children are not answered yet. Each child
   * counts as skipped, so its key exists.
   *
   * walkFlow() settles again from the stored value, so the next render gets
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

    if ($pending === NULL) {
      return $open;
    }

    $results = $this->results;
    $results[$pending['key']] = $value;
    $results = $this->withSkipped($results, $pending['children']);

    $this->markOpen($pending['depth'], !$this->isAnyStepVisible($pending['rest'], $results));

    return $this->open;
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
    if ($this->isSection($entry)) {
      $this->drawSection($entry, $rest);

      return;
    }

    $this->drawNote($entry, $rest, $depth);
  }

  /**
   * Draws a section heading when its group has a step that will render.
   *
   * A group step's condition can only read an answer from the group once an
   * earlier group step renders, and that step already makes the group
   * visible. Testing the group against the current results is therefore
   * exact.
   *
   * @param array<string, mixed> $section
   *   The section step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after the section.
   */
  protected function drawSection(array $section, array $rest): void {
    $condition = $this->stepCondition($section);

    if ($condition !== NULL && !$condition($this->results)) {
      return;
    }

    $group = [];

    foreach ($rest as $step) {
      if ($this->isSection($step)) {
        break;
      }

      $group[] = $step;
    }

    if (!$this->isAnyStepVisible($group, $this->results)) {
      return;
    }

    /** @var string $title */
    $title = $section['__section'];
    /** @var string $description */
    $description = $section['__description'] ?? '';
    $this->output->printLines($this->renderSection($title, $description, !$this->hasDrawn));
    $this->hasDrawn = TRUE;
  }

  /**
   * Draws a flow note at its depth in the tree, unless its condition fails.
   *
   * @param array<string, mixed> $note
   *   The note step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after the note at the same depth.
   * @param int $depth
   *   The nesting depth of the note.
   *
   * @throws \UnexpectedValueException
   *   When a closure message or type returns anything other than a string.
   * @throws \InvalidArgumentException
   *   When a closure type returns a type that is not one of PromptyNote::TYPES.
   */
  protected function drawNote(array $note, array $rest, int $depth): void {
    $condition = $this->stepCondition($note);

    if ($condition !== NULL && !$condition($this->results)) {
      return;
    }

    // The answers so far are known, so the connector settles before drawing.
    $this->markOpen($depth, !$this->isAnyStepVisible($rest, $this->results));

    // A replayed note is already on screen, so its closures don't run again.
    if ($this->isReplaying()) {
      $this->hasDrawn = TRUE;

      return;
    }

    $message = $this->noteText('message', $note['__note'], 'the text to draw');
    $type = $this->noteText('type', $note['__type'], sprintf('1 of: %s', implode(', ', PromptyNote::TYPES)));
    PromptyNote::assertType($type);

    $this->output->printLines($this->runtime->note->lines($message, $type, $depth, $this->open));
    $this->hasDrawn = TRUE;
  }

  /**
   * Resolves a flow note's message or type against the answers so far.
   *
   * @param string $parameter
   *   The note() parameter the value came from.
   * @param mixed $value
   *   A string, or a closure that receives the answers so far.
   * @param string $expected
   *   What the closure must return, for the error message.
   *
   * @return string
   *   The resolved string.
   *
   * @throws \UnexpectedValueException
   *   When the closure returns anything other than a string.
   */
  protected function noteText(string $parameter, mixed $value, string $expected): string {
    if (!$value instanceof \Closure) {
      /** @var string $value */
      return $value;
    }

    $resolved = $value($this->results);

    if (!is_string($resolved)) {
      throw new \UnexpectedValueException(sprintf('The %s closure of a note returned %s. It must return %s.', $parameter, get_debug_type($resolved), $expected));
    }

    return $resolved;
  }

  /**
   * Answers NULL for skipped steps and for every step under them.
   *
   * @param list<array<string, mixed>> $steps
   *   The skipped steps. Sections and notes among them store nothing.
   */
  #[\Override]
  protected function skipSteps(array $steps): void {
    $this->results = $this->withSkipped($this->results, $steps);
  }

  /**
   * Adds NULL to answers for skipped steps and for every step under them.
   *
   * @param array<string, T> $results
   *   The answers.
   * @param list<array<string, mixed>> $steps
   *   The skipped steps. Sections and notes among them add nothing.
   *
   * @return array<string, T|null>
   *   The answers with those of the skipped steps.
   *
   * @template T
   */
  protected function withSkipped(array $results, array $steps): array {
    foreach ($steps as $step) {
      if ($this->isSection($step) || $this->isNote($step)) {
        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      $results[$key] = NULL;

      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];
      $results = $this->withSkipped($results, $children);
    }

    return $results;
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
    if (!$this->isAnyStepVisible($children, $this->results)) {
      $this->skipSteps($children);

      return 'done';
    }

    /** @var int $depth */
    $depth = $ctx['depth'];
    /** @var string|null $number */
    $number = $ctx['number'];
    $child_depth = $depth + 1;

    $this->output->printLines([$this->runtime->layout->gutter($depth, $this->open) . $this->runtime->layout->bar()]);

    return $this->walkFlow($children, $child_depth, $number === NULL ? [...$options, 'numbering' => FALSE] : $options, (string) $number);
  }

}
