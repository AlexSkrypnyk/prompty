<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * 🧙Prompty - Zero-dependency interactive CLI prompt library.
 *
 * Copy the contents of this file directly into your script, preserving
 * this header.
 *
 * @license MIT
 * @see LICENSE file for full license text.
 *
 * Copyright (c) 2026 Alex Skrypnyk
 * https://github.com/AlexSkrypnyk/prompty
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software to deal in it without restriction, including the rights to
 * use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies, subject to the following condition:
 *
 * This notice must be included in all copies of this file, including when
 * used as a part of other files.
 *
 * @phpstan-type PromptyAnswers array<string, string|bool|list<string>|null>
 *
 * @phpstan-type PromptyFlowOptions array{
 *   intro: string|callable|null,
 *   outro: string|callable|null,
 *   cancelled: string|callable|null,
 *   failed: string|callable|null,
 *   numbering: bool|string,
 *   config: array<int, mixed>,
 * }
 */
class Prompty extends PromptyBase implements
  PromptyInterface,
  PromptyManifestInterface,
  PromptyFlowInterface,
  PromptyTasksInterface {

  use PromptyInputTrait;
  use PromptyTextTrait;
  use PromptySelectTrait;
  use PromptyMultiselectTrait;
  use PromptySuggestTrait;
  use PromptyConfirmTrait;
  use PromptyPauseTrait;
  use PromptyLegendTrait;
  use PromptyFlowTrait;
  use PromptyFlowTreeTrait;
  use PromptyStepBackTrait;
  use PromptyTasksTrait;

  /**
   * The modules this build holds.
   */
  public const array MODULES = [
    'base',
    'input',
    'text',
    'select',
    'multiselect',
    'suggest',
    'confirm',
    'pause',
    'flow',
    'tasks',
    'table-box',
  ];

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
   *
   * @prompty-module table-box
   */
  public static function table(array $rows, array $headers = []): void {
    $r = static::instance()->runtime;
    $lines = (new PromptyTable($r->settings, $r->terminal, $r->text, $r->style, $r->layout))->lines($rows, $headers);

    if ($lines === []) {
      return;
    }

    $r->output->printLines($lines);
  }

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
   *
   * @prompty-module table-box
   */
  public static function box(string $content, string $title = ''): void {
    $r = static::instance()->runtime;
    $r->output->printLines((new PromptyBox($r->settings, $r->terminal, $r->text, $r->style, $r->layout))->lines($content, $title));
  }

}
