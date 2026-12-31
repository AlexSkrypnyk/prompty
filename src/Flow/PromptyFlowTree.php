<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Places the steps of a flow in a tree, and renders its sections and notes.
 *
 * It decides which steps are due, numbers them and tracks which connectors
 * stay open. The answers are handed in, and nothing is printed here.
 *
 * @prompty-module flow
 * @prompty-internal
 */
class PromptyFlowTree {

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Makes section text printable and wraps it.
   */
  protected PromptyText $text;

  /**
   * Applies the configured colors, symbols and labels.
   */
  protected PromptyStyle $style;

  /**
   * Draws the gutter.
   */
  protected PromptyLayout $layout;

  /**
   * Renders notes.
   */
  protected PromptyNote $note;

  /**
   * Whether each depth level of the tree has siblings to come.
   *
   * @var array<int, bool>
   */
  protected array $open = [];

  /**
   * Constructs a tree with no open connector.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param PromptyText $text
   *   Makes section text printable and wraps it.
   * @param PromptyStyle $style
   *   Applies the configured colors, symbols and labels.
   * @param PromptyLayout $layout
   *   Draws the gutter.
   * @param PromptyNote $note
   *   Renders notes.
   */
  public function __construct(PromptySettings $settings, PromptyText $text, PromptyStyle $style, PromptyLayout $layout, PromptyNote $note) {
    $this->settings = $settings;
    $this->text = $text;
    $this->style = $style;
    $this->layout = $layout;
    $this->note = $note;
  }

  /**
   * Closes every connector.
   */
  public function reset(): void {
    $this->open = [];
  }

