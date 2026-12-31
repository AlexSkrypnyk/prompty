<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds typed text with several lines, and lays it out in rows.
 *
 * A row ends at a newline or where the text wraps. Text wraps after a space, or
 * inside a word wider than a row. The last column of a row holds only the space
 * that the text wraps after or the cursor.
 *
 * @prompty-module textarea
 * @prompty-requires input
 * @prompty-internal
 */
class PromptyTextareaBuffer extends PromptyInputBuffer {

  /**
   * The column that moving between rows returns to.
   *
   * NULL takes the column of the cursor.
   */
  protected ?int $column = NULL;

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function edit(string $key): bool {
    $this->column = NULL;

    if ($key !== 'enter') {
      return parent::edit($key);
    }

    // A new line continues a default instead of replacing it.
    $this->isDefaultUntouched = FALSE;
    $this->insert("\n");

    return TRUE;
  }

  /**
   * Inserts pasted text with its newlines.
   *
   * @param string $text
   *   The text as the terminal sent it.
   *
   * @return bool
   *   TRUE when there was text to insert.
   */
  #[\Override]
  public function paste(#[\SensitiveParameter] string $text): bool {
    $text = $this->text->printableLines($text);

    if ($text === '') {
      return FALSE;
    }

    $this->column = NULL;
    $this->insert($text);

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function replace(#[\SensitiveParameter] string $text): void {
    $this->column = NULL;
    parent::replace($text);
  }

  /**
   * Moves the cursor to another row, as close to its column as the row allows.
   *
   * Further moves return to the column of the first one, also after a shorter
   * row.
   *
   * @param int $step
   *   The number of rows to move down, or up when negative.
   * @param int $columns
   *   The columns a row can take.
   */
  public function moveRow(int $step, int $columns): void {
    $starts = $this->rowStarts($columns);
    $row = $this->cursorRow($starts);
    $target = $row + $step;

    if (!isset($starts[$target])) {
      return;
    }

    $this->column ??= $this->text->displayWidth(substr($this->before, $starts[$row]));

    $contents = $this->contents();
    $offset = $starts[$target];
    $clusters = $this->text->clusters($this->rowText($starts, $target));
    $end = $starts[$target + 1] ?? NULL;

    // The end of a wrapped row is the start of the next one, so the cursor
    // stops before the last character.
    if ($end !== NULL && $contents[$end - 1] !== "\n") {
      array_pop($clusters);
    }

    $column = 0;

    foreach ($clusters as $cluster) {
      $column += $this->text->clusterWidth($cluster);

      if ($column > $this->column) {
        break;
      }

      $offset += strlen($cluster);
    }

    $this->before = substr($contents, 0, $offset);
    $this->after = substr($contents, $offset);
    $this->isDefaultUntouched = FALSE;
  }

  /**
   * Renders every row of the text, with the cursor in its row.
   *
   * @param int $columns
   *   The columns a row can take.
   *
   * @return array{list<string>, int}
   *   The styled rows without a gutter, and the index of the cursor's row.
   */
  public function renderedRows(int $columns): array {
    $starts = $this->rowStarts($columns);
    $cursor_row = $this->cursorRow($starts);
    $rows = [];

    foreach ($starts as $row => $start) {
      $text = $this->rowText($starts, $row);
      $split = strlen($this->before) - $start;
      $rows[] = $row === $cursor_row ? $this->withCursor(substr($text, 0, $split), rtrim(substr($text, $split), ' ')) : $this->style->color($this->drawn(rtrim($text, ' ')), $this->textStyle());
    }

    return [$rows, $cursor_row];
  }

  /**
   * Checks whether the character before the cursor has bytes to come.
   *
   * @return bool
   *   TRUE while a UTF-8 character is typed, since each byte reads as a key.
   */
  public function isCharacterPending(): bool {
    return preg_match('/(?:[\xC2-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF4][\x80-\xBF]{0,2})$/D', substr($this->before, -3)) === 1;
  }

  /**
   * Finds where each row starts.
   *
   * @param int $columns
   *   The columns a row can take.
   *
   * @return non-empty-list<int>
   *   The byte offset of each row in the text, in order.
   */
  protected function rowStarts(int $columns): array {
    $columns = max(2, $columns);
    $starts = [];
    $offset = 0;

    foreach (explode("\n", $this->contents()) as $line) {
      $start = $offset;
      $starts[] = $start;
      $word = $offset;
      $used = 0;
      $word_used = 0;

      foreach ($this->text->clusters($line) as $cluster) {
        $width = $this->text->clusterWidth($cluster);
        $is_space = $cluster === ' ';

        while ($used > 0 && $used + $width > $columns - ($is_space ? 0 : 1)) {
          $is_word_moved = !$is_space && $word > $start;
          $start = $is_word_moved ? $word : $offset;
          $used = $is_word_moved ? $word_used : 0;
          $starts[] = $start;
        }

        $offset += strlen($cluster);
        $used += $width;
        $word_used += $width;

        if ($is_space) {
          $word = $offset;
          $word_used = 0;
        }
      }

      // A full row has no column for the cursor after it.
      if ($used >= $columns) {
        $starts[] = $offset;
      }

      // The newline.
      $offset++;
    }

    return $starts;
  }

  /**
   * Finds the row that holds the cursor.
   *
   * @param list<int> $starts
   *   The offsets from rowStarts().
   *
   * @return int
   *   The index of the row.
   */
  protected function cursorRow(array $starts): int {
    $cursor = strlen($this->before);

    return count(array_filter($starts, static fn(int $start): bool => $start <= $cursor)) - 1;
  }

  /**
   * Returns the text of a row, without the newline that ends it.
   *
   * @param list<int> $starts
   *   The offsets from rowStarts().
   * @param int $row
   *   The index of the row.
   *
   * @return string
   *   The text, as typed.
   */
  protected function rowText(array $starts, int $row): string {
    $end = $starts[$row + 1] ?? NULL;

    return rtrim(substr($this->contents(), $starts[$row], $end === NULL ? NULL : $end - $starts[$row]), "\n");
  }

}
