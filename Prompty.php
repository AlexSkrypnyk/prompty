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
 * @phpstan-type PromptyConfig array{
 *   symbols_unicode: array<string, string>,
 *   symbols_ascii: array<string, string>,
 *   colors: array<string, string>,
 *   spacing: array<string, string>,
 *   labels: array<string, string>,
 *   unicode: bool|null,
 *   ansi: bool|null,
 *   env_prefix: string,
 *   truthy: list<string>,
 *   falsy: list<string>,
 *   output: resource|\Closure|null,
 *   interactive: bool,
 *   scroll: int,
 *   width: int,
 *   legend: bool,
 *   back_key: string,
 * }
 *
 * @phpstan-type PromptyAnswers array<string, string|bool|list<string>|null>
 *
 * @phpstan-type PromptyFlowOptions array{
 *   intro: string|callable|null,
 *   outro: string|callable|null,
 *   cancelled: string|callable|null,
 *   failed: string|callable|null,
 *   numbering: bool|string,
 *   symbols_unicode: array<string, string>|null,
 *   symbols_ascii: array<string, string>|null,
 *   colors: array<string, string>|null,
 *   spacing: array<string, string>|null,
 *   labels: array<string, string>|null,
 *   unicode: bool|null,
 *   ansi: bool|null,
 *   env_prefix: string|null,
 *   truthy: list<string>|null,
 *   falsy: list<string>|null,
 *   output: mixed,
 *   interactive: bool|string|null,
 *   scroll: int|null,
 *   width: int|null,
 *   legend: bool|null,
 *   back_key: string|null,
 * }
 */
class Prompty extends PromptyBase {

  use PromptyInputTrait;
  use PromptyTextTrait;
  use PromptySelectTrait;
  use PromptyMultiselectTrait;
  use PromptySuggestTrait;
  use PromptyConfirmTrait;
  use PromptyPauseTrait;
  use PromptyLegendTrait;
  use PromptyFlowTrait;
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
    'legend',
    'flow',
    'step-back',
    'tasks',
    'table-box',
  ];

}

/**
 * A flow step an application describes as an object.
 *
 * PromptyFlow::add() asks widget() with arguments() when the flow reaches the
 * step, and skips the step when condition() returns FALSE.
 *
 * @prompty-module flow
 */
interface PromptyStepInterface {

  /**
   * Returns the step key the answer is stored under.
   *
   * @return string
   *   The step key.
   */
  public function key(): string;

  /**
   * Returns the widget that asks the step.
   *
   * @return string
   *   'text', 'select', 'multiselect', 'suggest' or 'confirm'.
   */
  public function widget(): string;

  /**
   * Returns the widget's named arguments for the answers collected so far.
   *
   * @param array<string, mixed> $results
   *   The answers collected so far, with NULL for a skipped step.
   *
   * @return array<string, mixed>
   *   The arguments keyed by parameter name, including 'label'.
   */
  public function arguments(array $results): array;

  /**
   * Returns whether the step is asked, for the answers collected so far.
   *
   * @param array<string, mixed> $results
   *   The answers collected so far, with NULL for a skipped step.
   *
   * @return bool
   *   TRUE to ask the step, FALSE to skip it and its children.
   */
  public function condition(array $results): bool;

}

/**
 * Declares the steps of a flow as 1 chain, then runs them.
 *
 * Each widget method adds a step under a key. children() opens a scope under
 * the step added last and end() closes it, so the chain nests the way the
 * tree draws.
 *
 * A widget argument given as a closure receives the answers collected so far
 * when the step is reached, and its return value is the argument. Arguments
 * that take a callable on the widget itself keep their meaning: transform,
 * validate, order, a suggest's options and a task's action, hint, success
 * and failure.
 *
 * @prompty-module flow
 */
class PromptyFlow extends PromptyFlowBase {

  use PromptyTextStepTrait;
  use PromptySelectStepTrait;
  use PromptyMultiselectStepTrait;
  use PromptySuggestStepTrait;
  use PromptyConfirmStepTrait;
  use PromptyPauseStepTrait;
  use PromptyTasksStepTrait;

}

/**
 * Holds what every build of Prompty needs, whatever modules it is built with.
 *
 * That is the lifecycle, the configuration, output, styling, wrapping, and the
 * renderers more than 1 module draws with.
 *
 * A method that a module extends is a seam: here it does nothing beyond what a
 * build without that module needs, and exactly 1 module overrides it.
 *
 * @phpstan-import-type PromptyConfig from Prompty
 * @phpstan-import-type PromptyAnswers from Prompty
 */
abstract class PromptyBase {

  /**
   * Where shell commands send their errors.
   *
   * Windows' cmd.exe cannot open /dev/null, and a failed redirect skips the
   * command and prints an error instead.
   */
  protected const NULL_DEVICE = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';

  /**
   * Columns assumed when the terminal width cannot be detected.
   */
  protected const DEFAULT_COLUMNS = 80;

  /**
   * Seconds a detected terminal width is reused before it is measured again.
   */
  protected const COLUMNS_REFRESH = 1;

  /**
   * Ctrl keys a terminal sends as cancel, backspace, tab and enter.
   *
   * The names readKey() gives them are the names of those keys, so none can
   * be the back key.
   */
  protected const array RESERVED_CTRL_KEYS = ['ctrl-c', 'ctrl-h', 'ctrl-i', 'ctrl-j', 'ctrl-m'];

  /**
   * The types a note can have.
   *
   * Each type has a 'note_<type>' symbol and a 'note_<type>' colour.
   */
  protected const array NOTE_TYPES = ['info', 'success', 'warning', 'error'];

  /**
   * Characters a terminal draws 2 columns wide.
   *
   * Covers the East Asian wide and fullwidth ranges, emoji presentation
   * characters and the emoji variation selector.
   */
  protected const WIDE_PATTERN = '/[\x{1100}-\x{115F}\x{231A}\x{231B}\x{2329}\x{232A}\x{23E9}-\x{23EC}\x{23F0}\x{23F3}\x{25FD}\x{25FE}\x{2614}\x{2615}'
    . '\x{2648}-\x{2653}\x{267F}\x{2693}\x{26A1}\x{26AA}\x{26AB}\x{26BD}\x{26BE}\x{26C4}\x{26C5}\x{26CE}\x{26D4}\x{26EA}\x{26F2}\x{26F3}\x{26F5}'
    . '\x{26FA}\x{26FD}\x{2705}\x{270A}\x{270B}\x{2728}\x{274C}\x{274E}\x{2753}-\x{2755}\x{2757}\x{2795}-\x{2797}\x{27B0}\x{27BF}\x{2B1B}\x{2B1C}'
    . '\x{2B50}\x{2B55}\x{2E80}-\x{303E}\x{3041}-\x{33FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{A000}-\x{A4CF}\x{A960}-\x{A97F}\x{AC00}-\x{D7A3}'
    . '\x{F900}-\x{FAFF}\x{FE0F}\x{FE10}-\x{FE19}\x{FE30}-\x{FE6F}\x{FF00}-\x{FF60}\x{FFE0}-\x{FFE6}\x{1F004}\x{1F0CF}\x{1F18E}\x{1F191}-\x{1F19A}'
    . '\x{1F1E6}-\x{1F1FF}\x{1F200}-\x{1F251}\x{1F300}-\x{1F64F}\x{1F680}-\x{1F6FF}\x{1F7E0}-\x{1F7EB}\x{1F90C}-\x{1F9FF}\x{1FA70}-\x{1FAFF}'
    . '\x{20000}-\x{3FFFD}]/u';

  /**
   * Escape sequences a terminal acts on rather than draws.
   *
   * Matches an ECMA-48 CSI sequence, and a control string (OSC, DCS, SOS, PM
   * or APC) up to BEL or ST. A control string with no terminator ends at the
   * next ESC or at the end of the text.
   */
  protected const ESCAPE_PATTERN = '/\033(?:\[[0-?]*[ -\/]*[@-~]|[\]PX^_][^\007\033]*(?:\007|\033\\\\)?)/';

  /**
   * A well-formed UTF-8 sequence, captured, or a single byte 0x80-0x9F.
   *
   * Replacing each match with its capture keeps every sequence and removes
   * each byte 0x80-0x9F that no sequence holds.
   */
  protected const LONE_C1_PATTERN = '/([\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})|[\x80-\x9F]/';

  /**
   * The release version, or the placeholder token in an unreleased copy.
   */
  public const VERSION = '__PROMPTY_VERSION__';

  /**
   * The module of each public method that a module adds.
   */
  protected const array METHOD_MODULES = [
    'text' => 'text',
    'select' => 'select',
    'multiselect' => 'multiselect',
    'suggest' => 'suggest',
    'confirm' => 'confirm',
    'pause' => 'pause',
    'flow' => 'flow',
    'task' => 'tasks',
    'table' => 'table-box',
    'box' => 'table-box',
  ];

  /**
   * Singleton instance.
   *
   * @var static|null
   */
  protected static ?self $instance = NULL;

  /**
   * Whether a flow is running, so it sets up the terminal for its widgets.
   */
  protected static bool $isInFlow = FALSE;

  /**
   * Handler called for every answer a validator rejects.
   *
   * Receives the widget label, the rejected answer and the validator's
   * message. An exception it throws replaces the re-prompt or the rejection
   * of a discovered value.
   */
  protected static ?\Closure $onInvalid = NULL;

  /**
   * Terminal settings saved by setupTty() for teardownTty() to restore.
   */
  protected ?string $prevTty = NULL;

  /**
   * Collected answers.
   *
   * @var PromptyAnswers
   */
  protected array $results = [];

  /**
   * The step being rendered, and the data needed to settle its connector.
   *
   * @var array{
   *   key: string,
   *   depth: int,
   *   rest: list<array<string, mixed>>,
   * }|null
   */
  protected ?array $pending = NULL;

  /**
   * Whether the running flow has drawn its intro, a step or a section.
   */
  protected bool $hasDrawn = FALSE;

  /**
   * Terminal rows the running flow has printed.
   */
  protected int $rows = 0;

  /**
   * Input stream for reading keystrokes (defaults to STDIN).
   *
   * @var resource|null
   */
  protected $input;

  /**
   * Unicode symbol set.
   *
   * @var array<string, string>
   */
  protected array $cfgSymbolsUnicode = [
    'bar' => '│',
    'completed' => '◆',
    'active' => '◇',
    'intro' => '┌',
    'outro' => '└',
    'section' => '├',
    'pointer' => '❯',
    'radio_on' => '●',
    'radio_off' => '○',
    'check_on' => '◼',
    'check_off' => '◻',
    'hint_arrow' => '↳',
    'error' => '▲',
    'scroll_up' => '↑',
    'scroll_down' => '↓',
    'success' => '✓',
    'spinner' => '◒◐◓◑',
    'ellipsis' => '…',
    'box_top_left' => '┌',
    'box_top_right' => '┐',
    'box_bottom_left' => '└',
    'box_bottom_right' => '┘',
    'box_horizontal' => '─',
    'box_vertical' => '│',
    'box_cross' => '┼',
    'box_top_tee' => '┬',
    'box_bottom_tee' => '┴',
    'box_left_tee' => '├',
    'box_right_tee' => '┤',
    'legend_vertical' => '↑↓',
    'legend_horizontal' => '←→',
    'legend_separator' => '·',
    'note_info' => '●',
    'note_success' => '✓',
    'note_warning' => '▲',
    'note_error' => '✕',
  ];

  /**
   * ASCII symbol set.
   *
   * @var array<string, string>
   */
  protected array $cfgSymbolsAscii = [
    'bar' => '|',
    'completed' => '+',
    'active' => 'o',
    'intro' => '#',
    'outro' => '#',
    'section' => '#',
    'pointer' => '>',
    'radio_on' => '(*)',
    'radio_off' => '( )',
    'check_on' => '[x]',
    'check_off' => '[ ]',
    'hint_arrow' => '-->',
    'error' => '!',
    'scroll_up' => '^',
    'scroll_down' => 'v',
    'success' => '+',
    'spinner' => '|/-\\',
    'ellipsis' => '...',
    'box_top_left' => '+',
    'box_top_right' => '+',
    'box_bottom_left' => '+',
    'box_bottom_right' => '+',
    'box_horizontal' => '-',
    'box_vertical' => '|',
    'box_cross' => '+',
    'box_top_tee' => '+',
    'box_bottom_tee' => '+',
    'box_left_tee' => '+',
    'box_right_tee' => '+',
    'legend_vertical' => 'up/down',
    'legend_horizontal' => 'left/right',
    'legend_separator' => '-',
    'note_info' => '*',
    'note_success' => '+',
    'note_warning' => '!',
    'note_error' => 'x',
  ];

  /**
   * Active symbol set (resolved from unicode setting).
   *
   * @var array<string, string>
   */
  protected array $cfgSymbols;

  /**
   * ANSI color escape sequences.
   *
   * @var array<string, string>
   */
  protected array $cfgColors = [
    'reset' => "\033[0m",
    'dim' => "\033[2m",
    'dim_italic' => "\033[2;3m",
    'cyan' => "\033[36m",
    'green' => "\033[32m",
    'red' => "\033[31m",
    'gray' => "\033[90m",
    'bold' => "\033[1m",
    'white' => "\033[37m",
    'yellow' => "\033[33m",
    'blue' => "\033[34m",
    'italic' => "\033[3m",
    'underline' => "\033[4m",
    'note_info' => "\033[34m",
    'note_success' => "\033[32m",
    'note_warning' => "\033[33m",
    'note_error' => "\033[31m",
    'input_default' => "\033[2m",
    'input_cursor' => "\033[36;7m",
  ];

  /**
   * Default ANSI color escape sequences (used to restore after suppression).
   *
   * @var array<string, string>
   */
  protected array $cfgColorsDefault;

  /**
   * Spacing strings for indentation.
   *
   * @var array<string, string>
   */
  protected array $cfgSpacing = [
    'indent' => '  ',
    'hint_indent' => '    ',
    'hint_cont' => '      ',
  ];

  /**
   * UI labels.
   *
   * @var array<string, string>
   */
  protected array $cfgLabels = [
    'yes' => 'Yes',
    'no' => 'No',
    'cancelled' => '(cancelled)',
    'none' => 'None',
    'separator' => '/',
    'more' => 'more',
    'required' => 'Required.',
    'done' => 'Done',
    'failed' => 'Failed',
    'line' => 'line',
    'lines' => 'lines',
    'step_total' => '(%d/%d)',
    'legend_move' => 'move',
    'legend_toggle' => 'toggle',
    'legend_enter' => 'enter confirm',
    'legend_space' => 'space toggle',
    'legend_type' => 'type to filter',
    'legend_yes_no' => 'y/n choose',
    'legend_any_key' => 'any key continue',
    'legend_continue' => 'enter continue',
    'legend_back' => 'back',
  ];

  /**
   * Whether to use unicode symbols (NULL = auto-detect).
   */
  protected ?bool $cfgUseUnicode = NULL;

  /**
   * Whether to emit ANSI color codes (NULL = auto-detect).
   */
  protected ?bool $cfgUseAnsi = NULL;

  /**
   * Environment variable prefix for auto-discovery.
   */
  protected string $cfgEnvPrefix = 'PROMPTY_';

  /**
   * Values treated as TRUE when coercing a discovered value.
   *
   * @var list<string>
   */
  protected array $cfgTruthy = ['1', 'true', 'yes'];

  /**
   * Values treated as FALSE when coercing a discovered value.
   *
   * @var list<string>
   */
  protected array $cfgFalsy = ['0', 'false', 'no'];

  /**
   * Where rendered output is written (NULL = echo).
   *
   * @var resource|\Closure|null
   */
  protected $cfgOutput;

  /**
   * Whether widgets read input, or answer from their default.
   */
  protected bool $cfgIsInteractive = TRUE;

  /**
   * Options or suggestions a widget draws at once (0 = all).
   *
   * Applies to select, multiselect and suggest.
   */
  protected int $cfgScroll = 0;

  /**
   * Terminal columns that rendered lines wrap to (0 = detect).
   */
  protected int $cfgWidth = 0;

  /**
   * Whether an active widget draws the keys it accepts under it.
   */
  protected bool $cfgShowLegend = FALSE;

  /**
   * The key that steps back to the previous step in a flow ('' = none).
   */
  protected string $cfgBackKey = 'ctrl-u';

  /**
   * Terminal columns fixed for the frame being rendered.
   *
   * Cleared by printLines(), so the next frame takes the detected width again.
   */
  protected ?int $columns = NULL;

  /**
   * Terminal columns last detected, reused for COLUMNS_REFRESH seconds.
   */
  protected ?int $detectedColumns = NULL;

  /**
   * The time $detectedColumns was detected, in seconds.
   */
  protected float $columnsMeasuredAt = 0.0;

  /**
   * Exceptions whose failure has been drawn before they were thrown.
   *
   * @var \WeakMap<\Throwable, true>
   */
  protected \WeakMap $drawnFailures;

  /**
   * Constructs a Prompty instance.
   */
  protected function __construct() {
    $this->drawnFailures = new \WeakMap();

    if ($this->cfgUseUnicode === NULL) {
      $lang = getenv('LANG') ?: getenv('LC_ALL') ?: getenv('LC_CTYPE') ?: setlocale(LC_CTYPE, '0') ?: '';
      $this->cfgUseUnicode = stripos($lang, 'utf') !== FALSE;
    }

    $this->cfgColorsDefault = $this->cfgColors;

    if ($this->cfgUseAnsi === NULL) {
      $no_color = getenv('NO_COLOR');
      $this->cfgUseAnsi = ($no_color !== FALSE && $no_color !== '') || getenv('TERM') === 'dumb' ? FALSE : TRUE;
    }

    $this->resolveDisplay();
  }

  /**
   * Returns the singleton instance, creating it on first call.
   */
  protected static function instance(): static {
    if (!static::$instance instanceof self) {
      // @phpstan-ignore new.static
      static::$instance = new static();
    }

    return static::$instance;
  }

  /**
   * Resolves the symbol and color sets from the unicode and ANSI settings.
   */
  protected function resolveDisplay(): void {
    $this->cfgSymbols = $this->cfgUseUnicode ? $this->cfgSymbolsUnicode : $this->cfgSymbolsAscii;
    $this->cfgColors = $this->cfgUseAnsi ? $this->cfgColorsDefault : array_fill_keys(array_keys($this->cfgColorsDefault), '');
  }

  /**
   * Captures the configuration a flow can override.
   *
   * @return PromptyConfig
   *   The values in force, keyed as configure() names them.
   */
  protected function snapshotConfig(): array {
    return [
      'symbols_unicode' => $this->cfgSymbolsUnicode,
      'symbols_ascii' => $this->cfgSymbolsAscii,
      'colors' => $this->cfgColorsDefault,
      'spacing' => $this->cfgSpacing,
      'labels' => $this->cfgLabels,
      'unicode' => $this->cfgUseUnicode,
      'ansi' => $this->cfgUseAnsi,
      'env_prefix' => $this->cfgEnvPrefix,
      'truthy' => $this->cfgTruthy,
      'falsy' => $this->cfgFalsy,
      'output' => $this->cfgOutput,
      'interactive' => $this->cfgIsInteractive,
      'scroll' => $this->cfgScroll,
      'width' => $this->cfgWidth,
      'legend' => $this->cfgShowLegend,
      'back_key' => $this->cfgBackKey,
    ];
  }

  /**
   * Puts a captured configuration back in force.
   *
   * @param PromptyConfig $snapshot
   *   A snapshot from snapshotConfig().
   */
  protected function restoreConfig(array $snapshot): void {
    $this->cfgSymbolsUnicode = $snapshot['symbols_unicode'];
    $this->cfgSymbolsAscii = $snapshot['symbols_ascii'];
    $this->cfgColorsDefault = $snapshot['colors'];
    $this->cfgSpacing = $snapshot['spacing'];
    $this->cfgLabels = $snapshot['labels'];
    $this->cfgUseUnicode = $snapshot['unicode'];
    $this->cfgUseAnsi = $snapshot['ansi'];
    $this->cfgEnvPrefix = $snapshot['env_prefix'];
    $this->cfgTruthy = $snapshot['truthy'];
    $this->cfgFalsy = $snapshot['falsy'];
    $this->cfgOutput = $snapshot['output'];
    $this->cfgIsInteractive = $snapshot['interactive'];
    $this->cfgScroll = $snapshot['scroll'];
    $this->cfgWidth = $snapshot['width'];
    $this->cfgShowLegend = $snapshot['legend'];
    $this->cfgBackKey = $snapshot['back_key'];
    $this->resolveDisplay();
  }

  /**
   * Configure the singleton instance.
   *
   * Creates the singleton if it does not exist yet. The settings apply to every
   * widget and flow that runs afterwards.
   *
   * @param array<string, string>|null $symbols_unicode
   *   Partial unicode symbol overrides.
   * @param array<string, string>|null $symbols_ascii
   *   Partial ASCII symbol overrides.
   * @param array<string, string>|null $colors
   *   Partial ANSI color overrides.
   * @param array<string, string>|null $spacing
   *   Partial spacing overrides.
   * @param array<string, string>|null $labels
   *   Partial label overrides.
   * @param bool|null $unicode
   *   Force unicode (TRUE) or ASCII (FALSE). NULL keeps the current setting,
   *   which is auto-detected until set.
   * @param bool|null $ansi
   *   Force ANSI colors (TRUE) or suppress them (FALSE). NULL keeps the
   *   current setting, which is auto-detected until set.
   * @param string|null $env_prefix
   *   Environment variable prefix.
   * @param list<string>|null $truthy
   *   Values treated as TRUE.
   * @param list<string>|null $falsy
   *   Values treated as FALSE.
   * @param mixed $output
   *   Where rendered output is written: a writable stream resource, or a
   *   callable that receives each chunk as a string. NULL keeps the current
   *   target, which is echo until set.
   * @param bool|string|null $interactive
   *   Read input (TRUE), or answer every widget without reading it (FALSE).
   *   'auto' reads input only when STDIN is a terminal, decided when this is
   *   called. NULL keeps the current setting, which is TRUE until set.
   * @param int|null $scroll
   *   Options a select or multiselect, or suggestions a suggest, draws at
   *   once. 0 draws every one.
   * @param int|null $width
   *   Terminal columns that rendered lines wrap to. 0 detects the width from
   *   the terminal, falling back to 80.
   * @param bool|null $legend
   *   Draw the keys each widget accepts under it while it waits for input
   *   (TRUE), or leave them out (FALSE). NULL keeps the current setting, which
   *   is FALSE until set.
   * @param string|null $back_key
   *   The key that steps back to the previous step in a flow, from 'ctrl-a'
   *   to 'ctrl-z'. '' turns stepping back off. NULL keeps the current key,
   *   which is 'ctrl-u' until set.
   *
   * @throws \InvalidArgumentException
   *   When a map holds an unknown key, a list is empty or holds a blank value,
   *   $output is not a writable stream or a callable, $interactive is a
   *   string other than 'auto', $scroll or $width is negative, $back_key
   *   is not a Ctrl key free for stepping back, or the 'step_total' label is
   *   a format sprintf() cannot fill with the step number and the total.
   */
  public static function configure(
    ?array $symbols_unicode = NULL,
    ?array $symbols_ascii = NULL,
    ?array $colors = NULL,
    ?array $spacing = NULL,
    ?array $labels = NULL,
    ?bool $unicode = NULL,
    ?bool $ansi = NULL,
    ?string $env_prefix = NULL,
    ?array $truthy = NULL,
    ?array $falsy = NULL,
    mixed $output = NULL,
    bool|string|null $interactive = NULL,
    ?int $scroll = NULL,
    ?int $width = NULL,
    ?bool $legend = NULL,
    ?string $back_key = NULL,
  ): void {
    $p = static::instance();

    // Validate every argument before applying any, so a rejected call leaves
    // the configuration unchanged.
    if ($symbols_unicode !== NULL) {
      $p->assertConfigKeys('symbols_unicode', $symbols_unicode, $p->cfgSymbolsUnicode);
    }

    if ($symbols_ascii !== NULL) {
      $p->assertConfigKeys('symbols_ascii', $symbols_ascii, $p->cfgSymbolsAscii);
    }

    if ($colors !== NULL) {
      $p->assertConfigKeys('colors', $colors, $p->cfgColorsDefault);
    }

    if ($spacing !== NULL) {
      $p->assertConfigKeys('spacing', $spacing, $p->cfgSpacing);
    }

    if ($labels !== NULL) {
      $p->assertConfigKeys('labels', $labels, $p->cfgLabels);

      if (isset($labels['step_total'])) {
        $p->assertStepTotalFormat($labels['step_total']);
      }
    }

    if ($truthy !== NULL) {
      $p->assertConfigList('truthy', $truthy);
    }

    if ($falsy !== NULL) {
      $p->assertConfigList('falsy', $falsy);
    }

    $output_target = $output !== NULL ? $p->resolveOutputTarget($output) : NULL;

    if (is_string($interactive) && $interactive !== 'auto') {
      throw new \InvalidArgumentException(sprintf('Interactive "%s" for "interactive" is not valid. Use TRUE to read input, FALSE to answer without reading it, or "auto" to read input only when STDIN is a terminal.', $interactive));
    }

    if ($scroll !== NULL) {
      $p->assertScroll($scroll, 'scroll');
    }

    if ($width !== NULL && $width < 0) {
      throw new \InvalidArgumentException(sprintf('Width %d for "width" is not valid. Use 0 to detect the terminal width, or the number of columns to wrap to.', $width));
    }

    if ($back_key !== NULL) {
      $p->assertBackKey($back_key);
    }

    if ($symbols_unicode !== NULL) {
      $p->cfgSymbolsUnicode = array_replace($p->cfgSymbolsUnicode, $symbols_unicode);
    }

    if ($symbols_ascii !== NULL) {
      $p->cfgSymbolsAscii = array_replace($p->cfgSymbolsAscii, $symbols_ascii);
    }

    if ($colors !== NULL) {
      $p->cfgColorsDefault = array_replace($p->cfgColorsDefault, $colors);
      $p->cfgColors = array_replace($p->cfgColors, $colors);
    }

    if ($spacing !== NULL) {
      $p->cfgSpacing = array_replace($p->cfgSpacing, $spacing);
    }

    if ($labels !== NULL) {
      $p->cfgLabels = array_replace($p->cfgLabels, $labels);
    }

    if ($unicode !== NULL) {
      $p->cfgUseUnicode = $unicode;
    }

    if ($ansi !== NULL) {
      $p->cfgUseAnsi = $ansi;
    }

    if ($env_prefix !== NULL) {
      $p->cfgEnvPrefix = $env_prefix;
    }

    if ($truthy !== NULL) {
      $p->cfgTruthy = $truthy;
    }

    if ($falsy !== NULL) {
      $p->cfgFalsy = $falsy;
    }

    if ($output_target !== NULL) {
      $p->cfgOutput = $output_target;
    }

    if ($interactive !== NULL) {
      $p->cfgIsInteractive = is_string($interactive) ? $p->isInputTerminal() : $interactive;
    }

    if ($scroll !== NULL) {
      $p->cfgScroll = $scroll;
    }

    if ($width !== NULL) {
      $p->cfgWidth = $width;
    }

    if ($legend !== NULL) {
      $p->cfgShowLegend = $legend;
    }

    if ($back_key !== NULL) {
      $p->cfgBackKey = $back_key;
    }

    $p->resolveDisplay();
  }

