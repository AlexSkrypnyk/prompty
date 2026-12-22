<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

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
   * Whether each depth level of the tree has siblings to come.
   *
   * The walk hands it to every widget. The flow-tree module fills it.
   *
   * @var array<int, bool>
   */
  protected array $open = [];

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
    return $this->bodyPrefix($depth - 1, $open);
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
    $result = $this->cfgSpacing['indent'];

    for ($level = 1; $level <= $depth; $level++) {
      $result .= (($open[$level] ?? FALSE) ? $this->bar() : ' ') . $this->cfgSpacing['indent'];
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

    return $this->wrapIndented($gutter, $label, $this->bar() . $this->bodyPrefix($depth, $open));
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
   * Seam: returns a widget's label.
   *
   * The flow-tree module extends it with the step number.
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
   * Seam: settles the tree connector. The flow-tree module overrides it.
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

  /**
   * Seam: checks a flow entry that is not a step.
   *
   * The flow-tree module overrides it.
   *
   * @param array<string, mixed> $entry
   *   The entry.
   */
  protected function assertEntry(array $entry): void {
  }

  /**
   * Seam: draws a flow entry that is not a step.
   *
   * The flow-tree module overrides it.
   *
   * @param array<string, mixed> $entry
   *   The entry.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the entry.
   */
  protected function drawEntry(array $entry, array $rest, int $depth): void {
  }

  /**
   * Seam: places a step in the tree. The flow-tree module overrides it.
   *
   * @param array<string, mixed> $step
   *   The step array.
   * @param list<array<string, mixed>> $rest
   *   The steps after it at the same depth.
   * @param int $depth
   *   The nesting depth of the step.
   * @param array<string, mixed> $options
   *   Flow options.
   * @param string $number_prefix
   *   The number of the step's parent.
   * @param int $numbered
   *   The numbered steps before it at the same depth.
   *
   * @return array{number: string|null, total: int|null}
   *   NULL for both, since no step is numbered.
   */
  protected function placeStep(array $step, array $rest, int $depth, array $options, string $number_prefix, int $numbered): array {
    return ['number' => NULL, 'total' => NULL];
  }

  /**
   * Seam: answers skipped children. The flow-tree module overrides it.
   *
   * @param list<array<string, mixed>> $steps
   *   The skipped steps.
   */
  protected function skipSteps(array $steps): void {
  }

  /**
   * Seam: walks the children of a step. The flow-tree module overrides it.
   *
   * @param list<array<string, mixed>> $children
   *   The step's children.
   * @param array<string, mixed> $ctx
   *   The flow context of the step.
   * @param array<string, mixed> $options
   *   Flow options.
   *
   * @return string
   *   'done', since no step has children.
   */
  protected function walkChildren(array $children, array $ctx, array $options): string {
    return 'done';
  }

}
