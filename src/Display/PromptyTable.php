<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Renders a table.
 *
 * @prompty-module table-box
 * @prompty-internal
 */
class PromptyTable extends PromptyFrame {

  /**
   * Renders a table.
   *
   * @param array<mixed> $rows
   *   The rows, as Prompty::table() takes them.
   * @param array<mixed> $headers
   *   The header cells, or [] for no header row.
   *
   * @return list<string>
   *   The lines, closed with a bar, or [] when there are no rows and no
   *   headers.
   *
   * @throws \InvalidArgumentException
   *   When a row or a cell is not valid.
   */
  public function lines(array $rows, array $headers): array {
    if ($rows === [] && $headers === []) {
      return [];
    }

    $items = [];

    if ($headers !== []) {
      $items[] = ['cells' => $this->cells($headers, 'headers'), 'text' => '', 'base' => 'bold'];
    }

    foreach (array_values($rows) as $index => $row) {
      $items[] = is_string($row)
        ? ['cells' => NULL, 'text' => $row, 'base' => 'bold']
        : ['cells' => $this->cells($row, sprintf('row %d', $index)), 'text' => '', 'base' => ''];
    }

    if ($this->settings->current()->isPlain) {
      return $this->plainLines($items, $headers !== []);
    }

    $widths = $this->columnWidths($items);
    $span = [array_sum($widths) + 3 * (count($widths) - 1)];

    $lines = [];
    $previous = NULL;

    foreach ($items as $index => $item) {
      $is_cells = $item['cells'] !== NULL;

      // Cell rows follow each other without a rule. A header row, a section
      // row and the table edges are ruled off.
      if ($previous === NULL) {
        $lines[] = $this->rule($widths, FALSE, $is_cells, 'top');
      }
      elseif (!$is_cells || $previous['cells'] === NULL || ($index === 1 && $headers !== [])) {
        $lines[] = $this->rule($widths, $previous['cells'] !== NULL, $is_cells, 'middle');
      }

      $lines = $is_cells
        ? array_merge($lines, $this->rowLines($item['cells'], $widths, $item['base']))
        : array_merge($lines, $this->rowLines([$item['text']], $span, $item['base']));

      $previous = $item;
    }

    $lines[] = $this->rule($widths, $previous !== NULL && $previous['cells'] !== NULL, FALSE, 'bottom');
    $lines[] = $this->layout->bar();

    return $lines;
  }

  /**
   * Renders the rows as sentences, with the header before each cell.
   *
   * @param list<array{cells: list<string>|null, text: string, base: string}> $items
   *   The cell rows and section rows of the table.
   * @param bool $has_headers
   *   Whether the first item holds the headers.
   *
   * @return list<string>
   *   The lines, closed with an empty one.
   */
  protected function plainLines(array $items, bool $has_headers): array {
    // Without a row of cells to name, the headers are a line of their own.
    $has_cells = array_filter(array_slice($items, 1), static fn(array $item): bool => $item['cells'] !== NULL) !== [];
    $headers = $has_headers && $has_cells ? array_shift($items)['cells'] ?? [] : [];
    $lines = [];

    foreach ($items as $item) {
      $cells = $item['cells'] ?? [$item['text']];

      foreach ($item['cells'] ?? [] as $column => $cell) {
        $header = $headers[$column] ?? '';
        $cells[$column] = $header === '' ? $cell : $header . ': ' . $cell;
      }

      array_push($lines, ...$this->layout->body(str_replace("\n", ' ', implode('; ', $cells)), '', 0, []));
    }

    return [...$lines, ''];
  }

  /**
   * Validates a row and returns its cells as strings.
   *
   * @param mixed $row
   *   The row or the headers.
   * @param string $name
   *   The name of the row in an error message.
   *
   * @return list<string>
   *   The cells in order.
   *
   * @throws \InvalidArgumentException
   *   When the row is not an array or a cell is not a string, an integer or
   *   a float.
   */
  protected function cells(mixed $row, string $name): array {
    if (!is_array($row)) {
      throw new \InvalidArgumentException(sprintf('Table %s of type "%s" is not valid. Provide a list of cells, or a string for a section row.', $name, get_debug_type($row)));
    }

    $cells = [];

    foreach ($row as $cell) {
      if (!is_string($cell) && !is_int($cell) && !is_float($cell)) {
        throw new \InvalidArgumentException(sprintf('Table %s holds a cell of type "%s". A cell must be a string, an integer or a float.', $name, get_debug_type($cell)));
      }

      $cells[] = (string) $cell;
    }

    return $cells;
  }

  /**
   * Calculates the content width of each column.
   *
   * A section row wider than the columns widens the last column. While the
   * table is wider than the terminal, the widest column loses 1 column, the
   * rightmost of equally wide ones first. No column shrinks below 1.
   *
   * @param list<array{cells: list<string>|null, text: string, base: string}> $items
   *   The cell rows and section rows of the table.
   *
   * @return list<int>
   *   The content width of each column.
   */
  protected function columnWidths(array $items): array {
    $count = max(1, ...array_map(fn(array $item): int => count($item['cells'] ?? []), $items));
    $widths = array_fill(0, $count, 0);
    $section = 0;

    foreach ($items as $item) {
      if ($item['cells'] === NULL) {
        $section = max($section, $this->contentWidth($item['text'], $item['base']));

        continue;
      }

      foreach ($item['cells'] as $column => $cell) {
        $widths[$column] = max($widths[$column], $this->contentWidth($cell, $item['base']));
      }
    }

    $widths[$count - 1] += max(0, $section - (array_sum($widths) + 3 * ($count - 1)));
    $available = $this->availableWidth($count);

    return array_sum($widths) > $available ? $this->shrunk(array_values($widths), $available) : array_values($widths);
  }

  /**
   * Shrinks the widest columns until the table fits.
   *
   * @param list<int> $widths
   *   The width of each column, wider together than $available.
   * @param int $available
   *   The columns available for all the content.
   *
   * @return list<int>
   *   The widths. Columns wider than the level where the table fits take that
   *   level, and the leftmost of them share the columns left over.
   */
  protected function shrunk(array $widths, int $available): array {
    $cut = static fn(int $level): array => array_map(static fn(int $width): int => min($width, $level), $widths);
    $level = 1;
    $above = max(1, ...$widths);

    // $above never fits, and $level does unless it is 1.
    while ($above - $level > 1) {
      $middle = intdiv($level + $above, 2);

      if (array_sum($cut($middle)) <= $available) {
        $level = $middle;
      }
      else {
        $above = $middle;
      }
    }

    $shrunk = $cut($level);
    $left = $available - array_sum($shrunk);

    foreach ($widths as $column => $width) {
      if ($left > 0 && $width > $level) {
        $shrunk[$column]++;
        $left--;
      }
    }

    return array_values($shrunk);
  }

}