  /**
   * Get the resolved configuration array.
   *
   * @return array<string, mixed>
   *   The resolved configuration.
   */
  public static function config(): array {
    $p = static::instance();

    return [
      'symbols_unicode' => $p->cfgSymbolsUnicode,
      'symbols_ascii' => $p->cfgSymbolsAscii,
      'symbols' => $p->cfgSymbols,
      'colors' => $p->cfgColors,
      'spacing' => $p->cfgSpacing,
      'labels' => $p->cfgLabels,
      'unicode' => $p->cfgUseUnicode,
      'ansi' => $p->cfgUseAnsi,
      'env_prefix' => $p->cfgEnvPrefix,
      'truthy' => $p->cfgTruthy,
      'falsy' => $p->cfgFalsy,
      'output' => $p->cfgOutput,
      'interactive' => $p->cfgIsInteractive,
      'scroll' => $p->cfgScroll,
      'width' => $p->cfgWidth,
      'legend' => $p->cfgShowLegend,
      'back_key' => $p->cfgBackKey,
    ];
  }

  /**
   * Get the collected results from the last flow.
   *
   * @return PromptyAnswers
   *   The collected results, with NULL for a skipped step.
   */
  public static function results(): array {
    return static::instance()->results;
  }

  /**
   * Checks whether Prompty drew an exception's failure before throwing it.
   *
   * A rejected discovered or default answer and a task's failed action are
   * drawn, so the caller has nothing left to print for them.
   *
   * @param \Throwable $throwable
   *   The exception a widget, a task or a flow threw.
   *
   * @return bool
   *   TRUE when the failure is already on screen.
   */
  public static function isDrawn(\Throwable $throwable): bool {
    return isset(static::instance()->drawnFailures[$throwable]);
  }

  /**
   * Get the library version.
   *
   * Returns 'development' when the __PROMPTY_VERSION__ token has not been
   * replaced, as in a copy run from source.
   *
   * @return string
   *   The version string.
   */
  public static function version(): string {
    return str_starts_with(static::VERSION, '__') ? 'development' : static::VERSION;
  }

  /**
   * Checks whether this build holds a module.
   *
   * @param string $module
   *   The module name, such as 'tasks'.
   *
   * @return bool
   *   TRUE when the build holds the module, FALSE when it leaves it out or no
   *   module has that name.
   */
  public static function has(string $module): bool {
    return in_array($module, Prompty::MODULES, TRUE);
  }

  /**
   * Rejects a call to a method this build does not hold.
   *
   * @param string $name
   *   The method name.
   * @param array<int|string, mixed> $arguments
   *   The arguments.
   *
   * @throws \BadMethodCallException
   *   When the method is in a module the build leaves out.
   * @throws \Error
   *   When no module has the method.
   */
  public static function __callStatic(string $name, array $arguments): never {
    // PHP matches method names without case.
    $module = static::METHOD_MODULES[strtolower($name)] ?? NULL;

    if ($module === NULL) {
      throw new \Error(sprintf('Call to undefined method Prompty::%s().', $name));
    }

    throw new \BadMethodCallException(sprintf('Prompty::%s() is in the "%s" module, which this build leaves out. To add it, embed again with --with=%2$s and any module it needs, or use the full Prompty.php.', $name, $module));
  }

  /**
   * Prints an informational, success, warning or error message.
   *
   * The type's symbol takes the place of the bar on the first line, and the
   * message is drawn in the type's colour.
   *
   * @param string $message
   *   The message. A newline starts another line, and SGR styling is kept.
   * @param string $type
   *   One of 'info', 'success', 'warning' or 'error'.
   *
   * @throws \InvalidArgumentException
   *   When the type is not one of the 4 types.
   */
  public static function note(string $message, string $type = 'info'): void {
    $p = static::instance();
    $p->assertNoteType($type);
    $p->printLines($p->renderNote($message, $type));
  }

  /**
   * Prints an intro banner.
   */
  public static function intro(string $message): void {
    $p = static::instance();
    $p->printLines($p->renderIntro($message));
  }

  /**
   * Prints an outro banner.
   */
  public static function outro(string $message): void {
    $p = static::instance();
    $p->printLines($p->renderOutro($message, !$p->hasDrawn));
  }

  /**
   * Prints an array of lines and returns the line count.
   *
   * @param array<int, string> $lines
   *   Lines to print.
   *
   * @return int
   *   The number of lines printed.
   */
  public static function output(array $lines): int {
    static::instance()->printLines($lines);

    return count($lines);
  }

  /**
   * Styles text with configured color names.
   *
   * Each line is wrapped in the codes and a reset of its own, and an empty
   * line stays empty. Inside a line, a sequence that switches an attribute
   * off is followed by the codes again, so a nested style ends without
   * ending this one. With ANSI off, the text is returned unchanged.
   *
   * @param string $text
   *   The text to style. It may span several lines.
   * @param string ...$styles
   *   Names from the 'colors' configuration, such as 'bold' or 'green'.
   *
   * @return string
   *   The styled text.
   *
   * @throws \InvalidArgumentException
   *   When a name is 'reset' or not a key of the 'colors' configuration.
   */
  public static function style(string $text, string ...$styles): string {
    $p = static::instance();
    $codes = '';

    foreach ($styles as $style) {
      if ($style === 'reset' || !array_key_exists($style, $p->cfgColors)) {
        $available = array_diff(array_keys($p->cfgColors), ['reset']);

        throw new \InvalidArgumentException(sprintf('Style "%s" is not valid. Available styles: %s.', $style, implode(', ', $available)));
      }

      $codes .= $p->cfgColors[$style];
    }

    if ($codes === '') {
      return $text;
    }

    $lines = array_map(function (string $line) use ($p, $codes): string {
      if ($line === '') {
        return '';
      }

      $line = preg_replace_callback('/\033\[[0-9;:]*m/', fn(array $match): string => $match[0] . ($p->switchesOff($match[0]) ? $codes : ''), $line) ?? $line;

      return $codes . $line . $p->cfgColors['reset'];
    }, explode("\n", $text));

    return implode("\n", $lines);
  }

  /**
   * Removes ANSI escape sequences from text.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return string
   *   The text without its escape sequences.
   */
  public static function strip(string $text): string {
    return static::instance()->stripAnsi($text);
  }

  /**
   * Measures the columns a terminal uses to draw text.
   *
   * This is the measure Prompty lays out and wraps its own lines with.
   *
   * @param string $text
   *   Text that may hold escape sequences. It may span several lines.
   *
   * @return int
   *   The width of the widest line. Escape sequences count as 0 and a wide
   *   character as 2.
   */
  public static function width(string $text): int {
    $p = static::instance();

    return max(array_map($p->displayWidth(...), explode("\n", $text)));
  }

  /**
   * Returns the terminal width Prompty wraps its lines to.
   *
   * @return int
   *   The configured 'width', a positive COLUMNS environment variable, the
   *   width 'stty size' reports, or 80, in that order.
   */
  public static function terminalWidth(): int {
    $p = static::instance();

    // Reading the frame width would fix it until the next frame is printed.
    return $p->cfgWidth > 0 ? $p->cfgWidth : $p->detectedColumns();
  }

  /**
   * Rejects configuration keys outside the set the default declares.
   *
   * @param string $parameter
   *   The configure() parameter that supplied the values.
   * @param array<string, string> $values
   *   The supplied overrides.
   * @param array<string, string> $declared
   *   The defaults, whose keys are the valid set.
   *
   * @throws \InvalidArgumentException
   *   When a key is not part of the declared set.
   */
  protected function assertConfigKeys(string $parameter, array $values, array $declared): void {
    foreach (array_keys($values) as $key) {
      if (!array_key_exists($key, $declared)) {
        throw new \InvalidArgumentException(sprintf('Configuration key "%s" for "%s" is not valid. Available keys: %s.', $key, $parameter, implode(', ', array_keys($declared))));
      }
    }
  }

  /**
   * Rejects a configuration list that holds nothing usable.
   *
   * @param string $parameter
   *   The configure() parameter that supplied the values.
   * @param list<string> $values
   *   The supplied values.
   *
   * @throws \InvalidArgumentException
   *   When the list is empty or holds a blank value.
   */
  protected function assertConfigList(string $parameter, array $values): void {
    if ($values === []) {
      throw new \InvalidArgumentException(sprintf('No values declared for "%s". Provide at least one value.', $parameter));
    }

    foreach ($values as $value) {
      // Values are matched after trimming, so a blank entry would match an
      // empty discovered value, which the widget otherwise rejects.
      if (trim($value) === '') {
        throw new \InvalidArgumentException(sprintf('Blank value declared for "%s". Every value must hold a non-space character.', $parameter));
      }
    }
  }

  /**
   * Rejects a step total format that sprintf() cannot fill.
   *
   * @param string $format
   *   The format, which receives the step number and then the total.
   *
   * @throws \InvalidArgumentException
   *   When the format needs more than 2 arguments or holds an unknown
   *   conversion.
   */
  protected function assertStepTotalFormat(string $format): void {
    try {
      sprintf($format, 1, 1);
    }
    catch (\ValueError | \ArgumentCountError $error) {
      throw new \InvalidArgumentException(sprintf('Format "%s" for the "step_total" label is not valid (%s). Use a format that takes the step number and the total, such as "(%%d/%%d)".', $format, $error->getMessage()), 0, $error);
    }
  }

  /**
   * Rejects a back key that cannot be told apart from other keys.
   *
   * @param string $back_key
   *   The key name to check.
   *
   * @throws \InvalidArgumentException
   *   When $back_key is neither '' nor a Ctrl key that readKey() names as
   *   itself.
   */
  protected function assertBackKey(string $back_key): void {
    if ($back_key === '') {
      return;
    }

    if (preg_match('/^ctrl-[a-z]$/', $back_key) !== 1 || in_array($back_key, static::RESERVED_CTRL_KEYS, TRUE)) {
      throw new \InvalidArgumentException(sprintf('Back key "%s" for "back_key" is not valid. Use a Ctrl key from "ctrl-a" to "ctrl-z" other than "ctrl-c", "ctrl-h", "ctrl-i", "ctrl-j" and "ctrl-m", or "" to turn stepping back off.', $back_key));
    }
  }

  /**
   * Rejects a note type that has no symbol and colour.
   *
   * @param string $type
   *   The note type to check.
   *
   * @throws \InvalidArgumentException
   *   When the type is not one of NOTE_TYPES.
   */
  protected function assertNoteType(string $type): void {
    if (!in_array($type, static::NOTE_TYPES, TRUE)) {
      throw new \InvalidArgumentException(sprintf('Note type "%s" is not valid. Use 1 of: %s.', $type, implode(', ', static::NOTE_TYPES)));
    }
  }

  /**
   * Rejects a scroll size that cannot be drawn.
   *
   * @param int $scroll
   *   The supplied scroll size.
   * @param string $subject
   *   The widget label, or the configure() parameter that supplied the size.
   *
   * @throws \InvalidArgumentException
   *   When the size is negative.
   */
  protected function assertScroll(int $scroll, string $subject): void {
    if ($scroll < 0) {
      throw new \InvalidArgumentException($this->printable(sprintf('Scroll size %d for "%s" is not valid. Use 0 to show every option, or the number of options to show at once.', $scroll, $subject)));
    }
  }

  /**
   * Validates an output target and returns it in the form write() uses.
   *
   * @param mixed $output
   *   The supplied target.
   *
   * @return resource|\Closure
   *   The stream as given, or the callable as a closure.
   *
   * @throws \InvalidArgumentException
   *   When the target is neither a callable nor an open, writable stream.
   */
  protected function resolveOutputTarget(mixed $output) {
    if (is_callable($output)) {
      return $output(...);
    }

    if (!is_resource($output) || get_resource_type($output) !== 'stream') {
      throw new \InvalidArgumentException(sprintf('Output target of type "%s" for "output" is not valid. Provide a writable stream or a callable that receives each chunk.', get_debug_type($output)));
    }

    $mode = stream_get_meta_data($output)['mode'];

    if (strpbrk($mode, 'waxc+') === FALSE) {
      throw new \InvalidArgumentException(sprintf('Output stream for "output" is opened in read-only mode "%s". Provide a writable stream.', $mode));
    }

    return $output;
  }

  /**
   * Checks whether widgets read their keystrokes from a terminal.
   *
   * @return bool
   *   TRUE when an input stream is injected or STDIN is a terminal.
   */
  protected function isInputTerminal(): bool {
    return $this->input !== NULL || stream_isatty(STDIN);
  }

  /**
   * Switches the terminal to unbuffered input without echo or signals.
   */
  protected function enterRawMode(): void {
    // @codeCoverageIgnoreStart
    // -isig delivers Ctrl+C to readKey() as a byte rather than as SIGINT,
    // which would end the process before the terminal is restored. -ixon and
    // -iexten deliver Ctrl+S, Ctrl+Q, Ctrl+V and Ctrl+O, which the terminal
    // driver otherwise consumes, so each can be the back key.
    shell_exec('stty -echo -icanon -isig -ixon -iexten min 1 time 0 2>' . static::NULL_DEVICE);
    // @codeCoverageIgnoreEnd
  }

  /**
   * Restores TTY settings to the previously saved state.
   */
  protected function restoreTty(string $prev): void {
    shell_exec('stty ' . $prev . ' 2>' . static::NULL_DEVICE);
  }

  /**
   * Shows the terminal cursor.
   */
  protected function showCursor(): void {
    $this->write("\033[?25h");
  }

  /**
   * Hides the terminal cursor.
   */
  protected function hideCursor(): void {
    $this->write("\033[?25l");
  }

  /**
   * Writes a chunk of rendered output to its target.
   *
   * @param string $chunk
   *   The bytes to write, escape sequences included.
   */
  protected function write(string $chunk): void {
    $target = $this->outputTarget();

    if ($this->captureWrite($chunk, $target)) {
      return;
    }

    if ($target instanceof \Closure) {
      $target($chunk);

      return;
    }

    if ($target !== NULL) {
      fwrite($target, $chunk);

      return;
    }

    echo $chunk;
  }

  /**
   * Throws an exception whose failure has been drawn, marking it for isDrawn().
   *
   * @param \Throwable $throwable
   *   The exception.
   *
   * @throws \Throwable
   *   Always.
   */
  protected function throwDrawn(\Throwable $throwable): never {
    $this->drawnFailures[$throwable] = TRUE;

    throw $throwable;
  }

  /**
   * Prints an array of lines to the output target and returns the row count.
   *
   * @param array<int, string> $lines
   *   Lines to print.
   *
   * @return int
   *   The number of terminal rows the lines occupy. A line wider than the
   *   terminal occupies 1 row per terminal width.
   */
  protected function printLines(array $lines): int {
    // A replayed step is already on screen.
    if ($this->isReplaying()) {
      return 0;
    }

    $this->write(implode(PHP_EOL, $lines) . PHP_EOL);

    $columns = $this->columns();
    $rows = 0;

    foreach ($lines as $line) {
      $rows += max(1, (int) ceil($this->displayWidth($line) / $columns));
    }

    $this->columns = NULL;

    if (!$this->isCapturedByStream()) {
      $this->rows += $rows;
    }

    return $rows;
  }

  /**
   * Clears previously printed rows and redraws with new content.
   *
   * @param int $prev_line_count
   *   The number of terminal rows previously printed to clear.
   * @param array<int, string> $lines
   *   Lines to redraw.
   *
   * @return int
   *   The number of terminal rows printed.
   */
  protected function redraw(int $prev_line_count, array $lines): int {
    $this->clearRows($prev_line_count);

    return $this->printLines($lines);
  }

  /**
   * Erases previously printed rows and leaves the cursor where they began.
   *
   * @param int $rows
   *   The number of terminal rows to erase.
   */
  protected function clearRows(int $rows): void {
    if ($rows <= 0) {
      return;
    }

    $this->write("\033[{$rows}A\r\033[J");

    if (!$this->isCapturedByStream()) {
      $this->rows -= $rows;
    }
  }

  /**
   * Wraps text in an ANSI color sequence.
   */
  protected function color(string $text, string $color): string {
    return isset($this->cfgColors[$color]) ? $this->cfgColors[$color] . $text . $this->cfgColors['reset'] : $text;
  }

