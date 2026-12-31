<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Renders the rows of a control or a task at their depth in the tree.
 *
 * Every method returns rows and prints nothing. The depth is 0 outside a flow
 * and at the top level of one. $open holds TRUE for each deeper level that has
 * siblings to come, and such a level draws a bar in the gutter.
 *
 * @prompty-internal
 */
class PromptyLayout {

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Makes text printable and wraps it.
   */
  protected PromptyText $text;

  /**
   * Applies the configured colors, symbols and labels.
   */
  protected PromptyStyle $style;

  /**
   * Constructs a layout.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param PromptyText $text
   *   Makes text printable and wraps it.
   * @param PromptyStyle $style
   *   Applies the configured colors, symbols and labels.
   */
  public function __construct(PromptySettings $settings, PromptyText $text, PromptyStyle $style) {
    $this->settings = $settings;
    $this->text = $text;
    $this->style = $style;
  }

  /**
   * Returns the styled vertical bar that connects the rows of the tree.
   */
  public function bar(): string {
    return $this->style->mark('bar', 'gray');
  }

  /**
   * Returns what starts a row with content: the bar, then the indentation.
   *
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return string
   *   The gutter.
   */
  public function gutter(int $depth, array $open): string {
    $indent = $this->settings->current()->spacing['indent'];
    $gutter = $this->bar() . $indent;

    for ($level = 1; $level <= $depth; $level++) {
      $gutter .= (($open[$level] ?? FALSE) ? $this->bar() : ' ') . $indent;
    }

    return $gutter;
  }

  /**
   * Returns a row with no content, which is the bar alone at the top level.
   *
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return string
   *   The row.
   */
  public function blank(int $depth, array $open): string {
    return $depth > 0 ? $this->gutter($depth, $open) : $this->bar();
  }

  /**
   * Renders a label after its state symbol.
   *
   * @param string $label
   *   The label. It is drawn as given, so it has to be printable.
   * @param string $symbol
   *   The key of the symbol drawn before the label.
   * @param string $color
   *   The color of the symbol.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return list<string>
   *   The label rows. Continuation rows align with the rows below the label.
   */
  public function label(string $label, string $symbol, string $color, int $depth = 0, array $open = []): array {
    return $this->markedLabel($label, $this->style->mark($symbol, $color), $depth, $open);
  }

  /**
   * Renders a label after a marker.
   *
   * @param string $label
   *   The label. It is drawn as given, so it has to be printable.
   * @param string $marker
   *   The styled text drawn before the label.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return list<string>
   *   The label rows. Continuation rows align with the rows below the label.
   */
  public function markedLabel(string $label, string $marker, int $depth = 0, array $open = []): array {
    // The marker stands in the column of the parent's content.
    $gutter = ($depth > 0 ? $this->gutter($depth - 1, $open) : '') . $marker . $this->settings->current()->spacing['indent'];

    return $this->text->wrapIndented($gutter, $label, $this->gutter($depth, $open));
  }

  /**
   * Renders a description, dim and italic.
   *
   * @param string $description
   *   The description. A newline starts another row, and SGR styling is kept.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows, closed with a blank one.
   */
  public function description(string $description, int $depth = 0, array $open = []): array {
    return [...$this->body($description, 'dim_italic', $depth, $open), $this->blank($depth, $open)];
  }

  /**
   * Renders text below a label.
   *
   * @param string $text
   *   The text. A newline starts another row.
   * @param string $color
   *   The color the text is drawn in.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   * @param bool $is_plain
   *   Whether to remove the SGR styling of the text.
   *
   * @return list<string>
   *   The rows. A wrapped row keeps the leading spaces of its line.
   */
  public function body(string $text, string $color, int $depth, array $open, bool $is_plain = FALSE): array {
    $gutter = $this->gutter($depth, $open);
    $rows = [];

    foreach (explode("\n", $text) as $line) {
      array_push($rows, ...$this->text->wrapIndented($gutter, $this->style->styled($is_plain ? $this->text->printable($line) : $line, $color), $gutter));
    }

    return $rows;
  }

