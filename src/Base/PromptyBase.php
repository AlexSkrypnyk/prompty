<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds what every build of Prompty needs, whatever modules it is built with.
 *
 * That is the lifecycle, the public API and the renderers more than 1 module
 * draws with.
 *
 * PromptySeams declares the methods a module can override.
 *
 * The public API is static. A public method that is not static is for the
 * controls, which are objects of their own. Only the library holds an instance,
 * so a script cannot call one.
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 */
abstract class PromptyBase extends PromptySeams {

  /**
   * The types a note can have.
   *
   * Each type has a 'note_<type>' symbol and a 'note_<type>' colour.
   */
  protected const array NOTE_TYPES = ['info', 'success', 'warning', 'error'];

  /**
   * The release version, or the placeholder token in an unreleased copy.
   */
  public const VERSION = '__PROMPTY_VERSION__';

  /**
   * The public methods this build leaves out, each with its module.
   *
   * The names are lowercase. embed.php writes the list when it reduces a
   * build, and a build with every module has none.
   *
   * @var array<string, string>
   */
  protected const array MISSING = [];

  /**
   * Singleton instance.
   *
   * @var static|null
   */
  protected static ?self $instance = NULL;

  /**
   * What the library shares: the objects below and the input stream.
   */
  protected PromptyRuntime $runtime;

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Switches the terminal to raw mode and measures its width.
   */
  protected PromptyTerminal $terminal;

  /**
   * Makes text printable, measures it and wraps it.
   */
  protected PromptyText $text;

  /**
   * Applies the configured colors, symbols and labels.
   */
  protected PromptyStyle $style;

  /**
   * Writes to the output target.
   */
  protected PromptyOutput $output;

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
   * The walk hands it to every widget. The flow module fills it.
   *
   * @var array<int, bool>
   */
  protected array $open = [];

  /**
   * Whether the running flow has drawn its intro, a step or a section.
   */
  protected bool $hasDrawn = FALSE;

  /**
   * Exceptions whose failure has been drawn before they were thrown.
   *
   * @var \WeakMap<\Throwable, true>
   */
  protected \WeakMap $drawnFailures;

  /**
   * Constructs a Prompty instance.
   *
   * @param PromptyRuntime|null $runtime
   *   The runtime to use, or NULL for one with the default configuration.
   */
  protected function __construct(?PromptyRuntime $runtime = NULL) {
    $this->runtime = $runtime ?? new PromptyRuntime();
    $this->settings = $this->runtime->settings;
    $this->terminal = $this->runtime->terminal;
    $this->text = $this->runtime->text;
    $this->style = $this->runtime->style;
    $this->output = $this->runtime->output;
    $this->output->captureWith($this);
    $this->drawnFailures = new \WeakMap();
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
    // PromptyConfig::with() takes the same options in the same order.
    $p->settings->apply(func_get_args(), $p->runtime->input());
  }

  /**
   * Get the resolved configuration array.
   *
   * @return array<string, mixed>
   *   The resolved configuration.
   */
  public static function config(): array {
    return static::instance()->settings->current()->toArray();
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
    $module = static::MISSING[strtolower($name)] ?? NULL;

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
    $p->output->printLines($p->renderNote($message, $type));
  }

  /**
   * Prints an intro banner.
   */
  public static function intro(string $message): void {
    $p = static::instance();
    $p->output->printLines($p->renderIntro($message));
  }