  /**
   * Draws text in a base style and keeps the SGR sequences it carries.
   *
   * The text between SGR sequences is made printable. A kept sequence that
   * switches an attribute off is followed by the base style, so the base
   * resumes where the caller closed a run. With ANSI off, the SGR sequences
   * are removed as well.
   *
   * @param string $text
   *   Text supplied by the caller.
   * @param string $base
   *   The color the text is drawn in.
   *
   * @return string
   *   The text in the base style, closed with a reset.
   */
  protected function styled(string $text, string $base): string {
    $parts = preg_split('/(\033\[[0-9;:]*m)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
    $styled = '';

    foreach ($parts as $index => $part) {
      if ($index % 2 === 0) {
        $styled .= $this->printable($part);

        continue;
      }

      if (!$this->cfgUseAnsi) {
        continue;
      }

      $styled .= $part;

      if ($this->switchesOff($part)) {
        $styled .= $this->cfgColors[$base] ?? '';
      }
    }

    return $this->color($styled, $base);
  }

  /**
   * Checks whether an SGR sequence switches an attribute off.
   *
   * Parameter 0 (or none), 21-29, 39 and 49 switch an attribute off. The
   * arguments of an extended colour (38, 48 or 58 followed by ';5;n' or
   * ';2;r;g;b') are colour values, so they are skipped.
   *
   * @param string $sequence
   *   An SGR sequence, from the escape byte to the final 'm'.
   *
   * @return bool
   *   TRUE when any parameter of the sequence switches an attribute off.
   */
  protected function switchesOff(string $sequence): bool {
    $params = explode(';', substr($sequence, 2, -1));
    $count = count($params);

    for ($i = 0; $i < $count; $i++) {
      if (in_array($params[$i], ['38', '48', '58'], TRUE)) {
        $i += match ($params[$i + 1] ?? '') {
          '5' => 2,
          '2' => 4,
          default => 0,
        };

        continue;
      }

      if (preg_match('/^(?:0*|2[0-9]|39|49)$/', $params[$i]) === 1) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Neutralizes control characters that would break a rendered line.
   *
   * A newline or tab becomes a space, so text stays on the line the tree drew
   * for it. Escape sequences and the remaining control characters are removed,
   * since a terminal acts on them rather than showing them.
   *
   * @param string $text
   *   Text supplied by the caller or discovered from the environment.
   *
   * @return string
   *   Text safe to compose into a rendered line.
   */
  protected function printable(string $text): string {
    $text = preg_replace(static::ESCAPE_PATTERN, '', $text) ?? $text;
    $text = preg_replace('/[\t\n\x0b\x0c\r]+/', ' ', $text) ?? $text;
    $text = preg_replace('/[\x00-\x1f\x7f]/', '', $text) ?? $text;

    // C1 controls are 0xC2 followed by 0x80-0x9F. 0xC2 is never a
    // continuation byte, so the pair is matched by byte and text that is not
    // valid UTF-8 is filtered too.
    if (preg_match('/\xC2[\x80-\x9F]/', $text) === 1) {
      // A removal can join 2 bytes into a new pair, so each byte is checked
      // against the last byte kept rather than rescanning the text.
      $kept = $text;
      $length = 0;

      for ($i = 0, $count = strlen($text); $i < $count; $i++) {
        $byte = ord($text[$i]);

        if ($length > 0 && $byte >= 0x80 && $byte <= 0x9F && $kept[$length - 1] === "\xC2") {
          $length--;

          continue;
        }

        $kept[$length++] = $text[$i];
      }

      $text = substr($kept, 0, $length);
    }

    // A terminal in an 8-bit mode reads a single byte 0x80-0x9F as a C1
    // control. No 0xC2 byte precedes one here, so removing it forms no pair.
    if (preg_match('//u', $text) !== 1) {
      $text = preg_replace(static::LONE_C1_PATTERN, '$1', $text) ?? $text;
    }

    return $text;
  }

  /**
   * Removes escape sequences, such as colors, cursor moves and window titles.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return string
   *   The text without its escape sequences.
   */
  protected function stripAnsi(string $text): string {
    return preg_replace(static::ESCAPE_PATTERN, '', $text) ?? $text;
  }

  /**
   * Returns the terminal columns that rendered lines wrap to.
   *
   * Takes the configured width, then a positive COLUMNS environment
   * variable, then the width 'stty size' reports, then DEFAULT_COLUMNS.
   * A detected width is kept until printLines() clears it.
   */
  protected function columns(): int {
    if ($this->cfgWidth > 0) {
      return $this->cfgWidth;
    }

    return $this->columns ??= $this->detectedColumns();
  }

  /**
   * Returns the detected terminal width, measuring it again once it expires.
   *
   * @return int
   *   The width measureColumns() returned within the last COLUMNS_REFRESH
   *   seconds.
   */
  protected function detectedColumns(): int {
    if ($this->detectedColumns === NULL || microtime(TRUE) - $this->columnsMeasuredAt >= static::COLUMNS_REFRESH) {
      $this->detectedColumns = $this->measureColumns();
      $this->columnsMeasuredAt = microtime(TRUE);
    }

    return $this->detectedColumns;
  }

  /**
   * Measures the terminal width from the environment or the terminal.
   *
   * @return int
   *   A positive COLUMNS environment variable, then the width 'stty size'
   *   reports, then DEFAULT_COLUMNS.
   */
  protected function measureColumns(): int {
    $env = trim((string) getenv('COLUMNS'));

    if (preg_match('/^[1-9]\d*$/', $env) === 1) {
      return (int) $env;
    }

    // 'stty size' reads the terminal on stdin, so it fails without one.
    if (PHP_OS_FAMILY === 'Windows' || !stream_isatty(STDIN)) {
      return static::DEFAULT_COLUMNS;
    }

    // @codeCoverageIgnoreStart
    // 'stty size' prints "<rows> <columns>". A pseudo-terminal that was never
    // sized reports 0 columns.
    $size = trim((string) shell_exec('stty size 2>' . static::NULL_DEVICE));

    return preg_match('/^\d+ ([1-9]\d*)$/', $size, $matches) === 1 ? (int) $matches[1] : static::DEFAULT_COLUMNS;
    // @codeCoverageIgnoreEnd
  }

  /**
   * Measures the columns a terminal uses to draw text.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return int
   *   The width in columns. Escape sequences count as 0, a wide character
   *   as 2. Text that is not valid UTF-8 counts 1 column per byte.
   */
  protected function displayWidth(string $text): int {
    return array_sum(array_map($this->clusterWidth(...), $this->clusters($this->stripAnsi($text))));
  }

  /**
   * Splits text into grapheme clusters.
   *
   * @param string $text
   *   Text without escape sequences.
   *
   * @return list<string>
   *   The clusters in order. Text that is not valid UTF-8 splits into bytes.
   */
  protected function clusters(string $text): array {
    if (preg_match_all('/./su', $text, $matches) === FALSE) {
      return str_split($text);
    }

    $clusters = [];

    foreach ($matches[0] as $char) {
      $last = array_key_last($clusters);

      if ($last !== NULL && $this->joinsCluster($clusters[$last], $char)) {
        $clusters[$last] .= $char;

        continue;
      }

      $clusters[] = $char;
    }

    return $clusters;
  }

  /**
   * Returns the first grapheme cluster of text.
   *
   * @param string $text
   *   Text without escape sequences.
   *
   * @return string
   *   The first cluster, the first byte of text that is not valid UTF-8, or
   *   '' for empty text.
   */
  protected function firstCluster(string $text): string {
    return $this->clusters($text)[0] ?? '';
  }

  /**
   * Returns the last grapheme cluster of text.
   *
   * @param string $text
   *   Text without escape sequences.
   *
   * @return string
   *   The last cluster, the last byte of text that is not valid UTF-8, or ''
   *   for empty text.
   */
  protected function lastCluster(string $text): string {
    $clusters = $this->clusters($text);

    return $clusters === [] ? '' : $clusters[count($clusters) - 1];
  }

  /**
   * Checks whether a character continues the cluster before it.
   *
   * Grapheme clusters are formed here rather than with \X, because PCRE2
   * releases before 10.43 join adjacent pictographic characters such as '◼◻'.
   *
   * @param string $cluster
   *   The cluster so far.
   * @param string $char
   *   The next character.
   *
   * @return bool
   *   TRUE for a combining mark, a joiner, a variation selector or a skin
   *   tone, for any character after a zero-width joiner, and for the second
   *   regional indicator of a flag.
   */
  protected function joinsCluster(string $cluster, string $char): bool {
    if (str_ends_with($cluster, "\u{200D}") || preg_match('/^[\p{Mn}\p{Me}\x{200D}\x{FE00}-\x{FE0F}\x{1F3FB}-\x{1F3FF}]$/u', $char) === 1) {
      return TRUE;
    }

    return preg_match('/^[\x{1F1E6}-\x{1F1FF}]$/u', $cluster) === 1 && preg_match('/^[\x{1F1E6}-\x{1F1FF}]$/u', $char) === 1;
  }

  /**
   * Measures the columns a terminal uses to draw 1 grapheme cluster.
   *
   * @param string $cluster
   *   A grapheme cluster, or a single byte of text that is not valid UTF-8.
   *
   * @return int
   *   2 for a cluster holding a wide character, 0 for a cluster of combining
   *   marks and format characters alone, otherwise 1.
   */
  protected function clusterWidth(string $cluster): int {
    if (preg_match(static::WIDE_PATTERN, $cluster) === 1) {
      return 2;
    }

    return preg_match('/^[\p{Mn}\p{Me}\p{Cf}]+$/u', $cluster) === 1 ? 0 : 1;
  }

  /**
   * Wraps styled content to the terminal width after a gutter.
   *
   * Content breaks at spaces, and the spaces at a break are dropped. A word
   * wider than a row breaks at the row's width. A style open at a break is
   * reset at the end of the row and reopened after the continuation gutter,
   * so the gutter keeps its own style.
   *
   * @param string $gutter
   *   The tree prefix drawn before the first row.
   * @param string $content
   *   The text to wrap, with any color sequences.
   * @param string $continuation
   *   The tree prefix drawn before every further row.
   *
   * @return list<string>
   *   The rows. Content that fits, or a gutter that leaves no room, gives 1
   *   row holding the gutter and the content unchanged.
   */
  protected function wrap(string $gutter, string $content, string $continuation): array {
    $columns = $this->columns();

    return $this->wrapWithin($gutter, $content, $continuation, $columns - $this->displayWidth($gutter), $columns - $this->displayWidth($continuation));
  }

  /**
   * Wraps a line of styled text so its further rows keep its leading spaces.
   *
   * The leading spaces are dropped from the further rows when they leave no
   * room for the widest character of the content.
   *
   * @param string $gutter
   *   The tree prefix drawn before the first row.
   * @param string $content
   *   The line to wrap, with any color sequences.
   * @param string $continuation
   *   The tree prefix drawn before every further row, ahead of the spaces.
   *
   * @return list<string>
   *   The rows, as wrap() returns them.
   */
  protected function wrapIndented(string $gutter, string $content, string $continuation): array {
    $indent = str_repeat(' ', strspn($this->stripAnsi($content), ' '));
    $room = preg_match(static::WIDE_PATTERN, $content) === 1 ? 2 : 1;
    $indent = $this->columns() - $this->displayWidth($continuation . $indent) >= $room ? $indent : '';

    return $this->wrap($gutter, $content, $continuation . $indent);
  }

  /**
   * Wraps styled content to given row widths after a gutter.
   *
   * Breaks and styles follow wrap().
   *
   * @param string $gutter
   *   The prefix drawn before the first row.
   * @param string $content
   *   The text to wrap, with any color sequences.
   * @param string $continuation
   *   The prefix drawn before every further row.
   * @param int $first
   *   Columns available for content on the first row.
   * @param int $rest
   *   Columns available for content on every further row.
   *
   * @return list<string>
   *   The rows. Content that fits, or a width below 1, gives 1 row holding
   *   the gutter and the content unchanged.
   */
  protected function wrapWithin(string $gutter, string $content, string $continuation, int $first, int $rest): array {
    if ($first < 1 || $rest < 1 || $this->displayWidth($content) <= $first) {
      return [$gutter . $content];
    }

    $runs = $this->wrapRuns($content);
    $row_of = $this->wrapRows($runs, $first, $rest);

    $rows = [];
    $row = $gutter;
    $current = 0;
    $active = '';
    $index = 0;

    foreach ($runs as $run) {
      foreach ($run['units'] as $unit) {
        $target = $row_of[$index++];

        if ($target === NULL) {
          continue;
        }

        while ($target > $current) {
          $rows[] = $active !== '' ? $row . $this->cfgColors['reset'] : $row;
          $row = $continuation . $active;
          $current++;
        }

        $row .= $unit['text'];

        if ($unit['kind'] === 'style') {
          $active = $unit['text'] === $this->cfgColors['reset'] || preg_match('/^\033\[0*m$/', $unit['text']) === 1 ? '' : $active . $unit['text'];
        }
      }
    }

    $rows[] = $row;

    return $rows;
  }

  /**
   * Splits styled content into alternating runs of spaces and words.
   *
   * A color sequence belongs to the run it sits in and has no width.
   *
   * @param string $content
   *   The text to split, with any color sequences.
   *
   * @return list<array{space: bool, width: int, units: list<array{text: string, kind: string, width: int}>}>
   *   The runs in order. A unit is a color sequence ('style'), a space
   *   ('space') or a grapheme cluster ('char').
   */
  protected function wrapRuns(string $content): array {
    // Text that is not valid UTF-8 fails the /u match and splits by byte.
    if (preg_match_all('/\033\[[0-9;:]*m| |./su', $content, $matches) === FALSE) {
      preg_match_all('/\033\[[0-9;:]*m| |./s', $content, $matches);
    }

    $units = [];

    foreach ($matches[0] as $text) {
      $kind = match (TRUE) {
        preg_match('/^\033\[[0-9;:]*m$/', $text) === 1 => 'style',
        $text === ' ' => 'space',
        default => 'char',
      };
      $previous = end($units);

      if ($kind === 'char' && $previous !== FALSE && $previous['kind'] === 'char' && $this->joinsCluster($previous['text'], $text)) {
        $text = $previous['text'] . $text;
        array_pop($units);
      }

      $width = $kind === 'char' ? $this->clusterWidth($text) : (int) ($kind === 'space');
      $units[] = ['text' => $text, 'kind' => $kind, 'width' => $width];
    }

    $runs = [];

    foreach ($units as $unit) {
      $last = array_key_last($runs);

      if ($last === NULL || ($unit['kind'] !== 'style' && $runs[$last]['space'] !== ($unit['kind'] === 'space'))) {
        $runs[] = ['space' => $unit['kind'] === 'space', 'width' => 0, 'units' => []];
        $last = array_key_last($runs);
      }

      $runs[$last]['units'][] = $unit;
      $runs[$last]['width'] += $unit['width'];
    }

    return $runs;
  }

  /**
   * Assigns each unit of the wrapped runs to a row.
   *
   * @param list<array{space: bool, width: int, units: list<array{text: string, kind: string, width: int}>}> $runs
   *   Runs from wrapRuns().
   * @param int $first
   *   Columns available on the first row.
   * @param int $rest
   *   Columns available on every further row.
   *
   * @return list<int|null>
   *   The row of each unit in order, or NULL for a space dropped at a break.
   */
  protected function wrapRows(array $runs, int $first, int $rest): array {
    $row_of = [];
    $row = 0;
    $used = 0;
    $available = $first;
    $is_break_due = FALSE;

    foreach ($runs as $index => $run) {
      // Spaces before the first word are content, so they wrap like a word.
      if ($run['space'] && ($row > 0 || $used > 0)) {
        $is_kept = $used + $run['width'] + ($runs[$index + 1]['width'] ?? 0) <= $available;

        foreach ($run['units'] as $unit) {
          $row_of[] = $is_kept || $unit['kind'] === 'style' ? $row : NULL;
        }

        $used += $is_kept ? $run['width'] : 0;
        $is_break_due = !$is_kept;

        continue;
      }

      if ($is_break_due || $used + $run['width'] > $available) {
        if ($used > 0) {
          $row++;
          $used = 0;
          $available = $rest;
        }

        $is_break_due = FALSE;
      }

      foreach ($run['units'] as $unit) {
        if ($used > 0 && $used + $unit['width'] > $available) {
          $row++;
          $used = 0;
          $available = $rest;
        }

        $row_of[] = $row;
        $used += $unit['width'];
      }
    }

    return $row_of;
  }

  /**
   * Cuts content to the row it starts on, ending a cut row with an ellipsis.
   *
   * @param string $gutter
   *   The prefix drawn before the content.
   * @param string $content
   *   The text to fit, with any color sequences.
   *
   * @return string
   *   The row, no wider than the terminal. A gutter that leaves no room for
   *   the content is cut with it. A terminal narrower than the ellipsis
   *   gets the cut row alone. A cut row that still overflows, such as 1 wide
   *   character on a 1 column terminal, is dropped.
   */
  protected function fitRow(string $gutter, string $content): string {
    $columns = $this->columns();
    $rows = $this->wrap($gutter, $content, $gutter);

    if (count($rows) === 1 && $this->displayWidth($rows[0]) <= $columns) {
      return $rows[0];
    }

    $ellipsis = $this->color($this->cfgSymbols['ellipsis'], 'dim');
    $room = $columns - $this->displayWidth($ellipsis);

    if ($room < 1) {
      $row = $this->wrapWithin('', $gutter . $content, '', $columns, $columns)[0];

      return $this->displayWidth($row) <= $columns ? $row : '';
    }

    // The content is wrapped again, narrower by the ellipsis, so the cut row
    // and the ellipsis fit together.
    $first = $room - $this->displayWidth($gutter);
    $row = $first > 0 ? $this->wrapWithin($gutter, $content, $gutter, $first, $first)[0] : $this->wrapWithin('', $gutter . $content, '', $room, $room)[0];

    // A character wider than the room is placed whole by the wrap.
    if ($this->displayWidth($row) > $room) {
      $row = '';
    }

    return $row . $ellipsis;
  }

  /**
   * Returns blank padding as wide as the given text.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return string
   *   Spaces filling the columns $text draws.
   */
  protected function pad(string $text): string {
    return str_repeat(' ', $this->displayWidth($text));
  }

  /**
   * Returns a configured label as printable text.
   *
   * @param string $name
   *   The label to read.
   *
   * @return string
   *   The label, safe to compose into a rendered line.
   */
  protected function label(string $name): string {
    return $this->printable($this->cfgLabels[$name] ?? '');
  }

  /**
   * Returns the styled vertical bar character for the tree connector.
   */
  protected function bar(): string {
    return $this->color($this->cfgSymbols['bar'], 'gray');
  }

  /**
   * Returns the indentation prefix for a widget label at the given depth.
   *
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return string
   *   The label prefix string.
   */
  protected function labelPrefix(int $depth, array $open): string {
    $result = '  ';

    for ($level = 1; $level < $depth; $level++) {
      $result .= ($open[$level] ?? FALSE) ? $this->color($this->cfgSymbols['bar'], 'gray') . '  ' : '   ';
    }

    return $result;
  }

  /**
   * Returns the indentation prefix for widget body lines at the given depth.
   *
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return string
   *   The body prefix string.
   */
  protected function bodyPrefix(int $depth, array $open): string {
    $result = '  ';

    for ($level = 1; $level <= $depth; $level++) {
      $result .= ($open[$level] ?? FALSE) ? $this->color($this->cfgSymbols['bar'], 'gray') . '  ' : '   ';
    }

    return $result;
  }

  /**
   * Renders the intro banner lines.
   *
   * @param string $message
   *   The intro message to display.
   *
   * @return array<int, string>
   *   The rendered intro lines.
   */
  protected function renderIntro(string $message): array {
    $message = $this->printable($message);
    $gutter = $this->color($this->cfgSymbols['intro'], 'gray') . $this->cfgSpacing['indent'];

    return [
      '',
      ...$this->wrap($gutter, $this->color($message, 'bold'), $this->bar() . $this->cfgSpacing['indent']),
      $this->bar(),
    ];
  }

  /**
   * Renders the outro banner lines.
   *
   * @param string $message
   *   The outro message to display.
   * @param bool $is_first
   *   Whether nothing has been drawn above the outro in the flow. A drawn
   *   entry ends with a bar line, so the outro draws its own only when first.
   * @param string $color
   *   The color of the message.
   *
   * @return array<int, string>
   *   The rendered outro lines.
   */
  protected function renderOutro(string $message, bool $is_first = TRUE, string $color = 'green'): array {
    $message = $this->printable($message);
    $gutter = $this->color($this->cfgSymbols['outro'], 'gray') . $this->cfgSpacing['indent'];

    // The outro ends the tree, so its continuation rows draw no bar.
    return [
      ...($is_first ? [$this->bar()] : []),
      ...$this->wrap($gutter, $this->color($message, $color), $this->pad($gutter)),
      '',
    ];
  }

  /**
   * Renders a note: its type's symbol, then the message in its type's colour.
   *
   * @param string $message
   *   The message. A newline starts another line.
   * @param string $type
   *   The note type, 1 of NOTE_TYPES.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered lines, closed with a bar line.
   */
  protected function renderNote(string $message, string $type, int $depth = 0, array $open = []): array {
    $key = 'note_' . $type;
    $body = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']);
    $text_lines = explode("\n", $message);

    $lines = $this->renderMarkedLabel($this->styled(array_shift($text_lines), $key), $this->color($this->cfgSymbols[$key], $key), $depth, $open);

    foreach ($text_lines as $text_line) {
      $lines = array_merge($lines, $this->wrapIndented($body, $this->styled($text_line, $key), $body));
    }

    $lines[] = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : '');

    return $lines;
  }

  /**
   * Renders a widget's label after its state symbol.
   *
   * @param string $label
   *   The widget label.
   * @param string $symbol
   *   The key of the symbol drawn before the label.
   * @param string $color
   *   The color of the symbol.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return list<string>
   *   The label rows. Continuation rows align with the widget's body lines.
   */
  protected function renderLabel(string $label, string $symbol, string $color, int $depth = 0, array $open = []): array {
    return $this->renderMarkedLabel($label, $this->color($this->cfgSymbols[$symbol], $color), $depth, $open);
  }

  /**
   * Renders a widget's label after a marker.
   *
   * @param string $label
   *   The widget label.
   * @param string $marker
   *   The styled text drawn before the label.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return list<string>
   *   The label rows. Continuation rows align with the widget's body lines.
   */
  protected function renderMarkedLabel(string $label, string $marker, int $depth = 0, array $open = []): array {
    $gutter = ($depth > 0 ? $this->bar() . $this->labelPrefix($depth, $open) : '') . $marker . $this->cfgSpacing['indent'];

    return $this->wrapIndented($gutter, $label, $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']));
  }

  /**
   * Renders description text lines with appropriate depth indentation.
   *
   * @param string $description
   *   The description text to render.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered description lines.
   */
  protected function renderDescription(string $description, int $depth = 0, array $open = []): array {
    $gutter = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']);
    $lines = [];

    foreach (explode("\n", $description) as $text_line) {
      $lines = array_merge($lines, $this->wrapIndented($gutter, $this->styled($text_line, 'dim_italic'), $gutter));
    }

    $lines[] = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : '');

    return $lines;
  }

  /**
   * Renders hint text lines with arrow prefix and depth indentation.
   *
   * @param string $hint
   *   The hint text to render.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered hint lines.
   */
  protected function renderHint(string $hint, int $depth = 0, array $open = []): array {
    $body_prefix = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : '');
    $continuation = $body_prefix . $this->cfgSpacing['hint_cont'];
    $gutter = $body_prefix . $this->cfgSpacing['hint_indent'] . $this->color($this->cfgSymbols['hint_arrow'], 'dim') . ' ';
    $lines = [];

    foreach (explode("\n", $hint) as $text_line) {
      $lines = array_merge($lines, $this->wrapIndented($gutter, $this->color($this->printable($text_line), 'dim_italic'), $continuation));
      $gutter = $continuation;
    }

    return $lines;
  }

  /**
   * Renders help text lines below a widget's input with depth indentation.
   *
   * A blank bar line comes first, so the help stays apart from the input
   * above it, which can also be dim.
   *
   * @param string $help
   *   The help text to render.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered help lines, or no lines when the help is empty.
   */
  protected function renderHelp(string $help, int $depth = 0, array $open = []): array {
    if ($help === '') {
      return [];
    }

    $body_prefix = $depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent'];

    $lines = [$this->bar() . ($depth > 0 ? $body_prefix : '')];

    foreach (explode("\n", $help) as $text_line) {
      $lines = array_merge($lines, $this->wrapIndented($this->bar() . $body_prefix, $this->color($this->printable($text_line), 'dim'), $this->bar() . $body_prefix));
    }

    return $lines;
  }

  /**
   * Renders a validation error line with depth indentation.
   *
   * @param string|null $error
   *   The error message, or NULL when the answer has not been rejected.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered error line, or no lines when $error is NULL.
   */
  protected function renderError(?string $error, int $depth = 0, array $open = []): array {
    if ($error === NULL) {
      return [];
    }

    $gutter = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']);
    $marker = $this->cfgSymbols['error'] . ' ';

    return $this->wrap($gutter, $this->color($marker . $this->printable($error), 'red'), $gutter . $this->pad($marker));
  }

  /**
   * Renders the completed state lines for a widget.
   *
   * @param string $label
   *   The widget label.
   * @param string $value
   *   The submitted value to display.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered completed-state lines.
   */
  protected function renderCompleted(string $label, string $value, int $depth = 0, array $open = []): array {
    $label = $this->printable($label);
    $value = $this->printable($value);

    $gutter = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']);

    return [
      ...$this->renderLabel($label, 'completed', 'cyan', $depth, $open),
      ...$this->wrap($gutter, $this->color($value, 'dim'), $gutter),
      $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : ''),
    ];
  }

  /**
   * Renders the cancelled state lines for a widget.
   *
   * @param string $label
   *   The widget label.
   * @param string $value
   *   The current value at the time of cancellation.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered cancelled-state lines.
   */
  protected function renderCancelled(string $label, string $value, int $depth = 0, array $open = []): array {
    $label = $this->printable($label);
    $value = $this->printable($value);

    $gutter = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']);
    $cancelled = $this->color($this->label('cancelled'), 'red');

    return [
      ...$this->renderLabel($label, 'active', 'red', $depth, $open),
      ...$this->wrap($gutter, $value === '' ? $cancelled : $this->color($value, 'dim') . ' ' . $cancelled, $gutter),
      $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : ''),
    ];
  }

  /**
   * Renders the lines for a widget whose answer was rejected without input.
   *
   * @param string $label
   *   The widget label.
   * @param string $value
   *   The rejected answer to display, or '' to draw no value row.
   * @param string $error
   *   The error message.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered failed-state lines.
   */
  protected function renderFailed(string $label, string $value, string $error, int $depth = 0, array $open = []): array {
    $label = $this->printable($label);
    $value = $this->printable($value);

    $gutter = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']);

    return [
      ...$this->renderLabel($label, 'active', 'red', $depth, $open),
      ...($value === '' ? [] : $this->wrap($gutter, $this->color($value, 'dim'), $gutter)),
      ...$this->renderError($error, $depth, $open),
      $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : ''),
    ];
  }

  /**
   * Seam: renders the keys a widget accepts. The legend module overrides it.
   *
   * @param string $widget
   *   The widget type.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   No lines.
   */
  protected function renderLegend(string $widget, int $depth = 0, array $open = []): array {
    return [];
  }

  /**
   * Seam: returns where output is drawn now. The tasks module extends it.
   *
   * @return resource|\Closure|null
   *   The configured output target (NULL = echo).
   */
  protected function outputTarget() {
    return $this->cfgOutput;
  }

  /**
   * Seam: takes a chunk instead of its target. The tasks module overrides it.
   *
   * @param string $chunk
   *   The bytes to write, escape sequences included.
   * @param resource|\Closure|null $target
   *   The target the chunk is drawn on (NULL = echo).
   *
   * @return bool
   *   FALSE, since nothing takes the chunk.
   */
  protected function captureWrite(string $chunk, $target): bool {
    return FALSE;
  }

  /**
   * Seam: checks whether output is captured. The tasks module overrides it.
   *
   * @return bool
   *   FALSE, since nothing captures output.
   */
  protected function isCapturedByStream(): bool {
    return FALSE;
  }

  /**
   * Seam: returns a reopened step's input. The step-back module overrides it.
   *
   * @param array<string, mixed> $ctx
   *   The flow context.
   * @param mixed $default
   *   The widget's declared default.
   * @param \Closure $accepts
   *   Receives the previous input and returns whether the widget can start
   *   from it.
   *
   * @return mixed
   *   The default, since no step is reopened.
   */
  protected function previousAnswer(array $ctx, mixed $default, \Closure $accepts): mixed {
    return $default;
  }

  /**
   * Seam: checks whether a key steps back. The step-back module overrides it.
   *
   * @param string $key
   *   The key name.
   *
   * @return bool
   *   FALSE, since no key steps back.
   */
  protected function requestBack(string $key): bool {
    return FALSE;
  }

  /**
   * Seam: notes that the running step read a key.
   *
   * The step-back module overrides it.
   */
  protected function recordAsked(): void {
  }

  /**
   * Seam: notes the input a step was accepted with.
   *
   * The step-back module overrides it.
   *
   * @param mixed $input
   *   The input before the widget's transform.
   */
  protected function recordInput(mixed $input): void {
  }

  /**
   * Seam: checks for a replay. The step-back module overrides it.
   *
   * @return bool
   *   FALSE, since no step is replayed.
   */
  protected function isReplaying(): bool {
    return FALSE;
  }

  /**
   * Seam: finds the step to reopen. The step-back module overrides it.
   *
   * @return int|null
   *   NULL, since no step can be reopened.
   */
  protected function backTarget(): ?int {
    return NULL;
  }

  /**
   * Seam: prepares the context of a step. The step-back module overrides it.
   *
   * @param string $key
   *   The step key.
   * @param array<string, mixed> $ctx
   *   The flow context.
   *
   * @return array<string, mixed>
   *   The context as given.
   */
  protected function openStep(string $key, array $ctx): array {
    return $ctx;
  }

  /**
   * Seam: reopens the requested step. The step-back module overrides it.
   *
   * @return bool
   *   FALSE, since nothing requested it.
   */
  protected function reopenStep(): bool {
    return FALSE;
  }

  /**
   * Seam: clears the state of stepping back. The step-back module overrides it.
   */
  protected function resetStepBack(): void {
  }

  /**
   * Seam: returns a widget's label. The flow module extends it with a number.
   *
   * @param string $label
   *   The original label text.
   * @param array<string, mixed> $ctx
   *   Flow context.
   *
   * @return string
   *   The label as printable text.
   */
  protected function numberLabel(string $label, array $ctx): string {
    return $this->printable($label);
  }

  /**
   * Seam: settles the tree connector. The flow module overrides it.
   *
   * @param mixed $value
   *   The answer the step resolved to.
   * @param array<int, bool> $open
   *   The connector state the widget was given.
   *
   * @return array<int, bool>
   *   The state as given.
   */
  protected function settleOpen(mixed $value, array $open): array {
    return $open;
  }

}

