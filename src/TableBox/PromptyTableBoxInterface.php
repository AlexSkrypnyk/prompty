<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares the table and box output the table-box module adds to Prompty.
 *
 * @prompty-module table-box
 */
interface PromptyTableBoxInterface {

  /**
   * Prints a table.
   *
   * Columns take the width of their widest cell. When the table is wider
   * than the terminal, the widest column shrinks and its cells wrap. A cell
   * may hold a newline to start another line.
   *
   * @param array<mixed> $rows
   *   The rows. A row is a list of cells, or a string drawn as a section row
   *   that spans every column. A cell is a string, an integer or a float.
   * @param array<mixed> $headers
   *   The header cells, or [] for no header row.
   *
   * @throws \InvalidArgumentException
   *   When a row is neither a list of cells nor a string, or a cell is not a
   *   string, an integer or a float.
   */
  public static function table(array $rows, array $headers = []): void;

  /**
   * Prints content in a box, under an optional title.
   *
   * The box is as wide as its widest line, up to the terminal width. A line
   * wider than that wraps, and its further rows keep its leading spaces.
   *
   * @param string $content
   *   The text in the box. A newline starts another line.
   * @param string $title
   *   The title drawn above the content and underlined, or '' for none.
   */
  public static function box(string $content, string $title = ''): void;

}
