<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Renders the rules and rows that a table and a box share.
 *
 * Every line starts with the gutter of the top level.
 *
 * @prompty-module table-box
 * @prompty-internal
 */
abstract class PromptyFrame {

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Gives the columns a line can take.
   */
  protected PromptyTerminal $terminal;

  /**
   * Measures the content and wraps it.
   */
  protected PromptyText $text;

  /**
   * Applies the configured colors and symbols.
   */
  protected PromptyStyle $style;

  /**
   * Draws the gutter.
   */
  protected PromptyLayout $layout;

  /**
   * Constructs a frame.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param PromptyTerminal $terminal
   *   Gives the columns a line can take.
   * @param PromptyText $text
   *   Measures the content and wraps it.
   * @param PromptyStyle $style
   *   Applies the configured colors and symbols.
   * @param PromptyLayout $layout
   *   Draws the gutter.
   */
  public function __construct(PromptySettings $settings, PromptyTerminal $terminal, PromptyText $text, PromptyStyle $style, PromptyLayout $layout) {
    $this->settings = $settings;
    $this->terminal = $terminal;
    $this->text = $text;
    $this->style = $style;
    $this->layout = $layout;
  }

  /**
   * Returns the tree gutter drawn before every line.
   */
  protected function frameGutter(): string {
    return $this->layout->gutter(0, []);
  }

  /**
   * Returns the columns left for the contents of the frame.
   *
   * @param int $count
   *   The number of columns the frame is divided into.
   *
   * @return int
   *   The terminal width without the gutter, the borders and the padding. It
   *   is negative when the terminal is narrower than those.
   */
  protected function availableWidth(int $count): int {
    // Each column adds a vertical border and 2 spaces of padding, and the
    // frame adds 1 closing border.
    return $this->terminal->columns() - $this->text->displayWidth($this->frameGutter()) - 3 * $count - 1;
  }

  /**
   * Renders a horizontal rule.
   *
   * @param list<int> $widths
   *   The content width of each column.
   * @param bool $has_columns_above
   *   Whether the row above the rule is divided into columns.
   * @param bool $has_columns_below
   *   Whether the row below the rule is divided into columns.
   * @param string $edge
   *   Where the rule sits in the frame: 'top', 'bottom' or 'middle'.
   *
   * @return string
   *   The rule, after the gutter.
   */
  protected function rule(array $widths, bool $has_columns_above, bool $has_columns_below, string $edge): string {
    $join = match (TRUE) {
      $has_columns_above && $has_columns_below => 'box_cross',
      $has_columns_above => 'box_bottom_tee',
      $has_columns_below => 'box_top_tee',
      default => 'box_horizontal',
    };

    [$left, $right] = match ($edge) {
      'top' => ['box_top_left', 'box_top_right'],
      'bottom' => ['box_bottom_left', 'box_bottom_right'],
      default => ['box_left_tee', 'box_right_tee'],
    };

    $segments = array_map(fn(int $width): string => str_repeat($this->style->symbol('box_horizontal'), $width + 2), $widths);

    return $this->frameGutter() . $this->style->color($this->style->symbol($left) . implode($this->style->symbol($join), $segments) . $this->style->symbol($right), 'gray');
  }

  /**
   * Renders 1 row of cells, wrapped to the column widths.
   *
   * @param list<string> $cells
   *   The cell texts. A missing cell is drawn empty.
   * @param list<int> $widths
   *   The content width of each column.
   * @param string $base
   *   The color the cell texts are drawn in.
   *
   * @return list<string>
   *   The rendered lines, as many as the tallest cell needs.
   */
  protected function rowLines(array $cells, array $widths, string $base): array {
    $columns = [];

    foreach ($widths as $column => $width) {
      $columns[] = $this->contentLines($cells[$column] ?? '', $base, $width);
    }

    $height = max(1, ...array_map(count(...), $columns));
    $lines = [];

    for ($line = 0; $line < $height; $line++) {
      $lines[] = $this->bordered(array_map(fn(array $column_lines): string => $column_lines[$line] ?? '', $columns), $widths);
    }

    return $lines;
  }

  /**
   * Draws 1 line between vertical borders.
   *
   * @param list<string> $contents
   *   The content of each column on this line.
   * @param list<int> $widths
   *   The content width of each column.
   *
   * @return string
   *   The line, after the gutter.
   */
  protected function bordered(array $contents, array $widths): string {
    $border = $this->style->mark('box_vertical', 'gray');
    $line = $this->frameGutter() . $border;

    foreach ($widths as $column => $width) {
      $content = $contents[$column] ?? '';
      $line .= ' ' . $content . str_repeat(' ', max(0, $width - $this->text->displayWidth($content))) . ' ' . $border;
    }

    return $line;
  }

  /**
   * Splits styled text into lines and wraps each to a width.
   *
   * The rows of a wrapped line keep its leading spaces when they leave room
   * for content. A style the text leaves open is reset at the end of every
   * row, so it does not reach the padding or the border.
   *
   * @param string $text
   *   The text. A newline starts another line.
   * @param string $base
   *   The color the text is drawn in.
   * @param int $width
   *   The columns available on each row.
   *
   * @return list<string>
   *   The rows.
   */
  protected function contentLines(string $text, string $base, int $width): array {
    $rows = [];

    foreach (explode("\n", $text) as $text_line) {
      $indent = str_repeat(' ', strspn($text_line, ' '));
      $indent = strlen($indent) < $width ? $indent : '';

      foreach ($this->text->wrapWithin('', $this->style->styled($text_line, $base), $indent, $width, $width - strlen($indent)) as $row) {
        preg_match_all('/\033\[[0-9;:]*m/', $row, $matches);
        $last = end($matches[0]);
        $rows[] = $last !== FALSE && preg_match('/^\033\[0*m$/', $last) !== 1 ? $row . $this->settings->current()->colors['reset'] : $row;
      }
    }

    return $rows;
  }

  /**
   * Measures the widest line of styled text.
   *
   * @param string $text
   *   The text. A newline starts another line.
   * @param string $base
   *   The color the text is drawn in.
   *
   * @return int
   *   The width in columns of the widest line.
   */
  protected function contentWidth(string $text, string $base): int {
    return max(array_map(fn(string $text_line): int => $this->text->displayWidth($this->style->styled($text_line, $base)), explode("\n", $text)));
  }

}