  /**
   * Prints an outro banner.
   */
  public static function outro(string $message): void {
    $p = static::instance();
    $p->output->printLines($p->renderOutro($message, !$p->hasDrawn));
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
    static::instance()->output->printLines($lines);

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
    return static::instance()->style->layered($text, $styles);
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
    return static::instance()->text->stripAnsi($text);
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

    return max(array_map($p->text->displayWidth(...), explode("\n", $text)));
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
    $width = $p->settings->current()->width;

    return $width > 0 ? $width : $p->terminal->detectedColumns();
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
   * Throws an exception whose failure has been drawn, marking it for isDrawn().
   *
   * @param \Throwable $throwable
   *   The exception.
   *
   * @throws \Throwable
   *   Always.
   */
  public function throwDrawn(\Throwable $throwable): never {
    $this->drawnFailures[$throwable] = TRUE;

    throw $throwable;
  }

  /**
   * Returns the styled vertical bar character for the tree connector.
   */
  public function bar(): string {
    return $this->style->mark('bar', 'gray');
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
  public function bodyPrefix(int $depth, array $open): string {
    $indent = $this->settings->current()->spacing['indent'];
    $result = $indent;

    for ($level = 1; $level <= $depth; $level++) {
      $result .= (($open[$level] ?? FALSE) ? $this->bar() : ' ') . $indent;
    }

    return $result;
  }

  /**
   * Returns what starts a widget's body row: the bar, then the indentation.
   *
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return string
   *   The bar and the body prefix.
   */
  protected function gutter(int $depth, array $open): string {
    return $this->bar() . $this->bodyPrefix($depth, $open);
  }

  /**
   * Returns a body row with no text, which is the bar alone at the top level.
   *
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return string
   *   The row.
   */
  protected function emptyRow(int $depth, array $open): string {
    return $depth > 0 ? $this->gutter($depth, $open) : $this->bar();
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
    $message = $this->text->printable($message);
    $gutter = $this->style->mark('intro', 'gray') . $this->settings->current()->spacing['indent'];

    return [
      '',
      ...$this->text->wrap($gutter, $this->style->color($message, 'bold'), $this->gutter(0, [])),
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
    $message = $this->text->printable($message);
    $gutter = $this->style->mark('outro', 'gray') . $this->settings->current()->spacing['indent'];

    // The outro ends the tree, so its continuation rows draw no bar.
    return [
      ...($is_first ? [$this->bar()] : []),
      ...$this->text->wrap($gutter, $this->style->color($message, $color), $this->text->pad($gutter)),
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
    $body = $this->gutter($depth, $open);
    $text_lines = explode("\n", $message);

    $lines = $this->renderMarkedLabel($this->style->styled(array_shift($text_lines), $key), $this->style->mark($key, $key), $depth, $open);

    foreach ($text_lines as $text_line) {
      $lines = array_merge($lines, $this->text->wrapIndented($body, $this->style->styled($text_line, $key), $body));
    }

    $lines[] = $this->emptyRow($depth, $open);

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
  public function renderLabel(string $label, string $symbol, string $color, int $depth = 0, array $open = []): array {
    return $this->renderMarkedLabel($label, $this->style->mark($symbol, $color), $depth, $open);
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
    $gutter = ($depth > 0 ? $this->bar() . $this->labelPrefix($depth, $open) : '') . $marker . $this->settings->current()->spacing['indent'];

    return $this->text->wrapIndented($gutter, $label, $this->gutter($depth, $open));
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
  public function renderDescription(string $description, int $depth = 0, array $open = []): array {
    $gutter = $this->gutter($depth, $open);
    $lines = [];

    foreach (explode("\n", $description) as $text_line) {
      $lines = array_merge($lines, $this->text->wrapIndented($gutter, $this->style->styled($text_line, 'dim_italic'), $gutter));
    }

    $lines[] = $this->emptyRow($depth, $open);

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
  public function renderHint(string $hint, int $depth = 0, array $open = []): array {
    $body_prefix = $this->emptyRow($depth, $open);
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
  public function renderHelp(string $help, int $depth = 0, array $open = []): array {
    if ($help === '') {
      return [];
    }

    $gutter = $this->gutter($depth, $open);
    $lines = [$this->emptyRow($depth, $open)];

    foreach (explode("\n", $help) as $text_line) {
      $lines = array_merge($lines, $this->text->wrapIndented($gutter, $this->style->color($this->text->printable($text_line), 'dim'), $gutter));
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
  public function renderError(?string $error, int $depth = 0, array $open = []): array {
    if ($error === NULL) {
      return [];
    }

    $gutter = $this->gutter($depth, $open);
    $marker = $this->style->symbol('error') . ' ';

    return $this->text->wrap($gutter, $this->style->color($marker . $this->text->printable($error), 'red'), $gutter . $this->text->pad($marker));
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
  public function renderCompleted(string $label, string $value, int $depth = 0, array $open = []): array {
    $label = $this->text->printable($label);
    $value = $this->text->printable($value);

    $gutter = $this->gutter($depth, $open);

    return [
      ...$this->renderLabel($label, 'completed', 'cyan', $depth, $open),
      ...$this->text->wrap($gutter, $this->style->color($value, 'dim'), $gutter),
      $this->emptyRow($depth, $open),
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
  public function renderCancelled(string $label, string $value, int $depth = 0, array $open = []): array {
    $label = $this->text->printable($label);
    $value = $this->text->printable($value);

    $gutter = $this->gutter($depth, $open);
    $cancelled = $this->style->color($this->style->label('cancelled'), 'red');

    return [
      ...$this->renderLabel($label, 'active', 'red', $depth, $open),
      ...$this->text->wrap($gutter, $value === '' ? $cancelled : $this->style->color($value, 'dim') . ' ' . $cancelled, $gutter),
      $this->emptyRow($depth, $open),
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
  public function renderFailed(string $label, string $value, string $error, int $depth = 0, array $open = []): array {
    $label = $this->text->printable($label);
    $value = $this->text->printable($value);

    $gutter = $this->gutter($depth, $open);

    return [
      ...$this->renderLabel($label, 'active', 'red', $depth, $open),
      ...($value === '' ? [] : $this->text->wrap($gutter, $this->style->color($value, 'dim'), $gutter)),
      ...$this->renderError($error, $depth, $open),
      $this->emptyRow($depth, $open),
    ];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function numberLabel(string $label, array $ctx): string {
    return $this->text->printable($label);
  }

}