/**
 * Holds what a flow builder needs, whatever widgets the build has.
 *
 * That is the intro, sections, notes, step providers, conditions, scopes and
 * the run. Each widget module adds its step method with a trait.
 *
 * @prompty-module flow
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
abstract class PromptyFlowBase {

  /**
   * The module of each step method that a module adds.
   */
  protected const array STEP_MODULES = [
    'text' => 'text',
    'select' => 'select',
    'multiselect' => 'multiselect',
    'suggest' => 'suggest',
    'confirm' => 'confirm',
    'pause' => 'pause',
    'task' => 'tasks',
  ];

  /**
   * Open scopes, outermost first, each holding the steps added to it.
   *
   * @var list<list<array<string, mixed>>>
   */
  protected array $scopes = [[]];

  /**
   * Keys of the steps whose child scopes are open, outermost first.
   *
   * @var list<string>
   */
  protected array $parents = [];

  /**
   * Every step key added, so a reused key is rejected where it is added.
   *
   * @var array<string, true>
   */
  protected array $keys = [];

  /**
   * The key of the step added last, or NULL before the first step.
   */
  protected ?string $last = NULL;

  /**
   * The intro message or callable set with intro().
   *
   * @var string|callable|null
   */
  protected $intro;

  /**
   * Receives the top-level steps and the run options, and runs the flow.
   *
   * @var \Closure(list<array<string, mixed>>, PromptyFlowOptions): (PromptyAnswers|null)
   */
  protected \Closure $runner;

  /**
   * Constructs a flow builder.
   *
   * @param \Closure(list<array<string, mixed>>, PromptyFlowOptions): (PromptyAnswers|null) $runner
   *   Receives the top-level steps and the run options, and runs the flow.
   */
  public function __construct(\Closure $runner) {
    $this->runner = $runner;
  }

  /**
   * Sets the message drawn before the first step.
   *
   * @param string|callable $message
   *   The intro message, or a callable that receives the answers so far and
   *   returns the message, or NULL when it draws its own output. An intro
   *   passed to run() replaces it.
   *
   * @return static
   *   The flow.
   */
  public function intro(string|callable $message): static {
    $this->intro = $message;

    return $this;
  }

  /**
   * Adds a heading over the top-level steps that follow it.
   *
   * The heading is drawn only when a step before the next section renders.
   *
   * @param string $title
   *   The heading text, drawn bold. A newline starts another heading line.
   * @param string $description
   *   Optional description drawn dim below the title.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When a child scope is open.
   * @throws \InvalidArgumentException
   *   When the title is blank.
   */
  public function section(string $title, string $description = ''): static {
    if ($this->parents !== []) {
      throw new \LogicException(sprintf('Section "%s" is among the children of step "%s". A section heads top-level steps, so close the children with end() first.', $title, $this->parents[count($this->parents) - 1]));
    }

    if (trim($title) === '') {
      throw new \InvalidArgumentException('A section must have a title: it is the heading drawn above its steps.');
    }

    return $this->addEntry(['__section' => $title, '__description' => $description, '__condition' => NULL]);
  }

  /**
   * Adds a note drawn in the tree where it sits.
   *
   * A closure given for the message or the type receives the answers so far
   * and runs when the note is reached.
   *
   * @param string|\Closure $message
   *   The message. A newline starts another line, and SGR styling is kept.
   * @param string|\Closure $type
   *   One of 'info', 'success', 'warning' or 'error'. run() rejects any other
   *   string, and a closure's return value is checked when the note is drawn.
   *
   * @return static
   *   The flow.
   */
  public function note(string|\Closure $message, string|\Closure $type = 'info'): static {
    return $this->addEntry(['__note' => $message, '__type' => $type, '__condition' => NULL]);
  }

  /**
   * Adds a step an application describes as an object.
   *
   * @param \AlexSkrypnyk\Prompty\PromptyStepInterface $step
   *   The step. A when() after it replaces its condition().
   *
   * @return static
   *   The flow.
   */
  public function add(PromptyStepInterface $step): static {
    $key = $step->key();

    $call = static function (array $ctx) use ($step, $key): mixed {
      $widgets = [
        'text' => Prompty::text(...),
        'select' => Prompty::select(...),
        'multiselect' => Prompty::multiselect(...),
        'suggest' => Prompty::suggest(...),
        'confirm' => Prompty::confirm(...),
      ];

      $widget = $step->widget();

      if (!isset($widgets[$widget])) {
        throw new \UnexpectedValueException(sprintf('Step "%s" names the widget "%s". A step provider names 1 of: %s.', $key, $widget, implode(', ', array_keys($widgets))));
      }

      /** @var array<string, mixed> $results */
      $results = $ctx['results'];
      $arguments = $step->arguments($results);

      if (array_key_exists('ctx', $arguments)) {
        throw new \UnexpectedValueException(sprintf('The arguments of step "%s" include "ctx". The flow passes the context to the widget itself.', $key));
      }

      if (!is_string($arguments['label'] ?? NULL)) {
        throw new \UnexpectedValueException(sprintf('The arguments of step "%s" have no string "label". A step provider returns named arguments, such as [\'label\' => \'Dessert\'].', $key));
      }

      return static::callWidget($widgets[$widget], $arguments, $ctx);
    };

    return $this->addStep($key, $call, $step->condition(...));
  }

  /**
   * Sets the condition of the step, section or note added last.
   *
   * @param callable $condition
   *   Receives the answers collected so far, with NULL for a skipped step,
   *   and returns FALSE to skip the step and its children.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the current scope has nothing to apply the condition to.
   */
  public function when(callable $condition): static {
    $scope = count($this->scopes) - 1;
    $entry = array_key_last($this->scopes[$scope]);

    if ($entry === NULL) {
      throw new \LogicException($this->emptyScopeMessage('when() sets the condition of the step added before it'));
    }

    $this->scopes[$scope][$entry]['__condition'] = $condition;

    return $this;
  }

  /**
   * Leaves the step added last out of the step numbering.
   *
   * The step draws no number and is not counted in the 'total' numbering.
   * Its children draw no numbers either.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the entry added last is not a step.
   */
  public function unnumbered(): static {
    $entry = $this->lastStep('unnumbered()', 'leaves out the number of the step added before it', 'Only a step has a number.');
    $this->scopes[count($this->scopes) - 1][$entry]['__numbered'] = FALSE;

    return $this;
  }

  /**
   * Opens a scope for the children of the step added last.
   *
   * Steps added until the matching end() run after the step, nested under it.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the entry added last is not a step.
   */
  public function children(): static {
    $entry = $this->lastStep('children()', 'opens a scope under the step added before it', 'Only a step takes children.');
    $step = $this->scopes[count($this->scopes) - 1][$entry];

    /** @var string $key */
    $key = $step['__key'];
    /** @var list<array<string, mixed>> $children */
    $children = $step['__children'];
    $this->parents[] = $key;
    $this->scopes[] = $children;

    return $this;
  }

  /**
   * Closes the scope the last children() opened.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When no scope is open.
   */
  public function end(): static {
    if ($this->parents === []) {
      throw new \LogicException($this->last === NULL ? 'end() closes a scope opened with children(), and none is open.' : sprintf('end() after step "%s" closes a scope opened with children(), and none is open.', $this->last));
    }

    $children = array_pop($this->scopes);
    array_pop($this->parents);

    $scope = count($this->scopes) - 1;
    $entry = array_key_last($this->scopes[$scope]);

    if ($entry !== NULL) {
      $this->scopes[$scope][$entry]['__children'] = $children;
    }

    return $this;
  }

  /**
   * Runs the flow.
   *
   * @param string|callable|null $intro
   *   Intro message drawn before the first step. NULL keeps the one set with
   *   intro(). A callable receives the answers so far and returns the
   *   message, or NULL when it draws its own output.
   * @param string|callable|null $outro
   *   Outro message drawn after the last step, or a callable as for $intro.
   * @param string|callable|null $cancelled
   *   Message drawn when the flow is cancelled, or a callable as for $intro.
   * @param string|callable|null $failed
   *   Message drawn when a step throws after the flow has drawn anything,
   *   before the exception is rethrown, or a callable as for $intro. NULL
   *   draws the 'failed' label.
   * @param bool|string $numbering
   *   TRUE numbers steps as (1), (2) and nested (2.1). 'total' also shows the
   *   number of top-level steps due, through the 'step_total' label. FALSE
   *   draws no numbers. A step marked with unnumbered() takes no number.
   * @param array<string, string>|null $symbols_unicode
   *   Partial unicode symbol overrides.
   * @param array<string, string>|null $symbols_ascii
   *   Partial ASCII symbol overrides.
   * @param array<string, string>|null $colors
   *   Partial ANSI color overrides.
   * @param array<string, string>|null $spacing
   *   Partial spacing overrides.
   * @param array<string, string>|null $labels
   *   Partial label overrides.
   * @param bool|null $unicode
   *   Force unicode (TRUE) or ASCII (FALSE). NULL keeps the current setting.
   * @param bool|null $ansi
   *   Force ANSI colors (TRUE) or suppress them (FALSE). NULL keeps the
   *   current setting.
   * @param string|null $env_prefix
   *   Environment variable prefix.
   * @param list<string>|null $truthy
   *   Values treated as TRUE.
   * @param list<string>|null $falsy
   *   Values treated as FALSE.
   * @param mixed $output
   *   Where rendered output is written: a writable stream resource, or a
   *   callable that receives each chunk as a string.
   * @param bool|string|null $interactive
   *   Read input (TRUE), or answer every step without reading it (FALSE).
   *   'auto' reads input only when STDIN is a terminal.
   * @param int|null $scroll
   *   Options a select or multiselect, or suggestions a suggest, draws at
   *   once. 0 draws every one.
   * @param int|null $width
   *   Terminal columns that rendered lines wrap to. 0 detects the width.
   * @param bool|null $legend
   *   Draw the keys each widget accepts under it (TRUE), or leave them out.
   * @param string|null $back_key
   *   The key that steps back to the previous step, from 'ctrl-a' to
   *   'ctrl-z'. '' turns stepping back off.
   *
   * @return PromptyAnswers|null
   *   The answers keyed by step key, with NULL for a skipped step, or NULL
   *   when the flow is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $numbering is a string other than 'total', a configuration option
   *   is one configure() rejects, the environment variable a step is looked
   *   up as cannot be exported, or a note has a string type that is not a
   *   note type.
   * @throws \LogicException
   *   When a scope opened with children() is still open.
   * @throws \UnexpectedValueException
   *   When an intro, outro, cancelled or failed callable returns anything
   *   other than a string or NULL.
   */
  public function run(
    string|callable|null $intro = NULL,
    string|callable|null $outro = NULL,
    string|callable|null $cancelled = NULL,
    string|callable|null $failed = NULL,
    bool|string $numbering = FALSE,
    ?array $symbols_unicode = NULL,
    ?array $symbols_ascii = NULL,
    ?array $colors = NULL,
    ?array $spacing = NULL,
    ?array $labels = NULL,
    ?bool $unicode = NULL,
    ?bool $ansi = NULL,
    ?string $env_prefix = NULL,
    ?array $truthy = NULL,
    ?array $falsy = NULL,
    mixed $output = NULL,
    bool|string|null $interactive = NULL,
    ?int $scroll = NULL,
    ?int $width = NULL,
    ?bool $legend = NULL,
    ?string $back_key = NULL,
  ): ?array {
    if ($this->parents !== []) {
      throw new \LogicException(sprintf('The children of step "%s" are still open. Close them with end() before run().', $this->parents[count($this->parents) - 1]));
    }

    $options = [
      'intro' => $intro ?? $this->intro,
      'outro' => $outro,
      'cancelled' => $cancelled,
      'failed' => $failed,
      'numbering' => $numbering,
      'symbols_unicode' => $symbols_unicode,
      'symbols_ascii' => $symbols_ascii,
      'colors' => $colors,
      'spacing' => $spacing,
      'labels' => $labels,
      'unicode' => $unicode,
      'ansi' => $ansi,
      'env_prefix' => $env_prefix,
      'truthy' => $truthy,
      'falsy' => $falsy,
      'output' => $output,
      'interactive' => $interactive,
      'scroll' => $scroll,
      'width' => $width,
      'legend' => $legend,
      'back_key' => $back_key,
    ];

    return ($this->runner)($this->scopes[0], $options);
  }

  /**
   * Rejects a call to a step method this build does not hold.
   *
   * @param string $name
   *   The method name.
   * @param array<int|string, mixed> $arguments
   *   The arguments.
   *
   * @throws \BadMethodCallException
   *   When the method is in a module the build leaves out.
   * @throws \Error
   *   When no module has the method.
   */
  public function __call(string $name, array $arguments): never {
    // PHP matches method names without case.
    $module = static::STEP_MODULES[strtolower($name)] ?? NULL;

    if ($module === NULL) {
      throw new \Error(sprintf('Call to undefined method PromptyFlow::%s().', $name));
    }

    throw new \BadMethodCallException(sprintf('PromptyFlow::%s() is in the "%s" module, which this build leaves out. To add it, embed again with --with=%2$s and any module it needs, or use the full Prompty.php.', $name, $module));
  }

  /**
   * Adds a widget step whose closure arguments resolve when it is reached.
   *
   * @param string $key
   *   The step key.
   * @param \Closure $widget
   *   Receives the named arguments and the flow context, and asks the step.
   * @param array<string, mixed> $resolved
   *   Arguments that take the return value of a closure given for them.
   * @param array<string, mixed> $fixed
   *   Arguments passed as given.
   * @param \Closure|null $outcome
   *   Maps the widget's return value to the answer the flow stores, or NULL
   *   to store it as is.
   *
   * @return static
   *   The flow.
   */
  protected function addWidget(string $key, \Closure $widget, array $resolved, array $fixed = [], ?\Closure $outcome = NULL): static {
    $call = static function (array $ctx) use ($widget, $resolved, $fixed, $outcome): mixed {
      /** @var array<string, mixed> $results */
      $results = $ctx['results'];
      $arguments = array_map(static fn(mixed $value): mixed => $value instanceof \Closure ? $value($results) : $value, $resolved);
      $value = static::callWidget($widget, [...$arguments, ...$fixed], $ctx);

      return $outcome instanceof \Closure ? $outcome($value) : $value;
    };

    return $this->addStep($key, $call);
  }

  /**
   * Calls a widget with named arguments built when its step is reached.
   *
   * @param \Closure $widget
   *   The widget.
   * @param array<string, mixed> $arguments
   *   The widget's named arguments.
   * @param array<string, mixed> $ctx
   *   The flow context.
   *
   * @return mixed
   *   The widget's return value.
   */
  protected static function callWidget(\Closure $widget, array $arguments, array $ctx): mixed {
    return $widget(...$arguments, ctx: $ctx);
  }

  /**
   * Adds a keyed step to the current scope.
   *
   * @param string $key
   *   The step key.
   * @param \Closure $call
   *   Receives the flow context and returns the answer, or NULL to cancel.
   * @param callable|null $condition
   *   The step condition, or NULL for none.
   *
   * @return static
   *   The flow.
   *
   * @throws \InvalidArgumentException
   *   When the key is empty or already used anywhere in the flow.
   */
  protected function addStep(string $key, \Closure $call, ?callable $condition = NULL): static {
    if ($key === '') {
      throw new \InvalidArgumentException('A step must have a key: it names the answer in the results and the variable the answer can come from.');
    }

    // The results are flat, so a key reused anywhere in the tree would let a
    // later answer overwrite an earlier one.
    if (isset($this->keys[$key])) {
      throw new \InvalidArgumentException(sprintf('Step "%s" appears more than once in the flow. Each answer is stored under its step key, so a later step would overwrite the earlier answer in the results.', $key));
    }

    $this->keys[$key] = TRUE;
    $this->last = $key;

    return $this->addEntry([
      '__key' => $key,
      '__call' => $call,
      '__children' => [],
      '__condition' => $condition,
      '__numbered' => TRUE,
    ]);
  }

  /**
   * Appends a step, section or note to the current scope.
   *
   * @param array<string, mixed> $entry
   *   The step array.
   *
   * @return static
   *   The flow.
   */
  protected function addEntry(array $entry): static {
    $this->scopes[count($this->scopes) - 1][] = $entry;

    return $this;
  }

  /**
   * Finds the step added last to the current scope.
   *
   * @param string $method
   *   The calling method's name, such as 'children()'.
   * @param string $action
   *   What the method does, for the message when the scope is empty.
   * @param string $rule
   *   Why the entry must be a step, for the message when it is not.
   *
   * @return int
   *   The step's index in the current scope.
   *
   * @throws \LogicException
   *   When the current scope is empty, or its last entry is a section or a
   *   note.
   */
  protected function lastStep(string $method, string $action, string $rule): int {
    $scope = $this->scopes[count($this->scopes) - 1];
    $entry = array_key_last($scope);

    if ($entry === NULL) {
      throw new \LogicException($this->emptyScopeMessage($method . ' ' . $action));
    }

    $step = $scope[$entry];

    if (!isset($step['__key'])) {
      $kind = isset($step['__section']) ? 'section' : 'note';
      $text = $step['__section'] ?? $step['__note'];

      // A closure message has no text until the note is reached.
      throw new \LogicException(is_string($text) ? sprintf('%s follows the %s "%s". %s', $method, $kind, $text, $rule) : sprintf('%s follows a note. %s', $method, $rule));
    }

    return $entry;
  }

  /**
   * Builds the message for a call that needs an entry in an empty scope.
   *
   * @param string $action
   *   What the call does, starting with its name.
   *
   * @return string
   *   The message, naming the step whose children are empty.
   */
  protected function emptyScopeMessage(string $action): string {
    if ($this->parents === []) {
      return $action . ', and the flow has no step yet.';
    }

    return sprintf('%s, and the children of step "%s" have no step yet.', $action, $this->parents[count($this->parents) - 1]);
  }

}

/**
 * Reads and edits what the user types, and checks the answer it makes.
 *
 * Holds key reading, input editing, raw terminal mode, and the transform,
 * required and validate checks every question widget runs on its answer.
 *
 * @prompty-module input
 */
trait PromptyInputTrait {

  /**
   * Microseconds to wait for each further byte of a key.
   *
   * A key is an escape sequence or a multibyte character, and a terminal
   * writes all bytes of a key's sequence at once. The wait covers a
   * sequence split in transit, such as over SSH, and is the delay before a
   * lone Escape press registers.
   */
  protected const ESCAPE_TIMEOUT = 50000;

  /**
   * Coerces a discovered value to a boolean using the truthy/falsy lists.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param mixed $value
   *   The discovered value.
   * @param list<string> $truthy
   *   Values treated as TRUE.
   * @param list<string> $falsy
   *   Values treated as FALSE.
   *
   * @return bool
   *   The coerced boolean.
   *
   * @throws \InvalidArgumentException
   *   When the value appears in neither list.
   */
  protected function assertDiscoveredBool(string $label, mixed $value, array $truthy, array $falsy): bool {
    if (is_bool($value)) {
      return $value;
    }

    $display = is_scalar($value) ? trim((string) $value) : get_debug_type($value);
    $normalize = fn(string $token): string => strtolower(trim($token));
    $normalized = $normalize($display);

    if (in_array($normalized, array_map($normalize, $truthy), TRUE)) {
      return TRUE;
    }

    if (in_array($normalized, array_map($normalize, $falsy), TRUE)) {
      return FALSE;
    }

    $accepted = implode(', ', array_merge($truthy, $falsy));

    throw new \InvalidArgumentException($this->printable(sprintf('Discovered value "%s" for "%s" is not a valid answer. Accepted values: %s.', $display, $label, $accepted)));
  }

  /**
   * Applies a widget's transform to a string answer.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param callable|null $transform
   *   The transform, or NULL when the widget has none.
   * @param string $value
   *   The answer, as the widget would return it.
   *
   * @return string
   *   The transformed answer, or $value when there is no transform.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a string.
   */
  protected function transformString(string $label, ?callable $transform, string $value): string {
    if ($transform === NULL) {
      return $value;
    }

    $transformed = $this->runTransform($transform, $value);

    if (!is_string($transformed)) {
      $this->rejectTransformed($label, get_debug_type($transformed), 'a string');
    }

    return $transformed;
  }

  /**
   * Applies a widget's transform to a list of option keys.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param callable|null $transform
   *   The transform, or NULL when the widget has none.
   * @param list<string> $value
   *   The answer, as the widget would return it.
   *
   * @return list<string>
   *   The transformed answer, or $value when there is no transform.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a list of strings.
   */
  protected function transformKeys(string $label, ?callable $transform, array $value): array {
    if ($transform === NULL) {
      return $value;
    }

    $transformed = $this->runTransform($transform, $value);

    if (!is_array($transformed) || !array_is_list($transformed)) {
      $this->rejectTransformed($label, get_debug_type($transformed), 'a list of strings');
    }

    $keys = [];

    foreach ($transformed as $entry) {
      if (!is_string($entry)) {
        $this->rejectTransformed($label, 'a list holding ' . get_debug_type($entry), 'a list of strings');
      }

      $keys[] = $entry;
    }

    return $keys;
  }

  /**
   * Applies a widget's transform to a boolean answer.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param callable|null $transform
   *   The transform, or NULL when the widget has none.
   * @param bool $value
   *   The answer, as the widget would return it.
   *
   * @return bool
   *   The transformed answer, or $value when there is no transform.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a boolean.
   */
  protected function transformBool(string $label, ?callable $transform, bool $value): bool {
    if ($transform === NULL) {
      return $value;
    }

    $transformed = $this->runTransform($transform, $value);

    if (!is_bool($transformed)) {
      $this->rejectTransformed($label, get_debug_type($transformed), 'a boolean');
    }

    return $transformed;
  }

  /**
   * Calls a widget's transform.
   *
   * The transform is caller code that can run while the terminal is in raw
   * mode, so the terminal is restored before any exception leaves the widget.
   *
   * @param callable $transform
   *   The transform.
   * @param string|bool|list<string> $value
   *   The answer, as the widget would return it.
   *
   * @return mixed
   *   Whatever the transform returns.
   */
  protected function runTransform(callable $transform, string|bool|array $value): mixed {
    try {
      return $transform($value);
    }
    catch (\Throwable $throwable) {
      $this->teardownTty();

      throw $throwable;
    }
  }

  /**
   * Rejects a transformed answer of the wrong type.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param string $actual
   *   A description of what the transform returned.
   * @param string $expected
   *   A description of the type the widget answers with.
   *
   * @throws \UnexpectedValueException
   *   Always.
   */
  protected function rejectTransformed(string $label, string $actual, string $expected): never {
    $this->teardownTty();

    throw new \UnexpectedValueException($this->printable(sprintf('Transform for "%s" returned %s. A transform returns %s, the type the widget answers with.', $label, $actual, $expected)));
  }

  /**
   * Runs a widget's validator against an answer.
   *
   * The validator is caller code that can run while the terminal is in raw
   * mode, so the terminal is restored before any exception leaves the widget.
   *
   * An empty answer to a required widget is rejected before the validator
   * runs, so the validator only receives answers that are not empty.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param bool|string $required
   *   FALSE, TRUE to reject an empty answer with the 'required' label, or the
   *   message to reject it with.
   * @param callable|null $validate
   *   The validator, or NULL when the widget has none.
   * @param string|bool|list<string> $value
   *   The answer, as the widget would return it.
   * @param array<string, mixed> $results
   *   The flow results collected so far.
   *
   * @return string|null
   *   The trimmed error message, or NULL when the answer is valid. A message
   *   with no printable text counts as valid.
   *
   * @throws \UnexpectedValueException
   *   When the validator returns neither NULL nor a string.
   */
  protected function validateAnswer(string $label, bool|string $required, ?callable $validate, string|bool|array $value, array $results): ?string {
    $is_empty = is_array($value) ? $value === [] : is_string($value) && trim($value) === '';

    if (($required === FALSE || !$is_empty) && $validate === NULL) {
      return NULL;
    }

    try {
      if ($required !== FALSE && $is_empty) {
        // A blank message would read as no error, so it takes the label.
        $error = is_string($required) && trim($this->printable($required)) !== '' ? trim($required) : $this->label('required');
      }
      else {
        /** @var callable $validate */
        $error = $validate($value, $results);

        if ($error !== NULL && !is_string($error)) {
          throw new \UnexpectedValueException($this->printable(sprintf('Validator for "%s" returned %s. A validator returns NULL for a valid answer or an error message string.', $label, get_debug_type($error))));
        }

        $error = $error === NULL || trim($this->printable($error)) === '' ? NULL : trim($error);
      }

      if ($error !== NULL && static::$onInvalid instanceof \Closure) {
        (static::$onInvalid)($label, $value, $error);
      }
    }
    catch (\Throwable $throwable) {
      $this->teardownTty();

      throw $throwable;
    }

    return $error;
  }

  /**
   * Rejects an empty or invalid answer that was resolved without input.
   *
   * The rejected answer is drawn with its error message before the exception
   * is thrown.
   *
   * @param string $parameter
   *   The source of the answer, capitalized, opening the error message:
   *   'Discovered' or 'Default'.
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param bool|string $required
   *   FALSE, TRUE to reject an empty answer with the 'required' label, or the
   *   message to reject it with.
   * @param callable|null $validate
   *   The validator, or NULL when the widget has none.
   * @param string|bool|list<string> $value
   *   The resolved answer, as the widget would return it.
   * @param array<string, mixed> $results
   *   The flow results collected so far.
   * @param \Closure $render_failed
   *   Receives the error message and returns the lines that draw the rejected
   *   answer.
   *
   * @throws \InvalidArgumentException
   *   When the answer is required and empty, or the validator returns an
   *   error message.
   */
  protected function assertResolvedValid(string $parameter, string $label, bool|string $required, ?callable $validate, string|bool|array $value, array $results, \Closure $render_failed): void {
    $error = $this->validateAnswer($label, $required, $validate, $value, $results);

    if ($error === NULL) {
      return;
    }

    // A list is shown in the comma-separated form a variable supplies it in.
    $display = match (TRUE) {
      is_bool($value) => $value ? 'true' : 'false',
      is_array($value) => implode(',', $value),
      default => $value,
    };

    /** @var array<int, string> $lines */
    $lines = $render_failed($error);
    $this->printLines($lines);

    $this->throwDrawn(new \InvalidArgumentException($this->printable(sprintf('%s value "%s" for "%s" is not valid. %s', $parameter, $display, $label, $error))));
  }

  /**
   * Reads a single keypress from the input stream and returns its name.
   *
   * A stream that is exhausted or cannot be read yields 'eof', which ends the
   * widget instead of being retried. Any other control byte from 0x01 to
   * 0x1A reads as 'ctrl-a' to 'ctrl-z'.
   *
   * Reading a key marks the flow step being rendered as one that asked,
   * unless $is_asking is FALSE.
   *
   * @param bool $is_asking
   *   Whether the key answers a question the step can be reopened for.
   *
   * @return string
   *   The key name.
   */
  protected function readKey(bool $is_asking = TRUE): string {
    if ($is_asking) {
      $this->recordAsked();
    }

    $stream = $this->input ?? STDIN;
    $char = fread($stream, 1);

    if ($char === FALSE || $char === '') {
      return 'eof';
    }

    return match (TRUE) {
      $char === "\x03" => 'ctrl-c',
      $char === "\n", $char === "\r" => 'enter',
      $char === "\x7f", $char === "\x08" => 'backspace',
      $char === "\t" => 'tab',
      $char === ' ' => 'space',
      $char === "\x1b" => $this->readEscapeSequence($stream),
      ord($char) >= 0x01 && ord($char) <= 0x1A => 'ctrl-' . chr(ord($char) + 0x60),
      default => $char,
    };
  }

  /**
   * Reads the rest of an escape sequence and returns the key it encodes.
   *
   * A terminal sends a cursor key as ESC followed by a CSI ('[') or SS3 ('O')
   * sequence. Any other ESC reads as the Escape key, including ESC followed
   * by a plain byte, which a terminal sends for a key pressed with Alt.
   *
   * @param resource $stream
   *   The input stream, positioned after the ESC byte.
   *
   * @return string
   *   'up', 'down', 'right', 'left', 'home' or 'end' for a cursor key,
   *   'delete' for the Delete key, 'unknown' for any other complete
   *   sequence, or 'escape'.
   */
  protected function readEscapeSequence($stream): string {
    $introducer = $this->readSequenceByte($stream);

    if ($introducer !== '[' && $introducer !== 'O') {
      return 'escape';
    }

    $sequence = '';

    // An SS3 sequence ends after 1 byte. A CSI sequence continues through
    // bytes in 0x20-0x3F and ends with the first byte outside that range.
    do {
      $byte = $this->readSequenceByte($stream);

      if ($byte === '') {
        return 'escape';
      }

      $sequence .= $byte;
    } while ($introducer === '[' && ord($byte) >= 0x20 && ord($byte) <= 0x3F);

    return match ($sequence) {
      'A' => 'up',
      'B' => 'down',
      'C' => 'right',
      'D' => 'left',
      // Terminals disagree on Home and End: xterm sends 'H' and 'F', the
      // Linux console '1~' and '4~', rxvt '7~' and '8~'.
      'H', '1~', '7~' => 'home',
      'F', '4~', '8~' => 'end',
      '3~' => 'delete',
      default => 'unknown',
    };
  }

  /**
   * Reads the next byte of a key if it arrives in time.
   *
   * A key is an escape sequence or a multibyte character.
   *
   * @param resource $stream
   *   The input stream.
   *
   * @return string
   *   The byte, or an empty string when none arrives within ESCAPE_TIMEOUT or
   *   the stream has ended.
   */
  protected function readSequenceByte($stream): string {
    $read = [$stream];
    $write = NULL;
    $except = NULL;

    // Seekable streams such as php://memory are read without a poll: their
    // bytes are all present, and stream_select() rejects a memory stream. A
    // failed poll returns FALSE, not 0, and falls through to the read.
    if (!stream_get_meta_data($stream)['seekable'] && stream_select($read, $write, $except, 0, static::ESCAPE_TIMEOUT) === 0) {
      return '';
    }

    return (string) fread($stream, 1);
  }

  /**
   * Reads the remaining bytes of a UTF-8 character whose first byte is a key.
   *
   * A key is read 1 byte at a time by readKey(), so a multibyte character left
   * unread would reach the next widget as stray bytes. A byte that cannot
   * lead a UTF-8 character is read alone.
   *
   * @param string $key
   *   A key returned by readKey().
   */
  protected function readCharacterRest(string $key): void {
    if (strlen($key) !== 1) {
      return;
    }

    $byte = ord($key);
    $rest = match (TRUE) {
      $byte >= 0xC2 && $byte <= 0xDF => 1,
      $byte >= 0xE0 && $byte <= 0xEF => 2,
      $byte >= 0xF0 && $byte <= 0xF4 => 3,
      default => 0,
    };

    $stream = $this->input ?? STDIN;

    // A Latin-1 terminal sends an accented letter as 1 byte that reads as a
    // lead byte, so a missing byte ends the read instead of blocking.
    while ($rest > 0 && $this->readSequenceByte($stream) !== '') {
      $rest--;
    }
  }

  /**
   * Checks whether a key leaves the widget without an answer.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE for the 2 cancel keys and for the end of the input stream.
   */
  protected function isCancelKey(string $key): bool {
    return in_array($key, ['ctrl-c', 'escape', 'eof'], TRUE);
  }

  /**
   * Checks whether a key types into an input buffer or moves its cursor.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE for a printable character, the space and the keys editInput()
   *   moves or deletes with.
   */
  protected function isEditKey(string $key): bool {
    if ($this->typedCharacter($key) !== NULL) {
      return TRUE;
    }

    return in_array($key, ['left', 'right', 'home', 'end', 'backspace', 'delete'], TRUE);
  }

  /**
   * Returns the character a key types into an input buffer.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return string|null
   *   ' ' for the space, the byte itself for a printable byte, or NULL for a
   *   key that types nothing.
   */
  protected function typedCharacter(string $key): ?string {
    return match (TRUE) {
      $key === 'space' => ' ',
      // Bytes 0x80-0xFF are typed characters, as printable ASCII is, so a
      // UTF-8 character read 1 byte per readKey() call accumulates in the
      // buffer.
      strlen($key) === 1 && ord($key) >= 32 => $key,
      default => NULL,
    };
  }

  /**
   * Applies a key to an input buffer split at the cursor.
   *
   * Moving and deleting step over 1 character, as firstCluster() and
   * lastCluster() measure it.
   *
   * @param string $key
   *   A key name returned by readKey().
   * @param string $before
   *   The buffer before the cursor.
   * @param string $after
   *   The buffer from the cursor on.
   * @param bool $is_replacing
   *   TRUE to replace the whole buffer with a typed character instead of
   *   inserting it at the cursor.
   *
   * @return array{string, string}
   *   The buffer before and from the cursor once the key is applied. A key
   *   that does not edit leaves both unchanged.
   */
  protected function editInput(string $key, string $before, string $after, bool $is_replacing = FALSE): array {
    $typed = $this->typedCharacter($key);

    if ($typed !== NULL) {
      return $is_replacing ? [$typed, ''] : [$before . $typed, $after];
    }

    $last = $this->lastCluster($before);
    $next = $this->firstCluster($after);

    return match (TRUE) {
      $key === 'left' => [substr($before, 0, strlen($before) - strlen($last)), $last . $after],
      $key === 'right' => [$before . $next, substr($after, strlen($next))],
      $key === 'home' => ['', $before . $after],
      $key === 'end' => [$before . $after, ''],
      $key === 'backspace' => [substr($before, 0, strlen($before) - strlen($last)), $after],
      $key === 'delete' => [$before, substr($after, strlen($next))],
      default => [$before, $after],
    };
  }

