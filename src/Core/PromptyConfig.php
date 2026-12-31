<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds 1 complete set of configuration values, which never changes.
 *
 * A call of with() checks the values it is given and returns a new object. The
 * constructor takes whole values and does not check them.
 *
 * The parameters of the constructor and with(), and the keys of toArray(), are
 * the options that Prompty::configure() documents.
 *
 * @prompty-internal
 */
class PromptyConfig {

  /**
   * Unicode symbol set.
   */
  protected const array SYMBOLS_UNICODE = [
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
    'disabled' => '⊘',
    'hint_arrow' => '↳',
    'error' => '▲',
    'scroll_up' => '↑',
    'scroll_down' => '↓',
    'success' => '✓',
    'spinner' => '◒◐◓◑',
    'progress_filled' => '█',
    'progress_empty' => '░',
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
    'mask' => '•',
  ];

  /**
   * ASCII symbol set.
   */
  protected const array SYMBOLS_ASCII = [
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
    'disabled' => ' - ',
    'hint_arrow' => '-->',
    'error' => '!',
    'scroll_up' => '^',
    'scroll_down' => 'v',
    'success' => '+',
    'spinner' => '|/-\\',
    'progress_filled' => '#',
    'progress_empty' => '-',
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
    'mask' => '*',
  ];