  /**
   * Returns which depth levels have siblings to come.
   *
   * @return array<int, bool>
   *   TRUE for each such level, keyed by the depth from 1.
   */
  public function open(): array {
    return $this->open;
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
  public function assertNote(array $entry): void {
    $type = $entry['__type'] ?? NULL;

    // A closure type is checked when the note is rendered.
    if (is_string($type)) {
      PromptyNote::assertType($type);
    }
  }

  /**
   * Checks whether an entry has no condition, or one that passes.
   *
   * @param array<string, mixed> $entry
   *   A step, section or note array.
   * @param array<string, mixed> $results
   *   The answers the condition is tested against.
   *
   * @return bool
   *   TRUE when the entry is due.
   */
  public function isDue(array $entry, #[\SensitiveParameter] array $results): bool {
    $condition = $entry['__condition'] ?? NULL;

    return !is_callable($condition) || $condition($results);
  }

  /**
   * Checks whether any of the given steps would render against the answers.
   *
   * A step whose condition fails answers NULL for the conditions after it, as
   * it does when the walk skips it.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps to test.
   * @param array<string, mixed> $results
   *   The answers each condition is tested against.
   * @param bool $is_early
   *   Whether an answer can still change before the steps are reached. A
   *   condition that raises an error then counts as one that may pass.
   *
   * @return bool
   *   TRUE when at least 1 step is unconditional or its condition passes.
   */
  public function isAnyDue(array $steps, #[\SensitiveParameter] array $results, bool $is_early = FALSE): bool {
    foreach ($steps as $step) {
      if ($is_early ? $this->predict($step, $results) !== FALSE : $this->isDue($step, $results)) {
        return TRUE;
      }

      $results = $this->withSkipped($results, [$step]);
    }

    return FALSE;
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
  public function withSkipped(#[\SensitiveParameter] array $results, array $steps): array {
    foreach ($steps as $step) {
      if (!isset($step['__key'])) {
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
   * Opens a step's connector and numbers the step.
   *
   * @param array<string, mixed> $step
   *   The step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the step.
   * @param bool|string $numbering
   *   FALSE for no numbers, TRUE for numbers, or 'total' to add the total.
   * @param string $prefix
   *   The number of the parent, or '' at the top level.
   * @param int $numbered
   *   The numbered steps before it at the same depth.
   * @param array<string, mixed> $results
   *   The answers so far.
   *
   * @return array{number: string|null, total: int|null}
   *   The step's number, or NULL when it takes none, and the number of steps
   *   due at the top level, or NULL when it is not drawn.
   */
  public function place(array $step, array $rest, int $depth, bool|string $numbering, string $prefix, int $numbered, #[\SensitiveParameter] array $results): array {
    // A later sibling's condition cannot be decided until this step is
    // answered, so every remaining step counts as one that may render. The
    // widget settles the connector from its answer before it draws.
    $this->mark($depth, $rest === []);

    if (!$numbering || !$this->isNumbered($step)) {
      return ['number' => NULL, 'total' => NULL];
    }

    $number = $numbered + 1;

    return [
      'number' => $prefix !== '' ? $prefix . '.' . $number : (string) $number,
      'total' => $depth === 0 && $numbering === 'total' ? $number + $this->dueCount($rest, $results) : NULL,
    ];
  }

  /**
   * Adds a step's number to its label.
   *
   * @param string $label
   *   The label as printable text.
   * @param string|null $number
   *   The number, or NULL for none.
   * @param int|null $total
   *   The total to draw with the number, or NULL for none.
   *
   * @return string
   *   The label. The number follows it after a space, and is dim.
   */
  public function numbered(string $label, ?string $number, ?int $total): string {
    if ($number === NULL) {
      return $label;
    }

    $suffix = $total === NULL ? '(' . $number . ')' : sprintf($this->style->label('step_total'), (int) $number, $total);

    return $label . ' ' . $this->style->color($suffix, 'dim');
  }

  /**
   * Settles a step's connector once its answer is known.
   *
   * Later siblings' conditions run against the answers each will see when
   * reached, except that the step's children are not answered yet. Each child
   * counts as skipped, so its key exists. A condition that raises an error
   * without the answer of a child leaves the connector open.
   *
   * @param array<string, mixed> $step
   *   The step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the step.
   * @param mixed $answer
   *   The answer the step resolved to.
   * @param array<string, mixed> $results
   *   The answers before the step.
   *
   * @return array<int, bool>
   *   What open() returns from now on.
   */
  public function settle(array $step, array $rest, int $depth, #[\SensitiveParameter] mixed $answer, #[\SensitiveParameter] array $results): array {
    /** @var string $key */
    $key = $step['__key'];
    /** @var list<array<string, mixed>> $children */
    $children = $step['__children'];
    $results[$key] = $answer;

    $this->mark($depth, !$this->isAnyDue($rest, $this->withSkipped($results, $children), $children !== []));

    return $this->open;
  }

  /**
   * Returns the row that leads from an answered step to its children.
   *
   * @param int $depth
   *   The nesting depth of the step.
   *
   * @return string
   *   The row.
   */
  public function branch(int $depth): string {
    return $this->layout->gutter($depth, $this->open) . $this->layout->bar();
  }

  /**
   * Renders a section or a note.
   *
   * @param array<string, mixed> $entry
   *   A section or note step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the entry.
   * @param array<string, mixed> $results
   *   The answers so far.
   * @param bool $is_first
   *   Whether nothing has been drawn above the entry in the flow.
   * @param bool $is_replaying
   *   Whether the entry is already on screen. The closures of a note don't
   *   run again then.
   *
   * @return array<int, string>|null
   *   The rows, which are none for a replayed note, or NULL when the entry is
   *   left out.
   *
   * @throws \UnexpectedValueException
   *   When a closure message or type returns anything other than a string.
   * @throws \InvalidArgumentException
   *   When a closure type returns a type that is not one of PromptyNote::TYPES.
   */
  public function entryLines(array $entry, array $rest, int $depth, #[\SensitiveParameter] array $results, bool $is_first, bool $is_replaying): ?array {
    if (!$this->isDue($entry, $results)) {
      return NULL;
    }

    if ($this->isSection($entry)) {
      /** @var string $title */
      $title = $entry['__section'];
      /** @var string $description */
      $description = $entry['__description'] ?? '';

      return $this->isAnyDue($this->group($rest), $results) ? $this->sectionLines($title, $description, $is_first) : NULL;
    }

    // The answers so far are known, so the connector settles before drawing.
    $this->mark($depth, !$this->isAnyDue($rest, $results));

    if ($is_replaying) {
      return [];
    }

    $message = $this->noteText('message', $entry['__note'], 'the text to draw', $results);
    $type = $this->noteText('type', $entry['__type'], sprintf('1 of: %s', implode(', ', PromptyNote::TYPES)), $results);
    PromptyNote::assertType($type);

    return $this->note->lines($message, $type, $depth, $this->open);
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
   * Checks whether an entry takes a number when numbering is on.
   *
   * @param array<string, mixed> $entry
   *   A step, section or note array.
   *
   * @return bool
   *   FALSE for a section, a note, and a step that was declared with
   *   PromptyFlow::unnumbered().
   */
  protected function isNumbered(array $entry): bool {
    return isset($entry['__key']) && ($entry['__numbered'] ?? TRUE) !== FALSE;
  }

  /**
   * Counts the numbered steps that are due against the answers so far.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps still to come at 1 depth.
   * @param array<string, mixed> $results
   *   The answers so far.
   *
   * @return int
   *   The number of numbered steps whose condition is absent or passes.
   */
  protected function dueCount(array $steps, #[\SensitiveParameter] array $results): int {
    return count(array_filter($steps, fn(array $step): bool => $this->isNumbered($step) && $this->predict($step, $results)));
  }

  /**
   * Tests a step's condition before the answers it reads can exist.
   *
   * The step's own evaluation, when the walk reaches it, runs unguarded.
   *
   * @param array<string, mixed> $step
   *   The step array.
   * @param array<string, mixed> $results
   *   The answers so far.
   *
   * @return bool|null
   *   TRUE when the step is due, or NULL when its condition raises a warning
   *   or an exception.
   */
  protected function predict(array $step, #[\SensitiveParameter] array $results): ?bool {
    set_error_handler(static function (int $severity, string $message): never {
      throw new \ErrorException($message, 0, $severity);
    });

    try {
      return $this->isDue($step, $results);
    }
    catch (\Throwable) {
      return NULL;
    }
    finally {
      restore_error_handler();
    }
  }

  /**
   * Marks whether a depth level still has siblings to come.
   *
   * @param int $depth
   *   The nesting depth to mark. Depth 0 has no connector.
   * @param bool $is_last
   *   Whether the step being rendered is the last visible one at that depth.
   */
  protected function mark(int $depth, bool $is_last): void {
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
   * Returns the steps of a section, which end at the next section.
   *
   * @param list<array<string, mixed>> $rest
   *   The steps after the section.
   *
   * @return list<array<string, mixed>>
   *   The steps and notes of the section.
   */
  protected function group(array $rest): array {
    $group = [];

    foreach ($rest as $step) {
      if ($this->isSection($step)) {
        break;
      }

      $group[] = $step;
    }

    return $group;
  }

  /**
   * Renders the heading of a section.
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
   *   The rows.
   */
  protected function sectionLines(string $title, string $description, bool $is_first): array {
    $lines = $is_first ? [''] : [];
    $symbol = $this->style->mark($is_first ? 'intro' : 'section', 'gray');

    $indent = $this->settings->current()->spacing['indent'];
    $gutter = $this->layout->gutter(0, []);

    foreach (explode("\n", $title) as $index => $text_line) {
      $lines = array_merge($lines, $this->text->wrap(($index === 0 ? $symbol : $this->layout->bar()) . $indent, $this->style->color($this->text->printable($text_line), 'bold'), $gutter));
    }

    if ($description !== '') {
      array_push($lines, ...$this->layout->body($description, 'dim', 0, [], TRUE));
    }

    $lines[] = $this->layout->bar();

    return $lines;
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
   * @param array<string, mixed> $results
   *   The answers so far.
   *
   * @return string
   *   The resolved string.
   *
   * @throws \UnexpectedValueException
   *   When the closure returns anything other than a string.
   */
  protected function noteText(string $parameter, mixed $value, string $expected, #[\SensitiveParameter] array $results): string {
    if (!$value instanceof \Closure) {
      /** @var string $value */
      return $value;
    }

    $resolved = $value($results);

    if (!is_string($resolved)) {
      throw new \UnexpectedValueException(sprintf('The %s closure of a note returned %s. It must return %s.', $parameter, get_debug_type($resolved), $expected));
    }

    return $resolved;
  }

}