  /**
   * Puts the terminal into raw mode and saves the settings it replaces.
   *
   * Leaves prevTty NULL when an input stream is injected or stdin is not a
   * TTY.
   */
  protected function setupTty(): void {
    $this->prevTty = $this->input === NULL ? (shell_exec('stty -g 2>' . static::NULL_DEVICE) ?: NULL) : NULL;

    if ($this->prevTty !== NULL) {
      // @codeCoverageIgnoreStart
      $this->prevTty = trim($this->prevTty);
      $this->enterRawMode();
      $this->hideCursor();
      // @codeCoverageIgnoreEnd
    }
  }

  /**
   * Restores the terminal settings saved by setupTty() and shows the cursor.
   */
  protected function teardownTty(): void {
    if ($this->prevTty !== NULL) {
      // @codeCoverageIgnoreStart
      $this->restoreTty($this->prevTty);
      $this->showCursor();
      $this->prevTty = NULL;
      // @codeCoverageIgnoreEnd
    }
  }

  /**
   * Renders the input of a text or suggest widget with its cursor.
   *
   * An untouched default draws in 'input_default', any other buffer in
   * 'white', and an empty buffer shows $placeholder. The cursor is a block
   * after the buffer, or the character under it drawn in 'input_cursor'. That
   * style draws nothing with ANSI off, so the block goes before the character.
   *
   * @param string $before
   *   The buffer before the cursor.
   * @param string $after
   *   The buffer from the cursor on.
   * @param bool $is_default_untouched
   *   TRUE while the buffer holds the seeded default and no key has edited
   *   it or moved its cursor.
   * @param string $placeholder
   *   Text shown while the buffer is empty.
   *
   * @return string
   *   The styled input, without a gutter.
   */
  protected function renderInput(string $before, string $after, bool $is_default_untouched, string $placeholder): string {
    $block = $this->color('█', 'cyan');

    if ($before === '' && $after === '') {
      return $this->color($placeholder, 'gray') . $block;
    }

    $style = $is_default_untouched ? 'input_default' : 'white';

    // The buffer holds bytes as typed, and a paste can put a control
    // character among them.
    $before = $this->color($this->printable($before), $style);
    $after = $this->printable($after);

    if ($after === '') {
      return $before . $block;
    }

    $next = $this->firstCluster($after);
    $rest = $this->color(substr($after, strlen($next)), $style);

    if ($this->cfgColors['input_cursor'] === '') {
      return $before . $block . $next . $rest;
    }

    return $before . $this->color($next, 'input_cursor') . $rest;
  }

}

/**
 * Asks for a line of text.
 *
 * @prompty-module text
 * @prompty-requires input
 */
trait PromptyTextTrait {

  /**
   * Renders a text input widget, returning the user's input string.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param string $default
   *   Pre-filled value seeded into the input buffer. The first printable key
   *   replaces it, and any other key leaves it in the buffer to edit. It is
   *   the answer when it is submitted unedited or no input is read.
   * @param string $placeholder
   *   Placeholder text shown when the input is empty. It is never the answer.
   * @param string $description
   *   Optional description rendered below the label.
   * @param string $help
   *   Optional help rendered below the input while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It is trimmed, and an
   *   empty result resolves to $default.
   * @param callable|null $transform
   *   Optional transform. Receives the answer string and returns the string
   *   the widget answers with.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with. Checked after $transform and before $validate.
   * @param callable|null $validate
   *   Optional validator. Receives the answer string and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return string|null
   *   The entered string, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When a discovered value, or the default answered without input, is
   *   blank while $required is set, or fails $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   */
  public static function text(
    string $label,
    string $default = '',
    string $placeholder = '',
    string $description = '',
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?string {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];
    $plain_label = $label;

    /** @var string $default */
    $default = $p->previousAnswer($ctx, $default, is_string(...));
    $default = $p->printable($default);
    $placeholder = $p->printable($placeholder);
    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;
    $resolved_display = NULL;
    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($resolved !== NULL || !$p->cfgIsInteractive) {
      /** @var int|float|string|bool|null $resolved */
      $resolved_display = trim($p->printable((string) $resolved));

      if ($resolved_display === '') {
        $resolved_display = $default;
      }

      // Transform and validate before raw mode is entered, so a rejected value
      // cannot leave the terminal unrestored.
      $resolved_display = $p->printable($p->transformString($plain_label, $transform, $resolved_display));
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $resolved_display, $results, fn(string $error): array => $p->renderFailed($label, $resolved_display, $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    if ($resolved_display !== NULL) {
      $open = $p->settleOpen($resolved_display, $open);
      $p->printLines($p->renderCompleted($label, $resolved_display, $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $resolved_display;
    }

    $render_active = function (string $before, string $after, bool $is_default_untouched, ?string $error) use ($p, $label, $placeholder, $description, $help, $depth, $open): array {
      $display = $p->renderInput($before, $after, $is_default_untouched, $placeholder);

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);
        $lines = array_merge($lines, $p->wrap($p->bar() . $p->cfgSpacing['indent'], $display, $p->bar() . $p->cfgSpacing['indent']));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('text'));
        $lines[] = $p->bar();

        return $lines;
      }

      $body_prefix = $p->bodyPrefix($depth, $open);

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);
      $lines = array_merge($lines, $p->wrap($p->bar() . $body_prefix, $display, $p->bar() . $body_prefix));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('text', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $before = $default;
    $after = '';
    // An answer replayed by stepping back is edited, not replaced.
    $is_default_untouched = $default !== '' && !is_string($ctx['previous'] ?? NULL);
    $error = NULL;
    $line_count = $p->printLines($render_active($before, $after, $is_default_untouched, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, $before . $after, $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $value = $p->printable($before . $after);
        $display = $p->printable($p->transformString($plain_label, $transform, $value));
        $error = $p->validateAnswer($plain_label, $required, $validate, $display, $results);

        if ($error === NULL) {
          $p->recordInput($value);
          $open = $p->settleOpen($display, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $display, $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $display;
        }

        $line_count = $p->redraw($line_count, $render_active($before, $after, $is_default_untouched, $error));

        continue;
      }

      $previous = $before . $after;
      [$before, $after] = $p->editInput($key, $before, $after, $is_default_untouched);

      if ($p->isEditKey($key)) {
        $is_default_untouched = FALSE;
      }

      if ($before . $after !== $previous) {
        $error = NULL;
      }

      $line_count = $p->redraw($line_count, $render_active($before, $after, $is_default_untouched, $error));
    }
  }

}

/**
 * Asks for 1 option.
 *
 * Holds the option checks and the scrolling every option list draws with.
 *
 * @prompty-module select
 * @prompty-requires input
 */
trait PromptySelectTrait {

  /**
   * Renders a single-select widget, returning the chosen option key.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string> $options
   *   Map of option key to display label. Must not be empty.
   * @param string $default
   *   Option key to focus initially. An empty string focuses the first option;
   *   anything else must be a key of $options.
   * @param string $description
   *   Optional description rendered below the label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint text.
   * @param int|null $scroll
   *   Options drawn at once; the window shifts to keep the focused option in
   *   view. 0 draws every option, and NULL uses the configured value.
   * @param string $help
   *   Optional help rendered below the options while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. Must be a key of
   *   $options. A blank value is rejected: a single choice has no answer that
   *   means "nothing chosen".
   * @param callable|null $transform
   *   Optional transform. Receives the selected option key and returns the
   *   string the widget answers with. The completed line shows the option
   *   label for a key of $options, and the string itself for any other value.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with. Checked after $transform and before $validate. A
   *   selected key is never blank, so only a transformed answer can fail.
   * @param callable|null $validate
   *   Optional validator. Receives the selected option key and the flow
   *   results collected so far, and returns NULL when the answer is valid or
   *   an error message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return string|null
   *   The selected option key, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty, a default or discovered value is not a key of
   *   $options, $scroll is negative, or the answer resolved without input is
   *   blank while $required is set, or fails $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   */
  public static function select(
    string $label,
    array $options = [],
    string $default = '',
    string $description = '',
    array $hints = [],
    ?int $scroll = NULL,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?string {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    $plain_label = $label;

    // Validate before raw mode is entered, so a rejected call cannot leave
    // the terminal unrestored.
    $p->assertDeclaredOptions($label, $options);
    /** @var string $default */
    $default = $p->previousAnswer($ctx, $default, fn(mixed $answer): bool => is_string($answer) && array_key_exists($answer, $options));
    $default_key = $default === '' ? NULL : $p->assertOptionKey('Default', $label, $default, $options);
    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;
    $resolved_key = $resolved === NULL ? NULL : $p->assertOptionKey('Discovered', $label, $resolved, $options);
    $visible = $p->visibleOptions($label, $scroll, count($options));
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];

    if ($resolved_key === NULL && !$p->cfgIsInteractive) {
      $resolved_key = $default_key ?? $p->optionKeys($options)[0];
    }

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($resolved_key !== NULL) {
      $resolved_key = $p->transformString($plain_label, $transform, $resolved_key);
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $resolved_key, $results, fn(string $error): array => $p->renderFailed($label, $p->optionDisplay($resolved_key, $options), $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    $option_keys = $p->optionKeys($options);
    $option_labels = array_map($p->printable(...), array_values($options));
    $ordered_hints = array_map(fn(string $key) => $hints[$key] ?? '', $option_keys);

    if ($resolved_key !== NULL) {
      $open = $p->settleOpen($resolved_key, $open);
      $p->printLines($p->renderCompleted($label, $p->optionDisplay($resolved_key, $options), $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $resolved_key;
    }

    $render_active = function (int $focused, int $first, ?string $error) use ($p, $label, $option_labels, $description, $ordered_hints, $help, $visible, $depth, $open): array {
      $window = array_slice($option_labels, $first, $visible, TRUE);
      $rows = [];

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);

        foreach ($window as $index => $option) {
          $is_focused = $index === $focused;
          $radio = $p->color($p->cfgSymbols[$is_focused ? 'radio_on' : 'radio_off'], $is_focused ? 'green' : 'dim');
          $text = $is_focused ? $option : $p->color($option, 'dim');

          $rows = array_merge($rows, $p->wrap($p->bar() . $p->pointer($is_focused) . $radio . ' ', $text, $p->bar() . $p->pad($p->pointer(FALSE) . $radio . ' ')));

          if ($is_focused && ($ordered_hints[$index] ?? '') !== '') {
            $rows = array_merge($rows, $p->renderHint($ordered_hints[$index]));
          }
        }

        $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($option_labels)));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('select'));
        $lines[] = $p->bar();

        return $lines;
      }

      $body_prefix = $p->bodyPrefix($depth, $open);

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);

      foreach ($window as $index => $option) {
        $is_focused = $index === $focused;
        $radio = $p->color($p->cfgSymbols[$is_focused ? 'radio_on' : 'radio_off'], $is_focused ? 'green' : 'dim');
        $text = $is_focused ? $option : $p->color($option, 'dim');

        $rows = array_merge($rows, $p->wrap($p->bar() . $body_prefix . $p->pointer($is_focused) . $radio . ' ', $text, $p->bar() . $body_prefix . $p->pad($p->pointer(FALSE) . $radio . ' ')));

        if ($is_focused && ($ordered_hints[$index] ?? '') !== '') {
          $rows = array_merge($rows, $p->renderHint($ordered_hints[$index], $depth, $open));
        }
      }

      $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($option_labels), $depth, $open));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('select', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $focused = 0;

    if ($default_key !== NULL) {
      // The default was checked against the same keys, so it is always found.
      $focused = (int) array_search($default_key, $option_keys, TRUE);
    }

    $error = NULL;
    $first = $p->scrollWindow(0, $focused, $visible);
    $line_count = $p->printLines($render_active($focused, $first, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, $option_labels[$focused], $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $selected_key = $p->transformString($plain_label, $transform, $option_keys[$focused]);
        $error = $p->validateAnswer($plain_label, $required, $validate, $selected_key, $results);

        if ($error === NULL) {
          $p->recordInput($option_keys[$focused]);
          $open = $p->settleOpen($selected_key, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $p->optionDisplay($selected_key, $options), $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $selected_key;
        }

        $line_count = $p->redraw($line_count, $render_active($focused, $first, $error));

        continue;
      }

      $previous = $focused;

      if ($key === 'up' || $key === 'left') {
        $focused = ($focused - 1 + count($option_labels)) % count($option_labels);
      }
      elseif ($key === 'down' || $key === 'right') {
        $focused = ($focused + 1) % count($option_labels);
      }

      if ($focused !== $previous) {
        $error = NULL;
      }

      $first = $p->scrollWindow($first, $focused, $visible);
      $line_count = $p->redraw($line_count, $render_active($focused, $first, $error));
    }
  }

  /**
   * Rejects a widget declared without options.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty.
   */
  protected function assertDeclaredOptions(string $label, array $options): void {
    if ($options === []) {
      throw new \InvalidArgumentException($this->printable(sprintf('No options declared for "%s". Provide at least one option.', $label)));
    }
  }

  /**
   * Validates a supplied value against a widget's declared options.
   *
   * @param string $parameter
   *   The parameter that supplied the value, capitalized, opening the error
   *   message: 'Discovered' or 'Default'.
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param mixed $value
   *   The supplied value.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return string
   *   The supplied value as a trimmed option key.
   *
   * @throws \InvalidArgumentException
   *   When the value is not a key of $options.
   */
  protected function assertOptionKey(string $parameter, string $label, mixed $value, array $options): string {
    $key = is_scalar($value) ? trim((string) $value) : get_debug_type($value);

    if (!array_key_exists($key, $options)) {
      $available = $options === [] ? 'none' : implode(', ', $this->optionKeys($options));

      throw new \InvalidArgumentException($this->printable(sprintf('%s value "%s" for "%s" is not a valid option. Available options: %s.', $parameter, $key, $label, $available)));
    }

    return $key;
  }

  /**
   * Lists a widget's option keys as strings.
   *
   * PHP casts a canonical decimal-integer string array key to an int, so
   * array_keys() over options such as ['10' => 'Table 10'] yields ints.
   *
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return list<string>
   *   The option keys in declaration order.
   */
  protected function optionKeys(array $options): array {
    return array_map(strval(...), array_keys($options));
  }

  /**
   * Returns the text the completed line shows for a single answer key.
   *
   * @param string $key
   *   The answer key.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return string
   *   The option label for a key of $options, or the key itself.
   */
  protected function optionDisplay(string $key, array $options): string {
    return array_key_exists($key, $options) ? $options[$key] : $key;
  }

  /**
   * Resolves how many of a widget's options are drawn at once.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param int|null $scroll
   *   The widget's scroll size, or NULL to use the configured one.
   * @param int $count
   *   The number of declared options.
   *
   * @return int
   *   The number of options to draw, at most $count.
   *
   * @throws \InvalidArgumentException
   *   When the scroll size is negative.
   */
  protected function visibleOptions(string $label, ?int $scroll, int $count): int {
    $scroll ??= $this->cfgScroll;
    $this->assertScroll($scroll, $label);

    return $scroll === 0 ? $count : min($scroll, $count);
  }

  /**
   * Moves a window of options so that it contains the focused option.
   *
   * @param int $first
   *   Index of the first option in the window.
   * @param int $focused
   *   Index of the focused option.
   * @param int $visible
   *   The number of options in the window.
   *
   * @return int
   *   Index of the first option in the moved window. It changes only when the
   *   focused option is outside the window.
   */
  protected function scrollWindow(int $first, int $focused, int $visible): int {
    if ($focused < $first) {
      return $focused;
    }

    if ($focused >= $first + $visible) {
      return $focused - $visible + 1;
    }

    return $first;
  }

  /**
   * Returns the pointer gutter shown before an option's indicator.
   *
   * Marks the focused row independently of the selection state, so it stays
   * distinguishable even when it is already checked.
   *
   * @param bool $is_focused
   *   Whether this option is the focused one.
   *
   * @return string
   *   The styled pointer when focused, or equal-width padding when not,
   *   followed by a separating space.
   */
  protected function pointer(bool $is_focused): string {
    return ($is_focused ? $this->color($this->cfgSymbols['pointer'], 'cyan') : ' ') . ' ';
  }

  /**
   * Frames a window of option rows with the count hidden on each side.
   *
   * Both indicator rows are drawn while the list is windowed, blank on a side
   * with nothing hidden, so the widget keeps its height as the window moves.
   *
   * @param array<int, string> $rows
   *   The rendered rows of the options in the window, hints included.
   * @param int $first
   *   Index of the first option in the window.
   * @param int $visible
   *   The number of options in the window.
   * @param int $count
   *   The number of declared options.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows between the indicators, or the rows alone when every option is
   *   in the window.
   */
  protected function renderScrollWindow(array $rows, int $first, int $visible, int $count, int $depth = 0, array $open = []): array {
    if ($visible >= $count) {
      return $rows;
    }

    $prefix = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : '');
    $indicator = fn(string $symbol, int $hidden): string => $hidden > 0
      ? $prefix . $this->pointer(FALSE) . $this->color($this->cfgSymbols[$symbol] . ' ' . $hidden . ' ' . $this->label('more'), 'dim')
      : $prefix;

    return [
      $indicator('scroll_up', $first),
      ...$rows,
      $indicator('scroll_down', $count - $first - $visible),
    ];
  }

}

/**
 * Asks for any number of options, and orders the answer.
 *
 * @prompty-module multiselect
 * @prompty-requires input select
 */
trait PromptyMultiselectTrait {

  /**
   * Renders a multi-select widget, returning an array of chosen option keys.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string> $options
   *   Map of option key to display label. Must not be empty.
   * @param list<int|string> $default
   *   Option keys pre-checked when the widget is rendered interactively, and
   *   the answer when it is not. Every entry must be a key of $options; an
   *   empty list pre-checks nothing.
   * @param string $description
   *   Optional description rendered below the label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint text.
   * @param int|null $scroll
   *   Options drawn at once; the window shifts to keep the focused option in
   *   view, and opens on the first pre-checked option. 0 draws every option,
   *   and NULL uses the configured value.
   * @param string|\Closure $order
   *   The order of the answered keys. 'options' follows $options. 'default'
   *   puts the keys of $default first, in $default order, then the rest in
   *   option order. 'selection' follows the order the keys were checked, with
   *   $default checked first; a discovered value keeps the order it gives.
   *   A closure is a comparator, as for usort(): it receives 2 option keys
   *   and returns an int. Keys it ranks equal keep the 'selection' order.
   * @param string $help
   *   Optional help rendered below the options while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. Every entry must be a
   *   key of $options. A blank value selects nothing.
   * @param callable|null $transform
   *   Optional transform. Receives the list of selected option keys and
   *   returns the list of strings the widget answers with. The completed line
   *   shows the option label for each key of $options, and the string itself
   *   for any other entry.
   * @param bool|string $required
   *   TRUE to reject an empty selection with the 'required' label, or the
   *   message to reject it with. Checked after $transform and before
   *   $validate.
   * @param callable|null $validate
   *   Optional validator. Receives the list of selected option keys and the
   *   flow results collected so far, and returns NULL when the answer is valid
   *   or an error message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return list<string>|null
   *   The selected option keys, deduplicated and in $order, or NULL when the
   *   widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty, a default or discovered entry is not a key of
   *   $options, $scroll is negative, $order is not a known order, or the
   *   answer resolved without input is empty while $required is set, or fails
   *   $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a list of strings, an
   *   $order closure returns anything other than an int, or $validate returns
   *   neither NULL nor a string.
   */
  public static function multiselect(
    string $label,
    array $options = [],
    array $default = [],
    string $description = '',
    array $hints = [],
    ?int $scroll = NULL,
    string|\Closure $order = 'options',
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?array {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    $plain_label = $label;

    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;

    // An environment variable holds 1 string, so several answers arrive
    // comma-separated, and a scalar from either source is split the same way.
    // A list is taken as given, so it can select an option key with a comma.
    if (is_scalar($resolved)) {
      $resolved = explode(',', (string) $resolved);
    }

    // Validate before raw mode is entered, so a rejected call cannot leave
    // the terminal unrestored.
    $p->assertDeclaredOptions($label, $options);
    /** @var list<int|string> $default */
    $default = $p->previousAnswer($ctx, $default, fn(mixed $answer): bool => is_array($answer) && array_is_list($answer) && $answer === array_values(array_filter($answer, fn(mixed $key): bool => is_string($key) && array_key_exists($key, $options))));
    $default_keys = $p->assertOptionKeys('Default', $label, $default, $options);
    $resolved_keys = $resolved === NULL ? NULL : $p->assertOptionKeys('Discovered', $label, $resolved, $options);
    $visible = $p->visibleOptions($label, $scroll, count($options));
    $p->assertOrder($order, $label);
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];

    if ($resolved_keys === NULL && !$p->cfgIsInteractive) {
      $resolved_keys = $default_keys;
    }

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($resolved_keys !== NULL) {
      $resolved_keys = $p->orderKeys($plain_label, $resolved_keys, $order, $options, $default_keys);
      $resolved_keys = $p->transformKeys($plain_label, $transform, $resolved_keys);
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $resolved_keys, $results, fn(string $error): array => $p->renderFailed($label, $p->optionsDisplay($resolved_keys, $options), $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    $option_keys = $p->optionKeys($options);
    $option_labels = array_map($p->printable(...), array_values($options));
    $ordered_hints = array_map(fn(string $key) => $hints[$key] ?? '', $option_keys);

    if ($resolved_keys !== NULL) {
      $open = $p->settleOpen($resolved_keys, $open);
      $p->printLines($p->renderCompleted($label, $p->optionsDisplay($resolved_keys, $options), $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $resolved_keys;
    }

    $render_active = function (int $focused, array $checked, int $first, ?string $error) use ($p, $label, $option_labels, $description, $ordered_hints, $help, $visible, $depth, $open): array {
      $window = array_slice($option_labels, $first, $visible, TRUE);
      $rows = [];

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);

        foreach ($window as $index => $option) {
          $is_checked = $checked[$index] ?? FALSE;
          $is_focused = $index === $focused;
          $check = $p->color($p->cfgSymbols[$is_checked ? 'check_on' : 'check_off'], $is_focused || $is_checked ? 'green' : 'dim');
          $text = $is_focused || $is_checked ? $option : $p->color($option, 'dim');

          $rows = array_merge($rows, $p->wrap($p->bar() . $p->pointer($is_focused) . $check . ' ', $text, $p->bar() . $p->pad($p->pointer(FALSE) . $check . ' ')));

          if ($is_focused && ($ordered_hints[$index] ?? '') !== '') {
            $rows = array_merge($rows, $p->renderHint($ordered_hints[$index]));
          }
        }

        $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($option_labels)));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('multiselect'));
        $lines[] = $p->bar();

        return $lines;
      }

      $body_prefix = $p->bodyPrefix($depth, $open);

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);

      foreach ($window as $index => $option) {
        $is_checked = $checked[$index] ?? FALSE;
        $is_focused = $index === $focused;
        $check = $p->color($p->cfgSymbols[$is_checked ? 'check_on' : 'check_off'], $is_focused || $is_checked ? 'green' : 'dim');
        $text = $is_focused || $is_checked ? $option : $p->color($option, 'dim');

        $rows = array_merge($rows, $p->wrap($p->bar() . $body_prefix . $p->pointer($is_focused) . $check . ' ', $text, $p->bar() . $body_prefix . $p->pad($p->pointer(FALSE) . $check . ' ')));

        if ($is_focused && ($ordered_hints[$index] ?? '') !== '') {
          $rows = array_merge($rows, $p->renderHint($ordered_hints[$index], $depth, $open));
        }
      }

      $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($option_labels), $depth, $open));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('multiselect', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $focused = 0;

    // A window that opened at the top could hide every pre-checked option, so
    // it opens on the first one. A list drawn in full keeps focus at the top.
    if ($visible < count($option_keys) && $default_keys !== []) {
      $focused = (int) array_search($p->orderKeys($plain_label, $default_keys, 'options', $options, [])[0], $option_keys, TRUE);
    }

    $checked = array_map(fn(string $key): bool => in_array($key, $default_keys, TRUE), $option_keys);
    // Checked keys in the order they were checked, with the default first.
    $selection = $default_keys;
    $error = NULL;
    $first = $p->scrollWindow(0, $focused, $visible);
    $line_count = $p->printLines($render_active($focused, $checked, $first, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, '', $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $ordered_keys = $p->orderKeys($plain_label, $selection, $order, $options, $default_keys);
        $selected_keys = $p->transformKeys($plain_label, $transform, $ordered_keys);
        $error = $p->validateAnswer($plain_label, $required, $validate, $selected_keys, $results);

        if ($error === NULL) {
          $p->recordInput($ordered_keys);
          $open = $p->settleOpen($selected_keys, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $p->optionsDisplay($selected_keys, $options), $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $selected_keys;
        }

        $line_count = $p->redraw($line_count, $render_active($focused, $checked, $first, $error));

        continue;
      }

      $previous = $checked;

      if ($key === 'space') {
        $checked[$focused] = !$checked[$focused];
        $selection = array_values(array_diff($selection, [$option_keys[$focused]]));

        if ($checked[$focused]) {
          $selection[] = $option_keys[$focused];
        }
      }
      elseif ($key === 'up' || $key === 'left') {
        $focused = ($focused - 1 + count($option_labels)) % count($option_labels);
      }
      elseif ($key === 'down' || $key === 'right') {
        $focused = ($focused + 1) % count($option_labels);
      }

      if ($checked !== $previous) {
        $error = NULL;
      }

      $first = $p->scrollWindow($first, $focused, $visible);
      $line_count = $p->redraw($line_count, $render_active($focused, $checked, $first, $error));
    }
  }

  /**
   * Validates supplied multiselect values against the declared options.
   *
   * Entries that are empty after trimming are dropped, so an empty value and a
   * trailing comma both mean "nothing selected". Surviving entries are checked
   * for membership and returned in the order given, each at its first
   * position.
   *
   * @param string $parameter
   *   The parameter that supplied the value, capitalized, opening the error
   *   message: 'Discovered' or 'Default'.
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param mixed $value
   *   The supplied value: a list of option keys, or a single option key.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return list<string>
   *   The selected option keys, deduplicated and in the order given.
   *
   * @throws \InvalidArgumentException
   *   When any entry is not a key of $options.
   */
  protected function assertOptionKeys(string $parameter, string $label, mixed $value, array $options): array {
    $entries = is_array($value) ? $value : [$value];
    $selected = [];

    foreach ($entries as $entry) {
      if (is_scalar($entry) && trim((string) $entry) === '') {
        continue;
      }

      $selected[] = $this->assertOptionKey($parameter, $label, $entry, $options);
    }

    return array_values(array_unique($selected));
  }

  /**
   * Rejects a multiselect answer order that is not known.
   *
   * @param string|\Closure $order
   *   The order to check. A closure is always accepted.
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   *
   * @throws \InvalidArgumentException
   *   When $order is a string other than 'options', 'default' or 'selection'.
   */
  protected function assertOrder(string|\Closure $order, string $label): void {
    if (is_string($order) && !in_array($order, ['options', 'default', 'selection'], TRUE)) {
      throw new \InvalidArgumentException($this->printable(sprintf('Order "%s" for "%s" is not valid. Use "options", "default" or "selection".', $order, $label)));
    }
  }

  /**
   * Arranges selected multiselect keys in an answer order.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param list<string> $keys
   *   The selected option keys, in the order they were selected.
   * @param string|\Closure $order
   *   One of 'options', 'default' or 'selection', or a comparator closure.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   * @param list<string> $default_keys
   *   The default option keys, in default order.
   *
   * @return list<string>
   *   The selected keys in $order.
   *
   * @throws \UnexpectedValueException
   *   When a comparator returns anything other than an int.
   */
  protected function orderKeys(string $label, array $keys, string|\Closure $order, array $options, array $default_keys): array {
    if ($order instanceof \Closure) {
      // usort() is stable, so keys the comparator ranks equal keep the order
      // they were selected in.
      usort($keys, function (string $a, string $b) use ($label, $order): int {
        $result = $order($a, $b);

        if (!is_int($result)) {
          $this->teardownTty();

          throw new \UnexpectedValueException($this->printable(sprintf('Order for "%s" returned %s. An order closure compares 2 option keys and returns an int, as for usort().', $label, get_debug_type($result))));
        }

        return $result;
      });

      return $keys;
    }

    $in_options = array_values(array_filter($this->optionKeys($options), fn(string $key): bool => in_array($key, $keys, TRUE)));

    return match ($order) {
      'selection' => $keys,
      'default' => [
        ...array_values(array_filter($default_keys, fn(string $key): bool => in_array($key, $keys, TRUE))),
        ...array_values(array_filter($in_options, fn(string $key): bool => !in_array($key, $default_keys, TRUE))),
      ],
      default => $in_options,
    };
  }

  /**
   * Returns the text the completed line shows for a list of answer keys.
   *
   * @param list<string> $keys
   *   The answer keys.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return string
   *   The comma-separated labels, or the 'none' label for an empty list.
   */
  protected function optionsDisplay(array $keys, array $options): string {
    if ($keys === []) {
      return $this->label('none');
    }

    return implode(', ', array_map(fn(string $key): string => $this->optionDisplay($key, $options), $keys));
  }

}