  /**
   * ANSI color escape sequences.
   */
  protected const array COLORS = [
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
   * Spacing strings for indentation.
   */
  protected const array SPACING = [
    'indent' => '  ',
    'hint_indent' => '    ',
    'hint_cont' => '      ',
  ];

  /**
   * UI labels.
   */
  protected const array LABELS = [
    'yes' => 'Yes',
    'no' => 'No',
    'cancelled' => '(cancelled)',
    'none' => 'None',
    'separator' => '/',
    'more' => 'more',
    'no_matches' => 'No matches.',
    'required' => 'Required.',
    'limit_min' => 'Choose at least %d.',
    'limit_max' => 'Choose at most %d.',
    'limit_range' => 'Choose %d to %d.',
    'limit_exact' => 'Choose exactly %d.',
    'number' => 'Enter a whole number.',
    'number_min' => 'Enter a whole number, %d or more.',
    'number_max' => 'Enter a whole number, %d or less.',
    'number_range' => 'Enter a whole number from %d to %d.',
    'timeout' => 'Continuing in %d s.',
    'done' => 'Done',
    'failed' => 'Failed',
    'line' => 'line',
    'lines' => 'lines',
    'step_total' => '(%d/%d)',
    'legend_move' => 'move',
    'legend_toggle' => 'toggle',
    'legend_change' => 'change',
    'legend_enter' => 'enter confirm',
    'legend_newline' => 'enter new line',
    'legend_submit' => 'ctrl+d submit',
    'legend_editor' => 'ctrl+g editor',
    'legend_space' => 'space toggle',
    'legend_all' => 'ctrl+a all',
    'legend_invert' => 'ctrl+r invert',
    'legend_type' => 'type to filter',
    'legend_complete' => 'tab complete',
    'legend_yes_no' => 'y/n choose',
    'legend_any_key' => 'any key continue',
    'legend_continue' => 'enter continue',
    'legend_back' => 'back',
    'plain_text' => 'Enter text',
    'plain_textarea' => 'Enter lines of text, then a line with only a period (.)',
    'plain_password' => 'Enter text, which stays hidden',
    'plain_password_shown' => 'Enter text, which shows as you type',
    'plain_select' => 'Enter a number',
    'plain_multiselect' => 'Enter numbers separated by commas, or 0 for none',
    'plain_suggestions' => 'Suggestions:',
    'plain_confirm' => 'Enter %s or %s',
    'plain_pause' => 'Press Enter to continue',
    'plain_disabled' => 'not available',
    'plain_cancel' => ':cancel',
    'plain_cancel_hint' => 'Enter %s to cancel.',
    'plain_back' => ':back',
    'plain_back_hint' => 'Enter %s to go back.',
    'plain_no_back' => 'There is no earlier step.',
    'plain_info' => 'Note:',
    'plain_success' => 'Success:',
    'plain_warning' => 'Warning:',
    'plain_error' => 'Error:',
  ];

  /**
   * The labels that are sprintf() formats, with the values each one takes.
   */
  protected const array LABEL_FORMATS = [
    'step_total' => 'the step number and the total',
    'limit_min' => 'the minimum',
    'limit_max' => 'the maximum',
    'limit_range' => 'the minimum and the maximum',
    'limit_exact' => 'the number of options',
    'number_min' => 'the minimum',
    'number_max' => 'the maximum',
    'number_range' => 'the minimum and the maximum',
    'timeout' => 'the seconds left',
    'plain_confirm' => 'the yes and the no label',
    'plain_cancel_hint' => 'the command',
    'plain_back_hint' => 'the command',
  ];

  /**
   * Ctrl keys a terminal sends as cancel, backspace, tab and enter.
   *
   * The names readKey() gives them are the names of those keys, so none can
   * be the back key.
   */
  protected const array RESERVED_CTRL_KEYS = ['ctrl-c', 'ctrl-h', 'ctrl-i', 'ctrl-j', 'ctrl-m'];

  /**
   * The symbols in use: the unicode, the ASCII or the plain set.
   *
   * @var array<string, string>
   */
  public readonly array $symbols;

  /**
   * The colors in use: every one is '' without ANSI and in plain mode.
   *
   * @var array<string, string>
   */
  public readonly array $colors;

  /**
   * Unicode symbol set.
   *
   * @var array<string, string>
   */
  protected readonly array $symbolsUnicode;

  /**
   * ASCII symbol set.
   *
   * @var array<string, string>
   */
  protected readonly array $symbolsAscii;

  /**
   * The color sequences, kept while ANSI is off.
   *
   * @var array<string, string>
   */
  protected readonly array $palette;

  /**
   * The spacing in use: every string is '' in plain mode.
   *
   * @var array<string, string>
   */
  public readonly array $spacing;

  /**
   * The spacing strings, kept while plain mode is on.
   *
   * @var array<string, string>
   */
  protected readonly array $indentation;

  /**
   * UI labels.
   *
   * @var array<string, string>
   */
  public readonly array $labels;

  /**
   * Whether to use unicode symbols.
   */
  public readonly bool $useUnicode;

  /**
   * Whether to emit ANSI color codes, which plain mode never does.
   */
  public readonly bool $useAnsi;

  /**
   * Whether ANSI color codes are allowed outside plain mode.
   */
  protected readonly bool $isAnsiAllowed;

  /**
   * Environment variable prefix for auto-discovery.
   */
  public readonly string $envPrefix;

  /**
   * Values treated as TRUE when coercing a discovered value.
   *
   * @var list<string>
   */
  public readonly array $truthy;

  /**
   * Values treated as FALSE when coercing a discovered value.
   *
   * @var list<string>
   */
  public readonly array $falsy;

  /**
   * Where rendered output is written (NULL = echo).
   *
   * @var resource|\Closure|null
   */
  public readonly mixed $output;

  /**
   * Whether widgets read input, or answer from their default.
   */
  public readonly bool $isInteractive;

  /**
   * Options or suggestions a widget draws at once (0 = all).
   *
   * Applies to select, multiselect, suggest and path. In path, 0 draws 10.
   */
  public readonly int $scroll;

  /**
   * Terminal columns that rendered lines wrap to (0 = detect).
   */
  public readonly int $width;

  /**
   * Whether an active widget draws the keys it accepts under it.
   */
  public readonly bool $showLegend;

  /**
   * The key that steps back to the previous step in a flow ('' = none).
   */
  public readonly string $backKey;

  /**
   * Seconds a widget waits for a key before its default answers (0 = forever).
   */
  public readonly int $timeout;

  /**
   * Whether widgets print a question once and read a line for the answer.
   */
  public readonly bool $isPlain;

  /**
   * Constructs a configuration from whole values, without checking them.
   *
   * @param array<string, string> $symbols_unicode
   *   Unicode symbol set.
   * @param array<string, string> $symbols_ascii
   *   ASCII symbol set.
   * @param array<string, string> $colors
   *   ANSI color escape sequences.
   * @param array<string, string> $spacing
   *   Spacing strings.
   * @param array<string, string> $labels
   *   UI labels.
   * @param bool|null $unicode
   *   Whether to use unicode symbols, or NULL to detect it from the locale.
   * @param bool|null $ansi
   *   Whether to emit ANSI color codes, or NULL to detect it from the
   *   environment.
   * @param string $env_prefix
   *   Environment variable prefix.
   * @param list<string> $truthy
   *   Values treated as TRUE.
   * @param list<string> $falsy
   *   Values treated as FALSE.
   * @param resource|\Closure|null $output
   *   Where rendered output is written (NULL = echo).
   * @param bool $interactive
   *   Whether widgets read input.
   * @param int $scroll
   *   Options a widget draws at once (0 = all).
   * @param int $width
   *   Terminal columns to wrap to (0 = detect).
   * @param bool $legend
   *   Whether to draw the keys each widget accepts.
   * @param string $back_key
   *   The key that steps back in a flow ('' = none).
   * @param int $timeout
   *   Seconds a widget waits for a key (0 = forever).
   * @param bool|null $plain
   *   Whether widgets print a question once and read a line, or NULL to detect
   *   it from the environment.
   */
  public function __construct(
    array $symbols_unicode = self::SYMBOLS_UNICODE,
    array $symbols_ascii = self::SYMBOLS_ASCII,
    array $colors = self::COLORS,
    array $spacing = self::SPACING,
    array $labels = self::LABELS,
    ?bool $unicode = NULL,
    ?bool $ansi = NULL,
    string $env_prefix = 'PROMPTY_',
    array $truthy = ['1', 'true', 'yes'],
    array $falsy = ['0', 'false', 'no'],
    mixed $output = NULL,
    bool $interactive = TRUE,
    int $scroll = 0,
    int $width = 0,
    bool $legend = FALSE,
    string $back_key = 'ctrl-u',
    int $timeout = 0,
    ?bool $plain = NULL,
  ) {
    $this->symbolsUnicode = $symbols_unicode;
    $this->symbolsAscii = $symbols_ascii;
    $this->palette = $colors;
    $this->indentation = $spacing;
    $this->labels = $labels;
    $this->isPlain = $plain ?? static::detectPlain();
    $this->useUnicode = $unicode ?? static::detectUnicode();
    $this->isAnsiAllowed = $ansi ?? static::detectAnsi();
    $this->useAnsi = $this->isAnsiAllowed && !$this->isPlain;
    $this->envPrefix = $env_prefix;
    $this->truthy = $truthy;
    $this->falsy = $falsy;
    $this->output = $output;
    $this->isInteractive = $interactive;
    $this->scroll = $scroll;
    $this->width = $width;
    $this->showLegend = $legend;
    $this->backKey = $back_key;
    $this->timeout = $timeout;
    $this->spacing = $this->isPlain ? array_fill_keys(array_keys($spacing), '') : $spacing;
    $this->symbols = match (TRUE) {
      $this->isPlain => static::plainSymbols($labels),
      $this->useUnicode => $symbols_unicode,
      default => $symbols_ascii,
    };
    $this->colors = $this->useAnsi ? $colors : array_fill_keys(array_keys($colors), '');
  }

  /**
   * Returns a configuration with some of the values changed.
   *
   * The symbols, colors, spacing and labels given are merged over the current
   * ones. Any other value replaces the current one. NULL keeps it.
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
   *   Whether to use unicode symbols.
   * @param bool|null $ansi
   *   Whether to emit ANSI color codes.
   * @param string|null $env_prefix
   *   Environment variable prefix.
   * @param list<string>|null $truthy
   *   Values treated as TRUE.
   * @param list<string>|null $falsy
   *   Values treated as FALSE.
   * @param mixed $output
   *   A writable stream resource, or a callable that receives each chunk.
   * @param bool|string|null $interactive
   *   Whether widgets read input. 'auto' is TRUE when $input is given or STDIN
   *   is a terminal.
   * @param int|null $scroll
   *   Options a widget draws at once (0 = all).
   * @param int|null $width
   *   Terminal columns to wrap to (0 = detect).
   * @param bool|null $legend
   *   Whether to draw the keys each widget accepts.
   * @param string|null $back_key
   *   The key that steps back in a flow ('' = none).
   * @param int|null $timeout
   *   Seconds a widget waits for a key (0 = forever).
   * @param bool|null $plain
   *   Whether widgets print a question once and read a line for the answer.
   * @param resource|null $input
   *   The stream that keys are read from, or NULL for STDIN.
   *
   * @return self
   *   The new configuration.
   *
   * @throws \InvalidArgumentException
   *   When a value is not valid.
   */
  public function with(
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
    ?int $timeout = NULL,
    ?bool $plain = NULL,
    mixed $input = NULL,
  ): self {
    $symbols_unicode = $this->merged('symbols_unicode', $symbols_unicode, $this->symbolsUnicode);
    $symbols_ascii = $this->merged('symbols_ascii', $symbols_ascii, $this->symbolsAscii);
    $colors = $this->merged('colors', $colors, $this->palette);
    $spacing = $this->merged('spacing', $spacing, $this->indentation);

    $merged_labels = $this->merged('labels', $labels, $this->labels);

    foreach (array_intersect_key($labels ?? [], static::LABEL_FORMATS) as $name => $format) {
      $this->assertLabelFormat($name, $format);
    }

    $this->assertList('truthy', $truthy);
    $this->assertList('falsy', $falsy);
    $output = $output === NULL ? $this->output : $this->resolveOutput($output);

    if (is_string($interactive)) {
      if ($interactive !== 'auto') {
        throw new \InvalidArgumentException(sprintf('Interactive "%s" for "interactive" is not valid. Use TRUE to read input, FALSE to answer without reading it, or "auto" to read input only when STDIN is a terminal.', $interactive));
      }

      $interactive = $input !== NULL || stream_isatty(STDIN);
    }

    static::assertScroll($scroll ?? 0, 'scroll');

    if ($width !== NULL && $width < 0) {
      throw new \InvalidArgumentException(sprintf('Width %d for "width" is not valid. Use 0 to detect the terminal width, or the number of columns to wrap to.', $width));
    }

    $this->assertBackKey($back_key ?? '');
    static::assertTimeout($timeout ?? 0, 'timeout');

    return new self(
      $symbols_unicode,
      $symbols_ascii,
      $colors,
      $spacing,
      $merged_labels,
      $unicode ?? $this->useUnicode,
      $ansi ?? $this->isAnsiAllowed,
      $env_prefix ?? $this->envPrefix,
      $truthy ?? $this->truthy,
      $falsy ?? $this->falsy,
      $output,
      $interactive ?? $this->isInteractive,
      $scroll ?? $this->scroll,
      $width ?? $this->width,
      $legend ?? $this->showLegend,
      $back_key ?? $this->backKey,
      $timeout ?? $this->timeout,
      $plain ?? $this->isPlain,
    );
  }

  /**
   * Returns the values keyed by option name.
   *
   * @return array<string, mixed>
   *   The values, with the symbols in use under 'symbols'. The colors, the
   *   spacing and 'ansi' are the ones in use.
   */
  public function toArray(): array {
    return [
      'symbols_unicode' => $this->symbolsUnicode,
      'symbols_ascii' => $this->symbolsAscii,
      'symbols' => $this->symbols,
      'colors' => $this->colors,
      'spacing' => $this->spacing,
      'labels' => $this->labels,
      'unicode' => $this->useUnicode,
      'ansi' => $this->useAnsi,
      'env_prefix' => $this->envPrefix,
      'truthy' => $this->truthy,
      'falsy' => $this->falsy,
      'output' => $this->output,
      'interactive' => $this->isInteractive,
      'scroll' => $this->scroll,
      'width' => $this->width,
      'legend' => $this->showLegend,
      'back_key' => $this->backKey,
      'timeout' => $this->timeout,
      'plain' => $this->isPlain,
    ];
  }

  /**
   * Rejects a scroll size that cannot be drawn.
   *
   * @param int $scroll
   *   The supplied scroll size.
   * @param string $subject
   *   What the size is for, as printable text.
   *
   * @throws \InvalidArgumentException
   *   When the size is negative.
   */
  public static function assertScroll(int $scroll, string $subject): void {
    if ($scroll < 0) {
      throw new \InvalidArgumentException(sprintf('Scroll size %d for "%s" is not valid. Use 0 to show every option, or the number of options to show at once.', $scroll, $subject));
    }
  }

  /**
   * Rejects a timeout that cannot be waited for.
   *
   * @param int $timeout
   *   The supplied number of seconds.
   * @param string $subject
   *   What the timeout is for, as printable text.
   *
   * @throws \InvalidArgumentException
   *   When the timeout is negative.
   */
  public static function assertTimeout(int $timeout, string $subject): void {
    if ($timeout < 0) {
      throw new \InvalidArgumentException(sprintf('Timeout %d for "%s" is not valid. Use 0 to wait forever, or the number of seconds to wait for a key.', $timeout, $subject));
    }
  }

  /**
   * Detects whether the locale uses UTF-8.
   */
  protected static function detectUnicode(): bool {
    $lang = getenv('LANG') ?: getenv('LC_ALL') ?: getenv('LC_CTYPE') ?: setlocale(LC_CTYPE, '0') ?: '';

    return stripos($lang, 'utf') !== FALSE;
  }

  /**
   * Detects whether the environment allows ANSI color codes.
   */
  protected static function detectAnsi(): bool {
    return in_array(getenv('NO_COLOR'), [FALSE, ''], TRUE) && getenv('TERM') !== 'dumb';
  }

  /**
   * Detects whether the environment asks for plain mode.
   *
   * The name does not start with the default environment prefix, because
   * PROMPTY_PLAIN answers a step with the key 'plain'.
   */
  protected static function detectPlain(): bool {
    return filter_var(getenv('PLAIN_PROMPTS'), FILTER_VALIDATE_BOOL);
  }

  /**
   * Returns the symbols of plain mode.
   *
   * A symbol that carries a meaning is a word there, and any other is ''.
   *
   * @param array<string, string> $labels
   *   The UI labels, which hold the words.
   *
   * @return array<string, string>
   *   The symbols.
   */
  protected static function plainSymbols(array $labels): array {
    $symbols = array_fill_keys(array_keys(self::SYMBOLS_ASCII), '');

    foreach (['info', 'success', 'warning', 'error'] as $type) {
      $word = $labels['plain_' . $type] ?? '';
      // The text of a note follows its symbol and the indentation, which is ''.
      $symbols['note_' . $type] = $word === '' ? '' : $word . ' ';
    }

    return array_replace($symbols, ['error' => $labels['plain_error'] ?? '', 'ellipsis' => '...', 'mask' => '*']);
  }

  /**
   * Merges overrides over the values they change.
   *
   * @param string $parameter
   *   The parameter that supplied the overrides.
   * @param array<string, string>|null $overrides
   *   The supplied overrides, or NULL for none.
   * @param array<string, string> $values
   *   The current values, whose keys are the valid set.
   *
   * @return array<string, string>
   *   The merged values.
   *
   * @throws \InvalidArgumentException
   *   When a key is not part of the valid set.
   */
  protected function merged(string $parameter, ?array $overrides, array $values): array {
    $overrides ??= [];

    foreach (array_keys($overrides) as $key) {
      if (!array_key_exists($key, $values)) {
        throw new \InvalidArgumentException(sprintf('Configuration key "%s" for "%s" is not valid. Available keys: %s.', $key, $parameter, implode(', ', array_keys($values))));
      }
    }

    return array_replace($values, $overrides);
  }

  /**
   * Rejects a list that holds nothing usable.
   *
   * @param string $parameter
   *   The parameter that supplied the values.
   * @param list<string>|null $values
   *   The supplied values, or NULL for none.
   *
   * @throws \InvalidArgumentException
   *   When the list is empty or holds a blank value.
   */
  protected function assertList(string $parameter, ?array $values): void {
    if ($values === []) {
      throw new \InvalidArgumentException(sprintf('No values declared for "%s". Provide at least one value.', $parameter));
    }

    foreach ($values ?? [] as $value) {
      // Values are matched after trimming, so a blank entry would match an
      // empty discovered value, which the widget otherwise rejects.
      if (trim($value) === '') {
        throw new \InvalidArgumentException(sprintf('Blank value declared for "%s". Every value must hold a non-space character.', $parameter));
      }
    }
  }

  /**
   * Rejects a label format that sprintf() cannot fill.
   *
   * @param string $name
   *   The label, which is a key of LABEL_FORMATS.
   * @param string $format
   *   The format.
   *
   * @throws \InvalidArgumentException
   *   When the format needs more arguments than the default format of the
   *   label or holds an unknown conversion.
   */
  protected function assertLabelFormat(string $name, string $format): void {
    $default = static::LABELS[$name];

    try {
      sprintf($format, ...array_fill(0, substr_count($default, '%'), 1));
    }
    catch (\ValueError | \ArgumentCountError $error) {
      throw new \InvalidArgumentException(sprintf('Format "%s" for the "%s" label is not valid (%s). Use a format that takes %s, such as "%s".', $format, $name, $error->getMessage(), static::LABEL_FORMATS[$name], $default), 0, $error);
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
   * Validates an output target and returns it in the form it is written to.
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
  protected function resolveOutput(mixed $output) {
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

}