  /**
   * Renders the hint of an option after an arrow.
   *
   * @param string $hint
   *   The hint. A newline starts another row.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows.
   */
  public function hint(string $hint, int $depth = 0, array $open = []): array {
    $body_prefix = $this->blank($depth, $open);
    $spacing = $this->settings->current()->spacing;
    $continuation = $body_prefix . $spacing['hint_cont'];
    $gutter = $body_prefix . $spacing['hint_indent'] . $this->style->mark('hint_arrow', 'dim') . ' ';
    $lines = [];

    foreach (explode("\n", $hint) as $text_line) {
      $lines = array_merge($lines, $this->text->wrapIndented($gutter, $this->style->color($this->text->printable($text_line), 'dim_italic'), $continuation));
      $gutter = $continuation;
    }

    return $lines;
  }

  /**
   * Renders the help below an input.
   *
   * A blank row comes first, so the help stays apart from the input above it,
   * which can also be dim.
   *
   * @param string $help
   *   The help, or '' for none. A newline starts another row.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows, or none when the help is empty.
   */
  public function help(string $help, int $depth = 0, array $open = []): array {
    if ($help === '') {
      return [];
    }

    return [$this->blank($depth, $open), ...$this->body($help, 'dim', $depth, $open, TRUE)];
  }

  /**
   * Renders the message of a rejected answer.
   *
   * @param string|null $error
   *   The message, or NULL when the answer has not been rejected.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows, or none when $error is NULL.
   */
  public function error(?string $error, int $depth = 0, array $open = []): array {
    if ($error === NULL) {
      return [];
    }

    $gutter = $this->gutter($depth, $open);
    $marker = ltrim($this->style->symbol('error') . ' ');

    return $this->text->wrap($gutter, $this->style->color($marker . $this->text->printable($error), 'red'), $gutter . $this->text->pad($marker));
  }

  /**
   * Renders an answered control.
   *
   * @param string $label
   *   The label. Its styling is removed.
   * @param string $value
   *   The text that shows the answer. A newline starts another row.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows, closed with a blank one.
   */
  public function completed(string $label, string $value, int $depth = 0, array $open = []): array {
    return $this->settled($label, 'completed', 'cyan', $this->valueLines($value), $depth, $open);
  }

  /**
   * Renders a cancelled control.
   *
   * @param string $label
   *   The label. Its styling is removed.
   * @param string $value
   *   The text that shows the input at the time, or '' for none. A newline
   *   starts another row.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows, closed with a blank one.
   */
  public function cancelled(string $label, string $value, int $depth = 0, array $open = []): array {
    $lines = $this->valueLines($value);
    $last = array_pop($lines);
    $is_blank = $this->text->stripAnsi($last) === '';
    $cancelled = $this->style->color($this->style->label('cancelled'), 'red');

    return $this->settled($label, 'active', 'red', [...$lines, $is_blank ? $cancelled : $last . ' ' . $cancelled], $depth, $open);
  }

  /**
   * Renders a control whose answer was rejected without input.
   *
   * @param string $label
   *   The label. Its styling is removed.
   * @param string $value
   *   The text that shows the rejected answer, or '' to draw no row for it. A
   *   newline starts another row.
   * @param string $error
   *   The error message.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows, closed with a blank one.
   */
  public function failed(string $label, string $value, string $error, int $depth = 0, array $open = []): array {
    return $this->settled($label, 'active', 'red', $this->text->printable($value) === '' ? [] : $this->valueLines($value), $depth, $open, $error);
  }

  /**
   * Styles each line of the text that shows an answer.
   *
   * @param string $value
   *   The text.
   *
   * @return non-empty-list<string>
   *   The printable lines, drawn dim.
   */
  protected function valueLines(string $value): array {
    return array_map(fn(string $line): string => $this->style->color($this->text->printable($line), 'dim'), explode("\n", $value));
  }

  /**
   * Renders a control that asks no more.
   *
   * @param string $label
   *   The label. Its styling is removed.
   * @param string $symbol
   *   The key of the symbol drawn before the label.
   * @param string $color
   *   The color of the symbol.
   * @param list<string> $lines
   *   The styled lines below the label.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   * @param string|null $error
   *   The error message, or NULL for none.
   *
   * @return array<int, string>
   *   The rows, closed with a blank one.
   */
  protected function settled(string $label, string $symbol, string $color, array $lines, int $depth, array $open, ?string $error = NULL): array {
    $gutter = $this->gutter($depth, $open);
    $rows = [];

    foreach ($lines as $line) {
      array_push($rows, ...$this->text->wrap($gutter, $line, $gutter));
    }

    return [
      ...$this->label($this->text->printable($label), $symbol, $color, $depth, $open),
      ...$rows,
      ...$this->error($error, $depth, $open),
      $this->blank($depth, $open),
    ];
  }

}