/**
 * Asks for text, and suggests the options that match it.
 *
 * @prompty-module suggest
 * @prompty-requires input select
 */
trait PromptySuggestTrait {

  /**
   * Renders a text input that suggests matching options as the user types.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure that receives the typed text and returns
   *   the suggestions for it. A list is filtered to the entries that contain
   *   the typed text, ignoring case; its keys are ignored. A closure's return
   *   value is drawn as given: a value that is not an array suggests nothing,
   *   and entries that are not scalar are skipped. A list must not be empty.
   * @param string $default
   *   Pre-filled value seeded into the input buffer. The first printable key
   *   replaces it, and any other key leaves it in the buffer to edit. It is
   *   the answer when it is submitted unedited or no input is read.
   * @param string $placeholder
   *   Placeholder text shown when the input is empty. It is never the answer.
   * @param string $description
   *   Optional description rendered below the label.
   * @param int|null $scroll
   *   Suggestions drawn at once; the window shifts to keep the focused one in
   *   view. 0 draws every suggestion, and NULL uses the configured value.
   * @param string $help
   *   Optional help rendered below the suggestions while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It is trimmed, and an
   *   empty result resolves to $default. It need not be one of the
   *   suggestions.
   * @param callable|null $transform
   *   Optional transform. Receives the answer string and returns the string
   *   the widget answers with.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with.
   * @param callable|null $validate
   *   Optional validator. Receives the answer string and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return string|null
   *   The focused suggestion, or the typed text when no suggestion is focused,
   *   or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is an empty list, $scroll is negative, or the answer
   *   resolved without input is blank while $required is set or fails
   *   $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   */
  public static function suggest(
    string $label,
    array|\Closure $options = [],
    string $default = '',
    string $placeholder = '',
    string $description = '',
    ?int $scroll = NULL,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?string {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];
    $plain_label = $label;

    // Validate before raw mode is entered, so a rejected call cannot leave
    // the terminal unrestored.
    if (is_array($options)) {
      $p->assertDeclaredOptions($label, $options);
    }

    $p->assertScroll($scroll ?? $p->cfgScroll, $label);

    /** @var string $default */
    $default = $p->previousAnswer($ctx, $default, is_string(...));
    $default = $p->printable($default);
    $placeholder = $p->printable($placeholder);
    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;
    $resolved_display = NULL;
    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($resolved !== NULL || !$p->cfgIsInteractive) {
      /** @var int|float|string|bool|null $resolved */
      $resolved_display = trim($p->printable((string) $resolved));

      if ($resolved_display === '') {
        $resolved_display = $default;
      }

      $resolved_display = $p->printable($p->transformString($plain_label, $transform, $resolved_display));
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $resolved_display, $results, fn(string $error): array => $p->renderFailed($label, $resolved_display, $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    if ($resolved_display !== NULL) {
      $open = $p->settleOpen($resolved_display, $open);
      $p->printLines($p->renderCompleted($label, $resolved_display, $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $resolved_display;
    }

    $render_active = function (string $before, string $after, bool $is_default_untouched, array $matches, ?int $focused, int $first, int $visible, ?string $error) use ($p, $label, $placeholder, $description, $help, $depth, $open): array {
      $display = $p->renderInput($before, $after, $is_default_untouched, $placeholder);
      $body_prefix = $depth > 0 ? $p->bodyPrefix($depth, $open) : '';
      $rows = [];

      foreach (array_slice($matches, $first, $visible, TRUE) as $index => $match) {
        $is_focused = $index === $focused;
        $gutter = $p->bar() . $body_prefix . $p->pointer($is_focused);
        $rows = array_merge($rows, $p->wrap($gutter, $is_focused ? $match : $p->color($match, 'dim'), $p->bar() . $body_prefix . $p->pad($p->pointer(FALSE))));
      }

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);
        $lines = array_merge($lines, $p->wrap($p->bar() . $p->cfgSpacing['indent'], $display, $p->bar() . $p->cfgSpacing['indent']));
        $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($matches)));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('suggest'));
        $lines[] = $p->bar();

        return $lines;
      }

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);
      $lines = array_merge($lines, $p->wrap($p->bar() . $body_prefix, $display, $p->bar() . $body_prefix));
      $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($matches), $depth, $open));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('suggest', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $before = $default;
    $after = '';
    // An answer replayed by stepping back is edited, not replaced.
    $is_default_untouched = $default !== '' && !is_string($ctx['previous'] ?? NULL);
    $matches = $p->suggestMatches($options, $before);
    $visible = $p->visibleOptions($label, $scroll, count($matches));
    $focused = NULL;
    $first = 0;
    $error = NULL;
    $line_count = $p->printLines($render_active($before, $after, $is_default_untouched, $matches, $focused, $first, $visible, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, $focused !== NULL ? $matches[$focused] : $before . $after, $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $value = $p->printable($before . $after);
        $display = $focused !== NULL ? $matches[$focused] : $value;
        $display = $p->printable($p->transformString($plain_label, $transform, $display));
        $error = $p->validateAnswer($plain_label, $required, $validate, $display, $results);

        if ($error === NULL) {
          $p->recordInput($focused !== NULL ? $matches[$focused] : $value);
          $open = $p->settleOpen($display, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $display, $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $display;
        }

        $line_count = $p->redraw($line_count, $render_active($before, $after, $is_default_untouched, $matches, $focused, $first, $visible, $error));

        continue;
      }

      $typed = $before . $after;
      $previous_focus = $focused;

      // Focus steps through the matches and then back to none, so the typed
      // text can still be submitted as is.
      if ($key === 'down' && $matches !== []) {
        $focused = $focused === NULL ? 0 : ($focused + 1 < count($matches) ? $focused + 1 : NULL);
      }
      elseif ($key === 'up' && $matches !== []) {
        $focused = $focused === NULL ? count($matches) - 1 : ($focused > 0 ? $focused - 1 : NULL);
      }
      else {
        [$before, $after] = $p->editInput($key, $before, $after, $is_default_untouched);
      }

      if ($p->isEditKey($key)) {
        $is_default_untouched = FALSE;
      }

      $value = $before . $after;

      // A typed character can replace a default with the same text, so it
      // counts as a change even when $value is unchanged.
      if ($value !== $typed || $p->typedCharacter($key) !== NULL) {
        $matches = $p->suggestMatches($options, $value);
        $visible = $p->visibleOptions($label, $scroll, count($matches));
        $focused = NULL;
        $first = 0;
      }
      elseif ($focused !== NULL) {
        $first = $p->scrollWindow($first, $focused, $visible);
      }

      if ($value !== $typed || $focused !== $previous_focus) {
        $error = NULL;
      }

      $line_count = $p->redraw($line_count, $render_active($before, $after, $is_default_untouched, $matches, $focused, $first, $visible, $error));
    }
  }

  /**
   * Lists the suggestions for the typed text.
   *
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure returning them for the typed text.
   * @param string $typed
   *   The text in the input buffer.
   *
   * @return list<string>
   *   The matching suggestions as printable text, in the order given.
   */
  protected function suggestMatches(array|\Closure $options, string $typed): array {
    $typed = $this->printable($typed);

    if ($options instanceof \Closure) {
      $found = $options($typed);

      return is_array($found) ? array_values(array_map(fn(string|int|float|bool $entry): string => $this->printable((string) $entry), array_filter($found, is_scalar(...)))) : [];
    }

    $candidates = array_values(array_map($this->printable(...), $options));

    if ($typed === '') {
      return $candidates;
    }

    // A UTF-8 character typed 1 byte at a time leaves the buffer invalid until
    // its last byte arrives, and a /u pattern cannot be built from it.
    $pattern = preg_match('//u', $typed) === 1 ? '/' . preg_quote($typed, '/') . '/iu' : NULL;

    // Text that is not valid UTF-8 is compared byte by byte, folding ASCII
    // case only.
    return array_values(array_filter($candidates, function (string $candidate) use ($pattern, $typed): bool {
      $matched = $pattern === NULL ? FALSE : preg_match($pattern, $candidate);

      return $matched === FALSE ? stripos($candidate, (string) $typed) !== FALSE : $matched === 1;
    }));
  }

}

/**
 * Asks a yes or no question.
 *
 * @prompty-module confirm
 * @prompty-requires input
 */
trait PromptyConfirmTrait {

