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
  PromptyTasksInterface,
  PromptyTableBoxInterface {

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
  use PromptyTableBoxTrait;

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

}