  /**
   * Renders a yes/no confirm widget, returning TRUE for yes and FALSE for no.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param bool $default
   *   The default selection (TRUE for yes, FALSE for no).
   * @param string $description
   *   Optional description rendered below the label.
   * @param bool $cancel_on_no
   *   Answer NULL instead of FALSE once the answer settles on no, after
   *   $transform and $validate. The widget draws its completed line, and a
   *   flow ends as cancelled.
   * @param string $help
   *   Optional help rendered below the answers while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. A boolean is taken as
   *   is; anything else must appear in the truthy or falsy list. A blank value
   *   is rejected: yes and no are the only answers.
   * @param callable|null $transform
   *   Optional transform. Receives the boolean answer and returns the boolean
   *   the widget answers with.
   * @param bool|string $required
   *   Accepted so every widget shares 1 signature. A boolean answer is never
   *   empty, so it has no effect.
   * @param callable|null $validate
   *   Optional validator. Receives the boolean answer and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return bool|null
   *   TRUE for yes and FALSE for no, or NULL when the widget is cancelled or
   *   answered no with $cancel_on_no.
   *
   * @throws \InvalidArgumentException
   *   When a discovered value appears in neither the truthy nor falsy list,
   *   or the answer resolved without input fails $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a boolean, or $validate
   *   returns neither NULL nor a string.
   */
  public static function confirm(
    string $label,
    bool $default = TRUE,
    string $description = '',
    bool $cancel_on_no = FALSE,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?bool {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    $plain_label = $label;

    /** @var list<string> $truthy */
    $truthy = $ctx['truthy'] ?? $p->cfgTruthy;
    /** @var list<string> $falsy */
    $falsy = $ctx['falsy'] ?? $p->cfgFalsy;
    /** @var bool $default */
    $default = $p->previousAnswer($ctx, $default, is_bool(...));

    // Validate before raw mode is entered, so a rejected value cannot leave
    // the terminal unrestored.
    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;
    $is_resolved_yes = $resolved === NULL ? NULL : $p->assertDiscoveredBool($label, $resolved, $truthy, $falsy);
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];

    if ($is_resolved_yes === NULL && !$p->cfgIsInteractive) {
      $is_resolved_yes = $default;
    }

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($is_resolved_yes !== NULL) {
      $is_resolved_yes = $p->transformBool($plain_label, $transform, $is_resolved_yes);
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $is_resolved_yes, $results, fn(string $error): array => $p->renderFailed($label, $is_resolved_yes ? $p->label('yes') : $p->label('no'), $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    if ($is_resolved_yes !== NULL) {
      $is_cancelling = $cancel_on_no && !$is_resolved_yes;
      // A cancelling answer ends the flow, so later steps' conditions stay
      // unevaluated.
      $open = $is_cancelling ? $open : $p->settleOpen($is_resolved_yes, $open);
      $p->printLines($p->renderCompleted($label, $is_resolved_yes ? $p->label('yes') : $p->label('no'), $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $is_cancelling ? NULL : $is_resolved_yes;
    }

    $render_active = function (bool $is_yes_focused, ?string $error) use ($p, $label, $description, $help, $depth, $open): array {
      $options_display = $is_yes_focused
        ? $p->color($p->cfgSymbols['radio_on'], 'green') . ' ' . $p->label('yes') . ' ' . $p->color($p->label('separator'), 'dim')
          . ' ' . $p->color($p->cfgSymbols['radio_off'], 'dim') . ' ' . $p->color($p->label('no'), 'dim')
        : $p->color($p->cfgSymbols['radio_off'], 'dim') . ' ' . $p->color($p->label('yes'), 'dim') . ' ' . $p->color($p->label('separator'), 'dim')
          . ' ' . $p->color($p->cfgSymbols['radio_on'], 'green') . ' ' . $p->label('no');

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);
        $lines = array_merge($lines, $p->wrap($p->bar() . $p->cfgSpacing['indent'], $options_display, $p->bar() . $p->cfgSpacing['indent']));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('confirm'));
        $lines[] = $p->bar();

        return $lines;
      }

      $body_prefix = $p->bodyPrefix($depth, $open);

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);
      $lines = array_merge($lines, $p->wrap($p->bar() . $body_prefix, $options_display, $p->bar() . $body_prefix));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('confirm', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $is_yes = $default;
    $error = NULL;
    $line_count = $p->printLines($render_active($is_yes, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, $is_yes ? $p->label('yes') : $p->label('no'), $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $answer = $p->transformBool($plain_label, $transform, $is_yes);
        $error = $p->validateAnswer($plain_label, $required, $validate, $answer, $results);

        if ($error === NULL) {
          $p->recordInput($is_yes);
          $is_cancelling = $cancel_on_no && !$answer;
          $open = $is_cancelling ? $open : $p->settleOpen($answer, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $answer ? $p->label('yes') : $p->label('no'), $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $is_cancelling ? NULL : $answer;
        }

        $line_count = $p->redraw($line_count, $render_active($is_yes, $error));

        continue;
      }

      $was_yes = $is_yes;

      if (in_array($key, ['left', 'right', 'up', 'down', 'tab'], TRUE)) {
        $is_yes = !$is_yes;
      }
      elseif ($key === 'y' || $key === 'Y') {
        $is_yes = TRUE;
      }
      elseif ($key === 'n' || $key === 'N') {
        $is_yes = FALSE;
      }

      if ($is_yes !== $was_yes) {
        $error = NULL;
      }

      $line_count = $p->redraw($line_count, $render_active($is_yes, $error));
    }
  }

}

/**
 * Waits for a key.
 *
 * @prompty-module pause
 * @prompty-requires input
 */
trait PromptyPauseTrait {

  /**
   * Draws a message and waits for a key before continuing.
   *
   * Any key continues, unless $enter_only is set. Escape and Ctrl+C cancel.
   * In non-interactive mode the widget continues without reading input.
   *
   * @param string $label
   *   The message shown to the user, such as "Press any key to continue".
   * @param string $description
   *   Optional description rendered below the message.
   * @param string $help
   *   Optional help rendered below the description while the widget waits.
   * @param bool $enter_only
   *   Continue only on Enter and ignore every other key.
   * @param bool $erase
   *   Erase the message once a key continues, instead of replacing it with a
   *   completed line.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return bool|null
   *   TRUE once a key continues, or NULL when the widget is cancelled.
   */
  public static function pause(
    string $label,
    string $description = '',
    string $help = '',
    bool $enter_only = FALSE,
    bool $erase = FALSE,
    ?array $ctx = NULL,
  ): ?bool {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    $finish = function (int $line_count) use ($p, $label, $erase, $depth, $open): bool {
      $open = $p->settleOpen(TRUE, $open);

      if ($erase) {
        $p->clearRows($line_count);

        return TRUE;
      }

      $completed = $p->renderLabel($label, 'completed', 'cyan', $depth, $open);
      $completed[] = $p->bar() . ($depth > 0 ? $p->bodyPrefix($depth, $open) : '');
      $p->redraw($line_count, $completed);

      return TRUE;
    };

    if (!$p->cfgIsInteractive) {
      return $finish(0);
    }

    if ($is_standalone) {
      $p->setupTty();
    }

    $body_prefix = $depth > 0 ? $p->bodyPrefix($depth, $open) : '';
    $gutter = $p->bar() . ($depth > 0 ? $body_prefix : $p->cfgSpacing['indent']);
    $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);

    // The description ends with a separator for an input line, which a pause
    // does not draw.
    $lines = array_merge($lines, $description !== '' ? array_slice($p->renderDescription($description, $depth, $open), 0, -1) : []);
    $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
    $lines = array_merge($lines, $p->renderLegend($enter_only ? 'pause_enter' : 'pause', $depth, $open));
    $lines[] = $p->bar() . $body_prefix;
    $line_count = $p->printLines($lines);

    try {
      while (TRUE) {
        // A pause asks nothing, so stepping back passes over it.
        $key = $p->readKey(is_asking: FALSE);

        if ($p->requestBack($key)) {
          return NULL;
        }

        if ($p->isCancelKey($key)) {
          $p->redraw($line_count, [
            ...$p->renderLabel($label, 'active', 'red', $depth, $open),
            $gutter . $p->color($p->label('cancelled'), 'red'),
            $p->bar() . $body_prefix,
          ]);

          return NULL;
        }

        if ($key === 'enter' || !$enter_only) {
          $p->readCharacterRest($key);

          return $finish($line_count);
        }
      }
    }
    finally {
      if ($is_standalone) {
        $p->teardownTty();
      }
    }
  }

}

/**
 * Draws the keys a widget accepts below it.
 *
 * @prompty-module legend
 */
trait PromptyLegendTrait {

  /**
   * Renders the keys a widget accepts, drawn like help.
   *
   * A segment whose label is blank is left out, so an empty label removes
   * that key from the legend. The back key is listed last, and only in a flow
   * step it can step back from.
   *
   * @param string $widget
   *   The widget type: text, select, multiselect, suggest, confirm, pause, or
   *   pause_enter for a pause that continues only on Enter.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered legend lines, or no lines when the legend is off.
   */
  protected function renderLegend(string $widget, int $depth = 0, array $open = []): array {
    if (!$this->cfgShowLegend) {
      return [];
    }

    $move = $this->label('legend_move') === '' ? '' : $this->cfgSymbols['legend_vertical'] . ' ' . $this->label('legend_move');
    $toggle = $this->label('legend_toggle') === '' ? '' : $this->cfgSymbols['legend_horizontal'] . ' ' . $this->label('legend_toggle');
    $enter = $this->label('legend_enter');

    $segments = match ($widget) {
      'select' => [$move, $enter],
      'multiselect' => [$move, $this->label('legend_space'), $enter],
      'suggest' => [$this->label('legend_type'), $move, $enter],
      'confirm' => [$toggle, $this->label('legend_yes_no'), $enter],
      'pause' => [$this->label('legend_any_key')],
      'pause_enter' => [$this->label('legend_continue')],
      default => [$enter],
    };

    if ($this->cfgBackKey !== '' && $this->label('legend_back') !== '' && $this->pending !== NULL && $this->backTarget() !== NULL) {
      $segments[] = str_replace('-', '+', $this->cfgBackKey) . ' ' . $this->label('legend_back');
    }

    $segments = array_filter($segments, fn(string $segment): bool => trim($segment) !== '');

    return $this->renderHelp(implode(' ' . $this->cfgSymbols['legend_separator'] . ' ', $segments), $depth, $open);
  }

}

/**
 * Runs the steps a flow builder declares, and draws them as a tree.
 *
 * @prompty-module flow
 * @prompty-requires input
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 * @phpstan-import-type PromptyFlowOptions from Prompty
 */
trait PromptyFlowTrait {

  /**
   * Tree connector tracking.
   *
   * @var array<int, bool>
   */
  protected array $open = [];

  /**
   * Starts a flow, returning the builder that declares and runs its steps.
   *
   * @return \AlexSkrypnyk\Prompty\PromptyFlow
   *   An empty flow.
   */
  public static function flow(): PromptyFlow {
    return new PromptyFlow(static::runFlow(...));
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
  protected function numberLabel(string $label, array $ctx): string {
    $label = parent::numberLabel($label, $ctx);

    if (!isset($ctx['number'])) {
      return $label;
    }

    /** @var string $number */
    $number = $ctx['number'];
    $suffix = is_int($ctx['total'] ?? NULL) ? sprintf($this->label('step_total'), (int) $number, $ctx['total']) : '(' . $number . ')';

    return $label . ' ' . $this->color($suffix, 'dim');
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
    $symbol = $this->color($this->cfgSymbols[$is_first ? 'intro' : 'section'], 'gray');

    $gutter = $this->bar() . $this->cfgSpacing['indent'];

    foreach (explode("\n", $title) as $index => $text_line) {
      $lines = array_merge($lines, $this->wrap(($index === 0 ? $symbol : $this->bar()) . $this->cfgSpacing['indent'], $this->color($this->printable($text_line), 'bold'), $gutter));
    }

    if ($description !== '') {
      foreach (explode("\n", $description) as $text_line) {
        $lines = array_merge($lines, $this->wrapIndented($gutter, $this->color($this->printable($text_line), 'dim'), $gutter));
      }
    }

    $lines[] = $this->bar();

    return $lines;
  }

  /**
   * Runs the steps a flow builder declared.
   *
   * Flow state and terminal state are restored on every exit path, including
   * when a step, condition or callback throws. An exception thrown while the
   * steps run draws the failed message below what the flow has drawn, then
   * is rethrown.
   *
   * @param list<array<string, mixed>> $steps
   *   The top-level steps, as PromptyFlow builds them.
   * @param PromptyFlowOptions $options
   *   The options PromptyFlow::run() documents.
   *
   * @return PromptyAnswers|null
   *   The answers keyed by step key, NULL for a skipped step, or NULL when
   *   the flow is cancelled.
   */
  protected static function runFlow(array $steps, array $options): ?array {
    [
      'intro' => $intro,
      'outro' => $outro,
      'cancelled' => $cancelled,
      'failed' => $failed,
      'numbering' => $numbering,
      'symbols_unicode' => $symbols_unicode,
      'symbols_ascii' => $symbols_ascii,
      'colors' => $colors,
      'spacing' => $spacing,
      'labels' => $labels,
      'unicode' => $unicode,
      'ansi' => $ansi,
      'env_prefix' => $env_prefix,
      'truthy' => $truthy,
      'falsy' => $falsy,
      'output' => $output,
      'interactive' => $interactive,
      'scroll' => $scroll,
      'width' => $width,
      'legend' => $legend,
      'back_key' => $back_key,
    ] = $options;

    $p = static::instance();
    $snapshot = NULL;

    if (is_string($numbering) && $numbering !== 'total') {
      throw new \InvalidArgumentException(sprintf('Numbering "%s" for "numbering" is not valid. Use TRUE to number steps, "total" to number them with the total, or FALSE for no numbers.', $numbering));
    }

    if ($symbols_unicode !== NULL
      || $symbols_ascii !== NULL
      || $colors !== NULL
      || $spacing !== NULL
      || $labels !== NULL
      || $unicode !== NULL
      || $ansi !== NULL
      || $env_prefix !== NULL
      || $truthy !== NULL
      || $falsy !== NULL
      || $output !== NULL
      || $interactive !== NULL
      || $scroll !== NULL
      || $width !== NULL
      || $legend !== NULL
      || $back_key !== NULL) {
      $snapshot = $p->snapshotConfig();
      static::configure($symbols_unicode, $symbols_ascii, $colors, $spacing, $labels, $unicode, $ansi, $env_prefix, $truthy, $falsy, $output, $interactive, $scroll, $width, $legend, $back_key);
    }

    $p->results = [];
    $p->rows = 0;
    $p->resetStepBack();
    static::$isInFlow = TRUE;

    try {
      $p->assertSteps($steps);

      $options = [
        'numbering' => $numbering,
      ];

      if ($p->cfgIsInteractive) {
        $p->setupTty();
      }

      if ($p->prevTty !== NULL) {
        // @codeCoverageIgnoreStart
        // Restore the terminal on a fatal error, which skips the finally
        // below. teardownTty() clears prevTty, so this is a no-op once the
        // finally has run.
        register_shutdown_function(function () use ($p): void {
          $p->teardownTty();
        });
        // @codeCoverageIgnoreEnd
      }

      $p->drawFlowMessage('intro', $intro);

      try {
        // Stepping back restarts the walk, which replays the steps before the
        // reopened one from their answers without drawing them.
        do {
          $p->results = [];
          $p->open = [];
          $p->hasDrawn = $intro !== NULL;
          $outcome = $p->walkFlow($steps, 0, $options, '');
        } while ($outcome === 'back');
      }
      catch (\Throwable $throwable) {
        // The walk marks a step drawn only once it returns, so the rows a
        // throwing step printed count too.
        if ($p->hasDrawn || $p->rows > 0) {
          $p->hasDrawn = TRUE;
          $p->drawFlowMessage('failed', $failed ?? $p->label('failed'));
        }

        throw $throwable;
      }

      if ($outcome === 'cancelled') {
        $p->drawFlowMessage('cancelled', $cancelled);

        return NULL;
      }

      $p->drawFlowMessage('outro', $outro);

      return $p->results;
    }
    finally {
      $p->teardownTty();
      $p->pending = NULL;
      $p->hasDrawn = FALSE;
      $p->rows = 0;
      $p->resetStepBack();
      static::$isInFlow = FALSE;

      if ($snapshot !== NULL) {
        $p->restoreConfig($snapshot);
      }
    }
  }

  /**
   * Draws a flow's intro, outro, cancelled or failed message.
   *
   * @param string $parameter
   *   The run() parameter the message came from: 'intro', 'outro',
   *   'cancelled' or 'failed'. 'intro' draws an intro banner, the others an
   *   outro banner, red for 'failed'.
   * @param string|callable|null $message
   *   The message, a callable that receives the answers so far and returns
   *   the message or NULL, or NULL to draw nothing.
   *
   * @throws \UnexpectedValueException
   *   When the callable returns anything other than a string or NULL.
   */
  protected function drawFlowMessage(string $parameter, string|callable|null $message): void {
    // A string that names a function is callable, so it is checked first.
    if ($message !== NULL && !is_string($message)) {
      $resolved = $message($this->results);

      if ($resolved !== NULL && !is_string($resolved)) {
        throw new \UnexpectedValueException(sprintf('The %s callable of a flow returned %s. It must return the text to draw, or NULL when it draws its own.', $parameter, get_debug_type($resolved)));
      }

      $message = $resolved;
    }

    if ($message === NULL) {
      return;
    }

    $this->printLines($parameter === 'intro' ? $this->renderIntro($message) : $this->renderOutro($message, !$this->hasDrawn, $parameter === 'failed' ? 'red' : 'green'));
  }

  /**
   * Rejects steps that cannot run with the flow's configuration.
   *
   * A step is looked up as its key uppercased behind the prefix, and the
   * prefix is a run option, so the name is checked when the flow starts.
   *
   * A parent process can set a name that is not a shell identifier, but a
   * shell cannot export it and most .env files cannot hold it. Such a step
   * could never be filled through either.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps, as PromptyFlow builds them.
   *
   * @throws \InvalidArgumentException
   *   When the name a step resolves through is not a valid variable name, or
   *   a note has a type that is not one of NOTE_TYPES.
   */
  protected function assertSteps(array $steps): void {
    foreach ($steps as $step) {
      if ($this->isSection($step)) {
        continue;
      }

      if ($this->isNote($step)) {
        // A closure type is checked when the note is drawn.
        if (is_string($step['__type'])) {
          $this->assertNoteType($step['__type']);
        }

        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      $name = $this->cfgEnvPrefix . strtoupper($key);

      // The name is checked rather than the key, so a prefix that cannot be
      // exported is caught as well as a key that cannot.
      if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
        throw new \InvalidArgumentException(sprintf('Step "%s" is looked up as the environment variable "%s", which cannot be exported. A variable name may hold only letters, digits and underscores, and may not start with a digit.', $key, $name));
      }

      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];
      $this->assertSteps($children);
    }
  }

  /**
   * Extracts the condition callback a flow step was declared with.
   *
   * @param array<string, mixed> $step
   *   A flow step array.
   *
   * @return callable|null
   *   The condition callback, or NULL when the step is unconditional.
   */
  protected function stepCondition(array $step): ?callable {
    $condition = $step['__condition'] ?? NULL;

    return is_callable($condition) ? $condition : NULL;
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
   * reached, so none reads an answer that has not been collected.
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
  protected function settleOpen(mixed $value, array $open): array {
    $pending = $this->pending;

    if ($pending === NULL) {
      return $open;
    }

    $results = $this->results;
    $results[(string) $pending['key']] = $value;

    $this->markOpen($pending['depth'], !$this->isAnyStepVisible($pending['rest'], $results));

    return $this->open;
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
    $this->printLines($this->renderSection($title, $description, !$this->hasDrawn));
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
   *   When a closure type returns a type that is not one of NOTE_TYPES.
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
    $type = $this->noteText('type', $note['__type'], sprintf('1 of: %s', implode(', ', static::NOTE_TYPES)));
    $this->assertNoteType($type);

    $this->printLines($this->renderNote($message, $type, $depth, $this->open));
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
  protected function skipSteps(array $steps): void {
    foreach ($steps as $step) {
      if ($this->isSection($step) || $this->isNote($step)) {
        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      $this->results[$key] = NULL;

      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];
      $this->skipSteps($children);
    }
  }

  /**
   * Recursively walks flow steps, executing each widget and collecting results.
   *
   * @param list<array<string, mixed>> $steps
   *   Flow steps, as PromptyFlow builds them.
   * @param int $depth
   *   The current nesting depth.
   * @param array<string, mixed> $options
   *   Flow options; only the 'numbering' key is read.
   * @param string $number_prefix
   *   Dot-separated prefix for hierarchical step numbering.
   *
   * @return string
   *   'done' when every step completed, 'cancelled' when the user cancelled,
   *   or 'back' when the user stepped back and the walk has to restart.
   */
  protected function walkFlow(array $steps, int $depth, array $options, string $number_prefix): string {
    $step_number = 0;
    $index = 0;

    foreach ($steps as $step) {
      $index++;

      if ($this->isSection($step)) {
        $this->drawSection($step, array_slice($steps, $index));

        continue;
      }

      if ($this->isNote($step)) {
        $this->drawNote($step, array_slice($steps, $index), $depth);

        continue;
      }

      /** @var string $key */
      $key = $step['__key'];
      /** @var callable(array<string, mixed>): (string|bool|list<string>|null) $call */
      $call = $step['__call'];
      /** @var list<array<string, mixed>> $children */
      $children = $step['__children'];

      $condition = $this->stepCondition($step);

      if ($condition !== NULL && !$condition($this->results)) {
        $this->skipSteps([$step]);

        continue;
      }

      $is_numbered = ($options['numbering'] ?? FALSE) && $this->isNumbered($step);

      if ($is_numbered) {
        $step_number++;
      }

      $rest = array_slice($steps, $index);

      // A later sibling's condition cannot be decided until this step is
      // answered, so every remaining step counts as one that may render. The
      // widget settles the connector from its answer before it draws.
      $this->markOpen($depth, $rest === []);
      $this->pending = ['key' => $key, 'depth' => $depth, 'rest' => $rest];

      $number = $number_prefix !== '' ? $number_prefix . '.' . $step_number : (string) $step_number;
      $total = $is_numbered && $depth === 0 && $options['numbering'] === 'total' ? $step_number + $this->dueStepCount($rest) : NULL;
      $env_value = getenv($this->cfgEnvPrefix . strtoupper($key));

      $ctx = [
        'depth' => $depth,
        'is_last' => $rest === [],
        'open' => $this->open,
        'results' => $this->results,
        'number' => $is_numbered ? $number : NULL,
        'total' => $total,
        'discovered' => $env_value !== FALSE ? $env_value : NULL,
        'truthy' => $this->cfgTruthy,
        'falsy' => $this->cfgFalsy,
      ];

      $ctx = $this->openStep($key, $ctx);
      /** @var string|bool|list<string>|null $value */
      $value = $ctx['replayed'] ?? $call($ctx);

      if ($value === NULL) {
        $this->pending = NULL;

        if ($this->reopenStep()) {
          return 'back';
        }

        // The widget has drawn its cancelled state.
        $this->hasDrawn = TRUE;

        return 'cancelled';
      }

      $this->results[$key] = $value;
      $this->hasDrawn = TRUE;

      // A widget settles the connector before it draws; this settles a step
      // whose widget did not, so its children still see the exact state.
      $this->settleOpen($value, $this->open);
      $this->pending = NULL;

      if (!$this->isAnyStepVisible($children, $this->results)) {
        $this->skipSteps($children);

        continue;
      }

      $child_depth = $depth + 1;
      $sep = $this->bar() . $this->labelPrefix($child_depth, $this->open) . $this->bar();
      $this->printLines([$sep]);

      $child_options = $is_numbered ? $options : [...$options, 'numbering' => FALSE];
      $outcome = $this->walkFlow($children, $child_depth, $child_options, $number);

      if ($outcome !== 'done') {
        return $outcome;
      }
    }

    return 'done';
  }

}

/**
 * Reopens an earlier step of a flow, and replays the steps before it.
 *
 * @prompty-module step-back
 * @prompty-requires flow
 */
trait PromptyStepBackTrait {

  /**
   * The steps the running flow has started, in order.
   *
   * Each entry holds the step key, its depth, the rows printed before it and
   * whether its widget read a key.
   *
   * @var list<array{key: string, depth: int, rows: int, asked: bool}>
   */
  protected array $journal = [];

  /**
   * Answers from before the user stepped back, which replayed steps take.
   *
   * @var array<string, string|bool|list<string>>
   */
  protected array $previous = [];

  /**
   * The input each asked step was accepted with, before its transform.
   *
   * A reopened step and the steps after it start from these.
   *
   * @var array<string, mixed>
   */
  protected array $inputs = [];

  /**
   * The step key the flow replays up to after stepping back, or NULL.
   *
   * Steps before it take their previous answers without being drawn.
   */
  protected ?string $replay = NULL;

  /**
   * The journal index of the step to reopen, set when the user steps back.
   */
  protected ?int $stepBack = NULL;

  /**
   * Checks whether a key steps back, and records the request when it does.
   *
   * The key steps back only in a flow step that has an earlier step to
   * reopen; anywhere else it does nothing.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE when the widget ends so the flow can reopen an earlier step.
   */
  protected function requestBack(string $key): bool {
    if ($this->cfgBackKey === '' || $key !== $this->cfgBackKey || $this->pending === NULL) {
      return FALSE;
    }

    $this->stepBack = $this->backTarget();

    return $this->stepBack !== NULL;
  }

  /**
   * Finds the journal entry of the step to reopen when stepping back.
   *
   * The step to reopen is the latest earlier step that read a key, at the
   * running step's depth or shallower: a previous sibling, else the parent.
   * When there is none, it is the latest earlier step that read a key.
   *
   * @return int|null
   *   The index of the entry in the journal, or NULL when there is none.
   */
  protected function backTarget(): ?int {
    $earlier = $this->journal;
    $current = array_pop($earlier);
    $depth = $current['depth'] ?? 0;
    $deeper = NULL;

    for ($index = count($earlier) - 1; $index >= 0; $index--) {
      if (!$earlier[$index]['asked']) {
        continue;
      }

      if ($earlier[$index]['depth'] <= $depth) {
        return $index;
      }

      $deeper ??= $index;
    }

    // A parent that asked nothing, such as one answered from the environment,
    // leaves only its children to go back to.
    return $deeper;
  }

  /**
   * Prepares a step's context, and decides whether the step is replayed.
   *
   * @param string $key
   *   The step key.
   * @param array<string, mixed> $ctx
   *   The flow context.
   *
   * @return array<string, mixed>
   *   The context, with 'previous' set to the input an answered step was
   *   accepted with, and 'replayed' to the answer of a step to replay.
   */
  protected function openStep(string $key, array $ctx): array {
    if (array_key_exists($key, $this->inputs)) {
      $ctx['previous'] = $this->inputs[$key];
    }

    // A step before the reopened one takes its previous answer without
    // being drawn or built again. A step with no previous answer, which a
    // condition that changes on its own can produce, ends the replay.
    if ($this->replay !== NULL && $this->replay !== $key && array_key_exists($key, $this->previous)) {
      $ctx['replayed'] = $this->previous[$key];

      return $ctx;
    }

    /** @var int $depth */
    $depth = $ctx['depth'];
    $this->replay = NULL;
    $this->journal[] = ['key' => $key, 'depth' => $depth, 'rows' => $this->rows, 'asked' => FALSE];

    return $ctx;
  }

  /**
   * Checks whether the walk replays steps before the reopened one.
   *
   * @return bool
   *   TRUE until the walk reaches the reopened step.
   */
  protected function isReplaying(): bool {
    return $this->replay !== NULL;
  }

  /**
   * Erases the steps drawn since the step to reopen, and plans the replay.
   *
   * The answers so far are kept as defaults, and the walk that follows
   * replays the steps before the reopened one without drawing them.
   *
   * @return bool
   *   TRUE when requestBack() chose a step to reopen.
   */
  protected function reopenStep(): bool {
    if ($this->stepBack === NULL) {
      return FALSE;
    }

    $entry = $this->journal[$this->stepBack];

    // A skipped step's NULL would replay as a cancellation, and would hide the
    // answer the step had before it was skipped.
    $this->previous = array_replace($this->previous, array_filter($this->results, fn(mixed $value): bool => $value !== NULL));
    $this->clearRows($this->rows - $entry['rows']);
    $this->journal = array_slice($this->journal, 0, $this->stepBack);
    $this->replay = $entry['key'];
    $this->stepBack = NULL;

    return TRUE;
  }

  /**
   * Clears the state stepping back keeps for the running flow.
   */
  protected function resetStepBack(): void {
    $this->journal = [];
    $this->previous = [];
    $this->inputs = [];
    $this->replay = NULL;
    $this->stepBack = NULL;
  }

  /**
   * Marks the running flow step as one that read a key.
   */
  protected function recordAsked(): void {
    $last = array_key_last($this->journal);

    if ($last !== NULL) {
      $this->journal[$last]['asked'] = TRUE;
    }
  }

  /**
   * Records the input an asked flow step was accepted with.
   *
   * @param mixed $input
   *   The input before the widget's transform: the typed text, the focused
   *   option key, the checked option keys or the focused answer.
   */
  protected function recordInput(mixed $input): void {
    if ($this->pending !== NULL) {
      $this->inputs[(string) $this->pending['key']] = $input;
    }
  }

  /**
   * Returns the input a reopened step was accepted with, when it suits.
   *
   * @param array<string, mixed> $ctx
   *   The flow context, carrying 'previous' when the step was answered
   *   before the user stepped back.
   * @param mixed $default
   *   The widget's declared default.
   * @param \Closure $accepts
   *   Receives the previous input and returns whether the widget can start
   *   from it.
   *
   * @return mixed
   *   The previous input, or $default when there is none or it does not
   *   suit the widget.
   */
  protected function previousAnswer(array $ctx, mixed $default, \Closure $accepts): mixed {
    if (!array_key_exists('previous', $ctx) || !$accepts($ctx['previous'])) {
      return $default;
    }

    return $ctx['previous'];
  }

}

/**
 * Runs actions, and draws a spinner or their output while they run.
 *
 * @prompty-module tasks
 */
trait PromptyTasksTrait {

  /**
   * Microseconds between the frames of a task's spinner.
   */
  protected const int SPINNER_INTERVAL = 80000;

  /**
   * Lines of output a live streaming task keeps on screen.
   */
  protected const int STREAM_WINDOW = 5;

  /**
   * Whether the output target is a terminal (NULL = detect).
   */
  protected ?bool $isTerminal = NULL;

  /**
   * The running streamed tasks, outermost first.
   *
   * Each holds the lines its action has written, the text after the last
   * newline, whether it draws a live window, the closure that draws it after
   * new output, and the output target it started on. A live window is redrawn
   * with no argument; otherwise each complete line is passed in to be
   * printed.
   *
   * @var list<array{lines: list<string>, partial: string, is_live: bool, draw: \Closure, output: resource|\Closure|null}>
   */
  protected array $streams = [];

  /**
   * The index of the stream drawing its output, or NULL when none draws.
   *
   * Output written while a stream draws is captured by the stream below it.
   */
  protected ?int $streamDrawing = NULL;

  /**
   * Output targets pinned by drawTo(), innermost last.
   *
   * @var list<resource|\Closure|null>
   */
  protected array $drawTargets = [];

  /**
   * Output drawn while the stream's buffer handler runs, or NULL outside it.
   */
  protected ?string $streamBuffer = NULL;

  /**
   * Runs an action and reports how it went.
   *
   * While the action runs, the label is drawn with a spinner. Once it returns,
   * the label, the hint, any detail lines and a result line replace the
   * spinner. The spinner animates when a child process can be forked to draw
   * it, and shows 1 static frame otherwise.
   *
   * Without a live terminal - non-interactive, ANSI off, or output that is not
   * a terminal - nothing is printed while the action runs. The label, with
   * its final symbol, and the rest are printed after it. A streamed task, and
   * a task inside a streamed task's action, print the label before the
   * action, since a stream prints each line as it arrives.
   *
   * An exception from the action draws the failure line, then is rethrown.
   *
   * @param string $label
   *   The task label shown to the user.
   * @param callable $action
   *   The work to run. It returns FALSE on failure, and any other value on
   *   success. A list of strings is drawn as detail lines under the label.
   * @param string|callable $hint
   *   Optional dim line under the label, or a callable that receives the
   *   action's return value and returns the line. A callable is not called
   *   when the action throws.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the action's
   *   return value and returns the line. '' draws the 'done' label.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the action's
   *   return value, or the exception it threw, and returns the line. '' draws
   *   the exception message, or the 'failed' label when there is none.
   * @param bool $stream
   *   Draw what the action writes instead of a spinner: 'echo' and 'print'
   *   output, child process output passed through PHP's output layer, such as
   *   from passthru(), and Prompty output while a stream or callable target
   *   is configured. Each line is drawn dim and indented under the label. A
   *   live terminal shows the last lines in a window that collapses into the
   *   result on success and expands into the full output on failure.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return mixed
   *   The action's return value.
   *
   * @throws \UnexpectedValueException
   *   When a $hint, $success or $failure callable returns anything other than
   *   a string.
   */
  public static function task(
    string $label,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
    bool $stream = FALSE,
    ?array $ctx = NULL,
  ): mixed {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    $plain_label = $label;

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);
    // A task inside a streamed task's action prints its lines into that
    // stream, which cannot hold cursor movement.
    $is_live = $p->isLive() && !$p->isCapturedByStream();

    $outcome = function (mixed $value, ?\Throwable $throwable = NULL) use ($p, $plain_label, $hint, $success, $failure, $open): array {
      $has_succeeded = !$throwable instanceof \Throwable && $value !== FALSE;
      $message = $p->taskText($plain_label, $has_succeeded ? 'success' : 'failure', $has_succeeded ? $success : $failure, $throwable ?? $value);

      if ($message === '' && $throwable instanceof \Throwable) {
        $message = $throwable->getMessage();
      }

      return [
        'ok' => $has_succeeded,
        'hint' => !$throwable instanceof \Throwable || is_string($hint) ? $p->taskText($plain_label, 'hint', $hint, $value) : '',
        'details' => is_array($value) && array_is_list($value) && count(array_filter($value, is_string(...))) === count($value) ? $value : [],
        'message' => $message !== '' ? $message : $p->label($has_succeeded ? 'done' : 'failed'),
        // No later sibling runs after an exception, so their conditions are
        // not evaluated.
        'open' => $throwable instanceof \Throwable ? $open : $p->settleOpen($has_succeeded, $open),
      ];
    };

    $output = $p->cfgOutput;

    if ($is_live && $is_standalone) {
      $p->hideCursor();
    }

    // A flow holds the terminal in raw mode, where Ctrl+C is a key rather than
    // SIGINT. The action runs with the settings the flow saved, so Ctrl+C
    // stops it and its child processes read a normal terminal.
    $tty = $p->prevTty;

    if ($tty !== NULL) {
      // @codeCoverageIgnoreStart
      $p->restoreTty($tty);
      // @codeCoverageIgnoreEnd
    }

    try {
      return $stream ? $p->runStreamed($label, $action, $outcome, $depth, $open, $is_live) : $p->runSpinner($label, $action, $outcome, $depth, $open, $is_live);
    }
    finally {
      if ($tty !== NULL) {
        // @codeCoverageIgnoreStart
        $p->enterRawMode();
        // @codeCoverageIgnoreEnd
      }

      if ($is_live && $is_standalone) {
        $p->drawTo($output, $p->showCursor(...));
      }
    }
  }

  /**
   * Checks whether output can be redrawn in place while work runs.
   *
   * @return bool
   *   TRUE when the widget is interactive, ANSI is on and the output target is
   *   a terminal. A set $isTerminal decides the last condition; otherwise a
   *   callable target is never a terminal.
   */
  protected function isLive(): bool {
    if (!$this->cfgIsInteractive || !$this->cfgUseAnsi) {
      return FALSE;
    }

    if ($this->isTerminal !== NULL) {
      return $this->isTerminal;
    }

    if ($this->cfgOutput instanceof \Closure) {
      return FALSE;
    }

    return stream_isatty($this->cfgOutput ?? STDOUT);
  }

  /**
   * Resolves a task's hint or result text.
   *
   * @param string $label
   *   The task label, used to identify the task in the error message.
   * @param string $parameter
   *   The task() parameter the text came from.
   * @param string|callable $text
   *   The text, or a callable that receives the action's return value.
   * @param mixed $value
   *   The action's return value, or the exception it threw.
   *
   * @return string
   *   The text to draw.
   *
   * @throws \UnexpectedValueException
   *   When the callable returns anything other than a string. An exception
   *   the action threw is its previous exception.
   */
  protected function taskText(string $label, string $parameter, string|callable $text, mixed $value): string {
    if (is_string($text)) {
      return $text;
    }

    $resolved = $text($value);

    if (!is_string($resolved)) {
      throw new \UnexpectedValueException($this->printable(sprintf('The %s callable for task "%s" returned %s. It must return the text to draw.', $parameter, $label, get_debug_type($resolved))), 0, $value instanceof \Throwable ? $value : NULL);
    }

    return $resolved;
  }

  /**
   * Runs a task's action behind a spinner and draws the outcome.
   *
   * @param string $label
   *   The task label, numbered and printable.
   * @param callable $action
   *   The work to run.
   * @param \Closure $outcome
   *   Receives the return value, or NULL and the exception the action threw,
   *   and resolves what is drawn for it.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   * @param bool $is_live
   *   Whether the output can be redrawn in place.
   *
   * @return mixed
   *   The action's return value.
   */
  protected function runSpinner(string $label, callable $action, \Closure $outcome, int $depth, array $open, bool $is_live): mixed {
    $output = $this->cfgOutput;
    $frames = preg_split('//u', $this->cfgSymbols['spinner'], -1, PREG_SPLIT_NO_EMPTY) ?: [$this->cfgSymbols['spinner']];
    $frame = fn(int $index): array => $this->renderMarkedLabel($label, $this->color($frames[$index % count($frames)], 'cyan'), $depth, $open);

    // Without redraw, the label is printed after the action, so it shows the
    // final symbol. An enclosing stream shows each line as it arrives, so the
    // label is printed first there.
    $is_label_held = !$is_live && !$this->isCapturedByStream();
    $rows = match (TRUE) {
      $is_live => $this->printLines($frame(0)),
      $is_label_held => 0,
      default => $this->printLines($this->renderLabel($label, 'active', 'cyan', $depth, $open)),
    };
    $spinner = $is_live ? $this->animate($frame, $rows) : NULL;
    $value = NULL;
    $thrown = NULL;

    try {
      try {
        $value = $action();
      }
      catch (\Throwable $thrown) {
        // Drawn as the failure, then rethrown.
      }

      /** @var array{ok: bool, hint: string, details: list<string>, message: string, open: array<int, bool>} $resolved */
      $resolved = $outcome($value, $thrown);
    }
    catch (\Throwable $throwable) {
      $this->stopAnimation($spinner);

      if ($is_live) {
        $this->drawTo($output, fn() => $this->clearRows($rows));
      }

      throw $throwable;
    }

    $this->stopAnimation($spinner);

    $result = $this->renderTaskResult($resolved['ok'], $resolved['hint'], $resolved['details'], $resolved['message'], '', $depth, $resolved['open']);
    $label_rows = $is_live || $is_label_held ? $this->renderTaskLabel($label, $resolved['ok'], $depth, $resolved['open']) : [];
    $drawn = [...$label_rows, ...$result];
    $this->drawTo($output, fn(): int => $is_live ? $this->redraw($rows, $drawn) : $this->printLines($drawn));

    if ($thrown instanceof \Throwable) {
      $this->throwDrawn($thrown);
    }

    return $value;
  }

  /**
   * Runs a task's action and draws every line it writes under the label.
   *
   * @param string $label
   *   The task label, numbered and printable.
   * @param callable $action
   *   The work to run.
   * @param \Closure $outcome
   *   Receives the return value, or NULL and the exception the action threw,
   *   and resolves what is drawn for it.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   * @param bool $is_live
   *   Whether the output can be redrawn in place. A live task shows the last
   *   lines in a window; otherwise every line is printed as it arrives.
   *
   * @return mixed
   *   The action's return value.
   */
  protected function runStreamed(string $label, callable $action, \Closure $outcome, int $depth, array $open, bool $is_live): mixed {
    $output = $this->cfgOutput;
    // Printed before the stream starts, so an enclosing stream captures it.
    $rows = $this->printLines($this->renderLabel($label, 'active', 'cyan', $depth, $open));
    $index = count($this->streams);

    $draw = $is_live ? function () use ($index, $label, $depth, $open, &$rows): void {
      $rows = $this->redraw($rows, array_merge($this->renderLabel($label, 'active', 'cyan', $depth, $open), $this->renderTaskWindow($this->streams[$index], $depth, $open)));
    } : function (string $line) use ($depth, $open): void {
      $this->printLines($this->renderTaskLine($line, $depth, $open));
    };

    $this->streams[] = ['lines' => [], 'partial' => '', 'is_live' => $is_live, 'draw' => $draw, 'output' => $output];

    $level = ob_get_level();
    // Chunk size 1 hands every write to the handler as it is made. The handler
    // is bound to its stream, because PHP passes an inner stream's drawn
    // output on to the handler of the stream below it.
    ob_start(fn(string $buffer): string => $this->captureStream($index, $buffer), 1);

    $lines = [];
    $value = NULL;
    $thrown = NULL;

    try {
      try {
        $value = $action();
      }
      catch (\Throwable $thrown) {
        // Drawn as the failure, then rethrown.
      }
      finally {
        $lines = $this->endStream($index, $level);
      }

      /** @var array{ok: bool, hint: string, details: list<string>, message: string, open: array<int, bool>} $resolved */
      $resolved = $outcome($value, $thrown);
    }
    catch (\Throwable $throwable) {
      if ($is_live) {
        $failed = array_merge($this->renderLabel($label, 'active', 'red', $depth, $open), $this->renderTaskLines($lines, $depth, $open));
        $this->drawTo($output, fn(): int => $this->redraw($rows, $failed));
      }

      throw $throwable;
    }

    $has_succeeded = $resolved['ok'];
    $settled = $resolved['open'];
    $gap = $lines !== [] ? [$this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $settled) : '')] : [];
    $count = count($lines);

    // A collapsed window draws the count of the lines it hid.
    $note = $is_live && $has_succeeded && $count > 0 ? sprintf(' (%d %s)', $count, $this->label($count === 1 ? 'line' : 'lines')) : '';
    $result = $this->renderTaskResult($has_succeeded, $resolved['hint'], $resolved['details'], $resolved['message'], $note, $depth, $settled);

    if ($is_live) {
      // A failure keeps every line, since the cause is among them.
      $body = $has_succeeded ? $result : array_merge($this->renderTaskLines($lines, $depth, $settled), $gap, $result);
      $drawn = array_merge($this->renderTaskLabel($label, $has_succeeded, $depth, $settled), $body);
      $this->drawTo($output, fn(): int => $this->redraw($rows, $drawn));
    }
    else {
      $this->drawTo($output, fn(): int => $this->printLines(array_merge($gap, $result)));
    }

    if ($thrown instanceof \Throwable) {
      $this->throwDrawn($thrown);
    }

    return $value;
  }

  /**
   * Turns a chunk of buffered action output into drawn lines.
   *
   * An output handler cannot echo, so captureWrite() collects what is drawn
   * while the handler runs, and the handler returns it in place of the chunk.
   *
   * @param int $index
   *   The index of the stream the buffer belongs to.
   * @param string $buffer
   *   The bytes written since the last call.
   *
   * @return string
   *   The drawn output.
   */
  protected function captureStream(int $index, string $buffer): string {
    $this->streamBuffer = '';
    $this->feedStream($index, $buffer);
    $drawn = $this->streamBuffer ?? '';
    $this->streamBuffer = NULL;

    return $drawn;
  }

  /**
   * Splits streamed output into lines and draws each complete one.
   *
   * @param int $index
   *   The index of the stream that receives the output.
   * @param string $chunk
   *   The bytes the action wrote.
   */
  protected function feedStream(int $index, string $chunk): void {
    if (!isset($this->streams[$index]) || $chunk === '') {
      return;
    }

    // Restored afterwards, since drawing a stream can feed the one below it.
    $drawing = $this->streamDrawing;
    $this->streamDrawing = $index;
    $stream = $this->streams[$index];

    $lines = explode("\n", $stream['partial'] . $chunk);
    $partial = array_pop($lines);

    // lastFrame() keeps only the text after the last "\r", so a progress meter
    // that redraws 1 line keeps the partial line short. A trailing "\r" stays,
    // since the "\n" of a "\r\n" can arrive in the next write.
    $cut = strrpos(rtrim($partial, "\r"), "\r");
    $this->streams[$index]['partial'] = $cut === FALSE ? $partial : substr($partial, $cut + 1);

    try {
      foreach ($lines as $line) {
        $line = $this->lastFrame($line);
        $this->streams[$index]['lines'][] = $line;

        if (!$stream['is_live']) {
          ($stream['draw'])($line);
        }
      }

      // A live window also shows the line being written, such as a progress
      // meter that has not printed its newline yet.
      if ($stream['is_live']) {
        ($stream['draw'])();
      }
    }
    finally {
      $this->streamDrawing = $drawing;
    }
  }

  /**
   * Closes a stream's output buffer, draws its last line and removes it.
   *
   * @param int $index
   *   The index of the stream.
   * @param int $level
   *   The output buffering level before the stream's buffer was started.
   *
   * @return list<string>
   *   The lines the stream's action wrote.
   */
  protected function endStream(int $index, int $level): array {
    try {
      // Buffers the action left open are flushed into the stream's buffer,
      // and a stream buffer the action already closed is not closed again.
      while (ob_get_level() > $level + 1) {
        ob_end_flush();
      }

      if (ob_get_level() === $level + 1) {
        ob_end_flush();
      }

      if ($this->streams[$index]['partial'] !== '') {
        $this->feedStream($index, "\n");
      }

      return $this->streams[$index]['lines'];
    }
    finally {
      $this->streams = array_slice($this->streams, 0, $index);

      // A flush that threw leaves the buffers below it open. The stream is
      // already removed, so its handler draws nothing.
      while (ob_get_level() > $level) {
        ob_end_clean();
      }
    }
  }

  /**
   * Returns what a terminal shows of a line redrawn with carriage returns.
   *
   * @param string $line
   *   A line of output, without its newline.
   *
   * @return string
   *   The text after the last carriage return, ignoring a trailing one.
   */
  protected function lastFrame(string $line): string {
    $line = rtrim($line, "\r");
    $cut = strrpos($line, "\r");

    return $cut === FALSE ? $line : substr($line, $cut + 1);
  }

  /**
   * Starts a child process that redraws the spinner frames.
   *
   * @param \Closure $frame
   *   Receives the frame index and returns the rows of that frame.
   * @param int $rows
   *   The number of terminal rows each frame occupies.
   *
   * @return int|null
   *   The child's process ID, or NULL when the spinner cannot animate.
   */
  protected function animate(\Closure $frame, int $rows): ?int {
    // A buffered echo reaches the terminal after the child's frames, and a
    // callable target cannot be written from another process.
    if (!function_exists('pcntl_fork') || !function_exists('posix_kill') || $this->cfgOutput instanceof \Closure || ($this->cfgOutput === NULL && ob_get_level() > 0)) {
      return NULL;
    }

    // @codeCoverageIgnoreStart
    $parent = getmypid();
    $pid = pcntl_fork();

    if ($pid !== 0) {
      return $pid > 0 ? $pid : NULL;
    }

    $target = $this->cfgOutput ?? STDOUT;
    $index = 0;

    // The loop ends once the parent exits without stopping the child, such as
    // on a fatal error.
    while (posix_getppid() === $parent) {
      usleep(static::SPINNER_INTERVAL);
      // 1 write per frame, so stopping the child leaves no partial frame.
      fwrite($target, "\033[{$rows}A\r" . implode(PHP_EOL, $frame(++$index)) . PHP_EOL);
    }

    // SIGKILL skips shutdown functions and buffer flushes, which belong to the
    // parent.
    posix_kill((int) getmypid(), SIGKILL);

    return NULL;
    // @codeCoverageIgnoreEnd
  }

  /**
   * Stops a spinner started by animate() and waits for it to exit.
   *
   * @param int|null $pid
   *   The child's process ID, or NULL when no spinner runs.
   */
  protected function stopAnimation(?int $pid): void {
    if ($pid === NULL) {
      return;
    }

    // @codeCoverageIgnoreStart
    // The child inherits any SIGTERM handler the script installed, which
    // could keep it running.
    posix_kill($pid, SIGKILL);
    pcntl_waitpid($pid, $status);
    // @codeCoverageIgnoreEnd
  }

  /**
   * Runs a draw against an output target, leaving the configuration alone.
   *
   * A task draws its result on the target it started on, even when its action
   * configured another.
   *
   * @param resource|\Closure|null $target
   *   The output target to draw on (NULL = echo).
   * @param \Closure $draw
   *   Draws the output.
   */
  protected function drawTo($target, \Closure $draw): void {
    $this->drawTargets[] = $target;

    try {
      $draw();
    }
    finally {
      array_pop($this->drawTargets);
    }
  }

  /**
   * Returns where output is drawn now.
   *
   * While a streamed task runs, the target is the one the outermost stream
   * started on, since every stream draws into it. Otherwise a target pinned
   * by drawTo() comes before the configured one.
   *
   * @return resource|\Closure|null
   *   The output target (NULL = echo).
   */
  protected function outputTarget() {
    return match (TRUE) {
      $this->streams !== [] => $this->streams[0]['output'],
      $this->drawTargets !== [] => $this->drawTargets[array_key_last($this->drawTargets)],
      default => parent::outputTarget(),
    };
  }

  /**
   * Takes a chunk that a running stream collects or draws.
   *
   * @param string $chunk
   *   The bytes to write, escape sequences included.
   * @param resource|\Closure|null $target
   *   The target the chunk is drawn on (NULL = echo).
   *
   * @return bool
   *   TRUE when a stream took the chunk, FALSE when it goes to the target.
   */
  protected function captureWrite(string $chunk, $target): bool {
    if ($this->streamBuffer !== NULL && $target === NULL) {
      $this->streamBuffer .= $chunk;

      return TRUE;
    }

    // Echoed output reaches the stream through its buffer, so only writes to
    // a stream or callable target are streamed here.
    $capturing = $this->capturingStream();

    if ($capturing !== NULL && $target !== NULL) {
      $this->feedStream($capturing, $chunk);

      return TRUE;
    }

    return FALSE;
  }

  /**
   * Checks whether output goes into a streaming task's capture.
   *
   * A streaming task draws its action's output, and counts the rows, itself.
   *
   * @return bool
   *   TRUE while a streaming task's action runs, outside the drawing of the
   *   outermost stream.
   */
  protected function isCapturedByStream(): bool {
    return $this->capturingStream() !== NULL;
  }

  /**
   * Returns the index of the stream that captures output written now.
   *
   * @return int|null
   *   The stream below the one drawing, or the innermost stream when none
   *   draws. NULL when output reaches the target.
   */
  protected function capturingStream(): ?int {
    $index = ($this->streamDrawing ?? count($this->streams)) - 1;

    return $index >= 0 ? $index : NULL;
  }

  /**
   * Renders a task's label once its action has returned.
   *
   * @param string $label
   *   The task label.
   * @param bool $has_succeeded
   *   Whether the action succeeded.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return list<string>
   *   The label rows.
   */
  protected function renderTaskLabel(string $label, bool $has_succeeded, int $depth = 0, array $open = []): array {
    return $has_succeeded ? $this->renderLabel($label, 'completed', 'cyan', $depth, $open) : $this->renderLabel($label, 'active', 'red', $depth, $open);
  }

  /**
   * Renders the lines a task draws under its label once the action returns.
   *
   * @param bool $has_succeeded
   *   Whether the action succeeded.
   * @param string $hint
   *   The hint, or '' for none. A newline starts another hint line.
   * @param list<string> $details
   *   Detail lines the action returned.
   * @param string $message
   *   The result message.
   * @param string $note
   *   Text drawn dim after the message, or '' for none.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered lines, closed with a bar line.
   */
  protected function renderTaskResult(bool $has_succeeded, string $hint, array $details, string $message, string $note = '', int $depth = 0, array $open = []): array {
    $gutter = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']);
    $lines = [];

    if ($hint !== '') {
      foreach (explode("\n", $hint) as $text_line) {
        $lines = array_merge($lines, $this->wrapIndented($gutter, $this->styled($text_line, 'dim'), $gutter));
      }
    }

    foreach ($details as $detail) {
      $lines = array_merge($lines, $this->renderTaskLine($detail, $depth, $open));
    }

    $marker = $this->cfgSymbols[$has_succeeded ? 'success' : 'error'] . ' ';
    $result = $this->color($marker . $this->printable($message), $has_succeeded ? 'green' : 'red') . ($note !== '' ? $this->color($note, 'dim') : '');
    $lines = array_merge($lines, $this->wrap($gutter, $result, $gutter . $this->pad($marker)));
    $lines[] = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : '');

    return $lines;
  }

  /**
   * Renders lines of task output.
   *
   * @param list<string> $lines
   *   The lines.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered rows.
   */
  protected function renderTaskLines(array $lines, int $depth = 0, array $open = []): array {
    $rows = [];

    foreach ($lines as $line) {
      $rows = array_merge($rows, $this->renderTaskLine($line, $depth, $open));
    }

    return $rows;
  }

  /**
   * Renders the last streamed lines under a count of the earlier ones.
   *
   * The line still being written is drawn last. Each line is cut to 1 row,
   * so the window keeps its height as lines arrive.
   *
   * @param array{lines: list<string>, partial: string} $stream
   *   The stream's lines and the text after its last newline.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered rows: the count while lines are hidden, then the window.
   */
  protected function renderTaskWindow(array $stream, int $depth = 0, array $open = []): array {
    $lines = $stream['lines'];

    if ($stream['partial'] !== '') {
      $lines[] = $this->lastFrame($stream['partial']);
    }

    $hidden = max(0, count($lines) - static::STREAM_WINDOW);
    $body = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']);
    $rows = $hidden > 0 ? [$body . $this->color($this->cfgSymbols['scroll_up'] . ' ' . $hidden . ' ' . $this->label('more'), 'dim')] : [];

    foreach (array_slice($lines, $hidden) as $line) {
      $rows[] = $this->fitRow($body . $this->cfgSpacing['indent'], $this->styled($line, 'dim'));
    }

    return $rows;
  }

  /**
   * Renders 1 line of task output, dim and indented below the task's body.
   *
   * @param string $line
   *   The line. SGR sequences in it are kept.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rendered rows. A wrapped row keeps the indent.
   */
  protected function renderTaskLine(string $line, int $depth = 0, array $open = []): array {
    $gutter = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : $this->cfgSpacing['indent']) . $this->cfgSpacing['indent'];

    return $this->wrapIndented($gutter, $this->styled($line, 'dim'), $gutter);
  }

}

/**
 * Draws tables and boxes.
 *
 * @prompty-module table-box
 */
trait PromptyTableBoxTrait {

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
  public static function table(array $rows, array $headers = []): void {
    $p = static::instance();
    $lines = $p->renderTable($rows, $headers);

    if ($lines === []) {
      return;
    }

    $p->printLines($lines);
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
   */
  public static function box(string $content, string $title = ''): void {
    $p = static::instance();
    $p->printLines($p->renderBox($content, $title));
  }

  /**
   * Renders the lines of a table.
   *
   * @param array<mixed> $rows
   *   The rows, as passed to table().
   * @param array<mixed> $headers
   *   The header cells, as passed to table().
   *
   * @return list<string>
   *   The rendered table lines, or [] when there are no rows and no headers.
   *
   * @throws \InvalidArgumentException
   *   When a row or a cell is not valid.
   */
  protected function renderTable(array $rows, array $headers): array {
    if ($rows === [] && $headers === []) {
      return [];
    }

    $items = [];

    if ($headers !== []) {
      $items[] = ['cells' => $this->tableCells($headers, 'headers'), 'text' => '', 'base' => 'bold'];
    }

    foreach (array_values($rows) as $index => $row) {
      $items[] = is_string($row)
        ? ['cells' => NULL, 'text' => $row, 'base' => 'bold']
        : ['cells' => $this->tableCells($row, sprintf('row %d', $index)), 'text' => '', 'base' => ''];
    }

    $widths = $this->tableWidths($items);
    $span = [array_sum($widths) + 3 * (count($widths) - 1)];

    $lines = [];
    $previous = NULL;

    foreach ($items as $index => $item) {
      $is_cells = $item['cells'] !== NULL;

      // Cell rows follow each other without a rule. A header row, a section
      // row and the table edges are ruled off.
      if ($previous === NULL) {
        $lines[] = $this->boxRule($widths, FALSE, $is_cells, 'top');
      }
      elseif (!$is_cells || $previous['cells'] === NULL || ($index === 1 && $headers !== [])) {
        $lines[] = $this->boxRule($widths, $previous['cells'] !== NULL, $is_cells, 'middle');
      }

      $lines = $is_cells
        ? array_merge($lines, $this->boxRows($item['cells'], $widths, $item['base']))
        : array_merge($lines, $this->boxRows([$item['text']], $span, $item['base']));

      $previous = $item;
    }

    $lines[] = $this->boxRule($widths, $previous !== NULL && $previous['cells'] !== NULL, FALSE, 'bottom');
    $lines[] = $this->bar();

    return $lines;
  }

  /**
   * Validates a table row and returns its cells as strings.
   *
   * @param mixed $row
   *   The row or the headers passed to table().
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
  protected function tableCells(mixed $row, string $name): array {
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
   * Calculates the content width of each table column.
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
  protected function tableWidths(array $items): array {
    $count = max(1, ...array_map(fn(array $item): int => count($item['cells'] ?? []), $items));
    $widths = array_fill(0, $count, 0);
    $section = 0;

    foreach ($items as $item) {
      if ($item['cells'] === NULL) {
        $section = max($section, $this->blockWidth($item['text'], $item['base']));

        continue;
      }

      foreach ($item['cells'] as $column => $cell) {
        $widths[$column] = max($widths[$column], $this->blockWidth($cell, $item['base']));
      }
    }

    $widths[$count - 1] += max(0, $section - (array_sum($widths) + 3 * ($count - 1)));

    // Each column adds a vertical border and 2 spaces of padding, and the
    // table adds 1 closing border.
    $available = $this->columns() - $this->displayWidth($this->boxGutter()) - 3 * $count - 1;

    while (array_sum($widths) > $available && max($widths) > 1) {
      $widest = array_keys($widths, max($widths), TRUE);
      $widths[(int) end($widest)]--;
    }

    return array_values($widths);
  }

  /**
   * Renders the lines of a box.
   *
   * @param string $content
   *   The text in the box.
   * @param string $title
   *   The title, or '' for none.
   *
   * @return list<string>
   *   The rendered box lines.
   */
  protected function renderBox(string $content, string $title): array {
    $available = $this->columns() - $this->displayWidth($this->boxGutter()) - 4;
    $width = max(1, min($available, max($this->blockWidth($content, ''), $this->blockWidth($title, 'bold'))));

    $lines = [$this->boxRule([$width], FALSE, FALSE, 'top')];

    if ($title !== '') {
      $title_lines = $this->blockLines($title, 'bold', $width);
      $underline = max(0, ...array_map($this->displayWidth(...), $title_lines));

      $lines = array_merge($lines, $this->boxRows([$title], [$width], 'bold'));
      $lines[] = $this->boxFrame([$this->color(str_repeat($this->cfgSymbols['box_horizontal'], $underline), 'gray')], [$width]);
    }

    return [
      ...$lines,
      ...$this->boxRows([$content], [$width], ''),
      $this->boxRule([$width], FALSE, FALSE, 'bottom'),
      $this->bar(),
    ];
  }

  /**
   * Returns the tree gutter drawn before every line of a table or a box.
   */
  protected function boxGutter(): string {
    return $this->bar() . $this->cfgSpacing['indent'];
  }

  /**
   * Renders a horizontal rule of a table or a box.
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
  protected function boxRule(array $widths, bool $has_columns_above, bool $has_columns_below, string $edge): string {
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

    $segments = array_map(fn(int $width): string => str_repeat($this->cfgSymbols['box_horizontal'], $width + 2), $widths);

    return $this->boxGutter() . $this->color($this->cfgSymbols[$left] . implode($this->cfgSymbols[$join], $segments) . $this->cfgSymbols[$right], 'gray');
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
  protected function boxRows(array $cells, array $widths, string $base): array {
    $columns = [];

    foreach ($widths as $column => $width) {
      $columns[] = $this->blockLines($cells[$column] ?? '', $base, $width);
    }

    $height = max(1, ...array_map(count(...), $columns));
    $lines = [];

    for ($line = 0; $line < $height; $line++) {
      $lines[] = $this->boxFrame(array_map(fn(array $column_lines): string => $column_lines[$line] ?? '', $columns), $widths);
    }

    return $lines;
  }

  /**
   * Draws 1 line of a table or a box between vertical borders.
   *
   * @param list<string> $contents
   *   The content of each column on this line.
   * @param list<int> $widths
   *   The content width of each column.
   *
   * @return string
   *   The line, after the gutter.
   */
  protected function boxFrame(array $contents, array $widths): string {
    $border = $this->color($this->cfgSymbols['box_vertical'], 'gray');
    $line = $this->boxGutter() . $border;

    foreach ($widths as $column => $width) {
      $content = $contents[$column] ?? '';
      $line .= ' ' . $content . str_repeat(' ', max(0, $width - $this->displayWidth($content))) . ' ' . $border;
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
  protected function blockLines(string $text, string $base, int $width): array {
    $rows = [];

    foreach (explode("\n", $text) as $text_line) {
      $indent = str_repeat(' ', strspn($text_line, ' '));
      $indent = strlen($indent) < $width ? $indent : '';

      foreach ($this->wrapWithin('', $this->styled($text_line, $base), $indent, $width, $width - strlen($indent)) as $row) {
        preg_match_all('/\033\[[0-9;:]*m/', $row, $matches);
        $last = end($matches[0]);
        $rows[] = $last !== FALSE && preg_match('/^\033\[0*m$/', $last) !== 1 ? $row . $this->cfgColors['reset'] : $row;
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
  protected function blockWidth(string $text, string $base): int {
    return max(array_map(fn(string $text_line): int => $this->displayWidth($this->styled($text_line, $base)), explode("\n", $text)));
  }

}

/**
 * Adds the text input step to a flow builder.
 *
 * @prompty-module text
 */
trait PromptyTextStepTrait {

  /**
   * Adds a text input step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $default
   *   Pre-filled value that the first printable key replaces.
   * @param string|\Closure $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param string|\Closure $help
   *   Optional help rendered below the input.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::text()
   */
  public function text(
    string $key,
    string|\Closure $label,
    string|\Closure $default = '',
    string|\Closure $placeholder = '',
    string|\Closure $description = '',
    string|\Closure $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
  ): static {
    $resolved = [
      'label' => $label,
      'default' => $default,
      'placeholder' => $placeholder,
      'description' => $description,
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::text(...), $resolved, $fixed);
  }

}

/**
 * Adds the single-select step to a flow builder.
 *
 * @prompty-module select
 */
trait PromptySelectStepTrait {

  /**
   * Adds a single-select step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string>|\Closure $options
   *   Map of option key to display label.
   * @param string|\Closure $default
   *   Option key to focus initially.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param array<int|string, string>|\Closure $hints
   *   Map of option key to hint text.
   * @param int|\Closure|null $scroll
   *   Options drawn at once. NULL uses the configured value.
   * @param string|\Closure $help
   *   Optional help rendered below the options.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::select()
   */
  public function select(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    string|\Closure $default = '',
    string|\Closure $description = '',
    array|\Closure $hints = [],
    int|\Closure|null $scroll = NULL,
    string|\Closure $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
  ): static {
    $resolved = [
      'label' => $label,
      'options' => $options,
      'default' => $default,
      'description' => $description,
      'hints' => $hints,
      'scroll' => $scroll,
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::select(...), $resolved, $fixed);
  }

}

/**
 * Adds the multi-select step to a flow builder.
 *
 * @prompty-module multiselect
 */
trait PromptyMultiselectStepTrait {

  /**
   * Adds a multi-select step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string>|\Closure $options
   *   Map of option key to display label.
   * @param list<int|string>|\Closure $default
   *   Option keys to pre-check.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param array<int|string, string>|\Closure $hints
   *   Map of option key to hint text.
   * @param int|\Closure|null $scroll
   *   Options drawn at once. NULL uses the configured value.
   * @param string|\Closure $order
   *   The order of the answer's keys, or a comparator.
   * @param string|\Closure $help
   *   Optional help rendered below the options.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject an empty answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::multiselect()
   */
  public function multiselect(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    array|\Closure $default = [],
    string|\Closure $description = '',
    array|\Closure $hints = [],
    int|\Closure|null $scroll = NULL,
    string|\Closure $order = 'options',
    string|\Closure $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
  ): static {
    $resolved = [
      'label' => $label,
      'options' => $options,
      'default' => $default,
      'description' => $description,
      'hints' => $hints,
      'scroll' => $scroll,
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['order' => $order, 'transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::multiselect(...), $resolved, $fixed);
  }

}

/**
 * Adds the suggest step to a flow builder.
 *
 * @prompty-module suggest
 */
trait PromptySuggestStepTrait {

  /**
   * Adds a text input step that suggests matching options.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure that receives the typed text and returns
   *   them. This closure does not receive the answers.
   * @param string|\Closure $default
   *   Pre-filled value that the first printable key replaces.
   * @param string|\Closure $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param int|\Closure|null $scroll
   *   Suggestions drawn at once. NULL uses the configured value.
   * @param string|\Closure $help
   *   Optional help rendered below the suggestions.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   TRUE or a message to reject a blank answer.
   * @param callable|null $validate
   *   Optional validator of the answer.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::suggest()
   */
  public function suggest(
    string $key,
    string|\Closure $label,
    array|\Closure $options = [],
    string|\Closure $default = '',
    string|\Closure $placeholder = '',
    string|\Closure $description = '',
    int|\Closure|null $scroll = NULL,
    string|\Closure $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
  ): static {
    $resolved = [
      'label' => $label,
      'default' => $default,
      'placeholder' => $placeholder,
      'description' => $description,
      'scroll' => $scroll,
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['options' => $options, 'transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::suggest(...), $resolved, $fixed);
  }

}

/**
 * Adds the yes/no step to a flow builder.
 *
 * @prompty-module confirm
 */
trait PromptyConfirmStepTrait {

  /**
   * Adds a yes/no step.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param bool|\Closure $default
   *   The answer focused initially.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param bool|\Closure $cancel_on_no
   *   Cancel the flow when the answer is no.
   * @param string|\Closure $help
   *   Optional help rendered below the answers.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input.
   * @param callable|null $transform
   *   Optional transform of the answer.
   * @param bool|string|\Closure $required
   *   Accepted so every widget shares 1 signature.
   * @param callable|null $validate
   *   Optional validator of the answer.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::confirm()
   */
  public function confirm(
    string $key,
    string|\Closure $label,
    bool|\Closure $default = TRUE,
    string|\Closure $description = '',
    bool|\Closure $cancel_on_no = FALSE,
    string|\Closure $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string|\Closure $required = FALSE,
    ?callable $validate = NULL,
  ): static {
    $resolved = [
      'label' => $label,
      'default' => $default,
      'description' => $description,
      'cancel_on_no' => $cancel_on_no,
      'help' => $help,
      'discovered' => $discovered,
      'required' => $required,
    ];

    $fixed = ['transform' => $transform, 'validate' => $validate];

    return $this->addWidget($key, Prompty::confirm(...), $resolved, $fixed);
  }

}

/**
 * Adds the pause step to a flow builder.
 *
 * @prompty-module pause
 */
trait PromptyPauseStepTrait {

  /**
   * Adds a step that waits for a key before the flow continues.
   *
   * @param string $key
   *   The step key the answer is stored under.
   * @param string|\Closure $label
   *   The widget label.
   * @param string|\Closure $description
   *   Optional description rendered below the label.
   * @param string|\Closure $help
   *   Optional help rendered below the label.
   * @param bool|\Closure $enter_only
   *   Continue only on Enter.
   * @param bool|\Closure $erase
   *   Remove the pause from the screen once it continues.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::pause()
   */
  public function pause(
    string $key,
    string|\Closure $label,
    string|\Closure $description = '',
    string|\Closure $help = '',
    bool|\Closure $enter_only = FALSE,
    bool|\Closure $erase = FALSE,
  ): static {
    $resolved = [
      'label' => $label,
      'description' => $description,
      'help' => $help,
      'enter_only' => $enter_only,
      'erase' => $erase,
    ];

    return $this->addWidget($key, Prompty::pause(...), $resolved);
  }

}

/**
 * Adds the task step to a flow builder.
 *
 * @prompty-module tasks
 */
trait PromptyTasksStepTrait {

  /**
   * Adds a step that runs an action under a spinner, or with its output drawn.
   *
   * The flow stores TRUE when the action succeeded and FALSE when it failed.
   *
   * @param string $key
   *   The step key the outcome is stored under.
   * @param string|\Closure $label
   *   The task label.
   * @param callable $action
   *   The work to run. Receives the answers collected so far, with NULL for a
   *   skipped step, and returns FALSE on failure.
   * @param string|callable $hint
   *   Optional dim line under the label, or a callable that receives the
   *   action's return value.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the action's
   *   return value.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the action's
   *   return value, or the exception it threw.
   * @param bool|\Closure $stream
   *   Draw what the action writes instead of a spinner.
   *
   * @return static
   *   The flow.
   *
   * @see \AlexSkrypnyk\Prompty\Prompty::task()
   */
  public function task(
    string $key,
    string|\Closure $label,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
    bool|\Closure $stream = FALSE,
  ): static {
    // Prompty::task() calls the action with no arguments, so the action is
    // resolved to a closure bound to the answers.
    $bind = static fn(array $results): \Closure => static fn(): mixed => $action($results);
    $resolved = ['label' => $label, 'action' => $bind, 'stream' => $stream];
    $fixed = ['hint' => $hint, 'success' => $success, 'failure' => $failure];

    // A flow stores the outcome rather than the return value, which can be
    // NULL, the value a cancelled step answers with.
    return $this->addWidget($key, Prompty::task(...), $resolved, $fixed, static fn(mixed $value): bool => $value !== FALSE);
  }

}
