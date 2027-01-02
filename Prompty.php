<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * The static API of the library.
 *
 * @phpstan-type PromptyAnswers array<string, string|int|bool|list<string>|null>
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
final class Prompty {

  /**
   * The release version, or the placeholder token in an unreleased copy.
   */
  public const string VERSION = '__PROMPTY_VERSION__';

  /**
   * The modules this build holds.
   */
  public const array MODULES = [
    'base',
    'input',
    'text',
    'textarea',
    'password',
    'number',
    'select',
    'multiselect',
    'suggest',
    'path',
    'confirm',
    'pause',
    'flow',
    'tasks',
    'table-box',
  ];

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
   * The only instance.
   *
   * @var self|null
   *   NULL until the first call.
   */
  protected static ?self $instance = NULL;

  /**
   * What the library shares: the configuration, the output and the input.
   */
  protected PromptyRuntime $runtime;

  /**
   * Constructs a Prompty instance.
   *
   * @param PromptyRuntime $runtime
   *   The runtime to use.
   */
  protected function __construct(PromptyRuntime $runtime) {
    $this->runtime = $runtime;
  }

  /**
   * Returns the runtime of the only instance, which the first call creates.
   */
  protected static function runtime(): PromptyRuntime {
    self::$instance ??= new self(new PromptyRuntime());

    return self::$instance->runtime;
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
   *   Options a select or multiselect, or suggestions a suggest or path, draws
   *   at once. 0 draws every one, or 10 in a path.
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
   * @param int|null $timeout
   *   Seconds each widget waits for a key before it answers from its default.
   *   0 waits forever, and is the setting until set.
   * @param bool|null $plain
   *   Print each question once and read a typed line for the answer (TRUE), or
   *   draw widgets that redraw in place (FALSE). NULL keeps the current
   *   setting, which the PLAIN_PROMPTS environment variable decides until set.
   *
   * @throws \InvalidArgumentException
   *   When a map holds an unknown key, a list is empty or holds a blank value,
   *   $output is not a writable stream or a callable, $interactive is a
   *   string other than 'auto', $scroll, $width or $timeout is negative,
   *   $back_key is not a Ctrl key free for stepping back, or a label that is a
   *   sprintf() format, such as 'step_total', cannot be filled with its values.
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
    ?int $timeout = NULL,
    ?bool $plain = NULL,
  ): void {
    $r = self::runtime();
    // PromptyConfig::with() takes the same options in the same order.
    $r->settings->apply(func_get_args(), $r->input());
  }

  /**
   * Get the resolved configuration array.
   *
   * @return array<string, mixed>
   *   The resolved configuration.
   */
  public static function config(): array {
    return self::runtime()->settings->current()->toArray();
  }

  /**
   * Get the collected results from the last flow.
   *
   * @return PromptyAnswers
   *   The collected results, with NULL for a skipped step.
   */
  public static function results(): array {
    return self::runtime()->results;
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
    return self::runtime()->isDrawn($throwable);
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
    return str_starts_with(self::VERSION, '__') ? 'development' : self::VERSION;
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
    return in_array($module, self::MODULES, TRUE);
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
  public static function __callStatic(string $name, #[\SensitiveParameter] array $arguments): never {
    PromptyRuntime::rejectCall('Prompty', $name, self::MISSING);
  }

  /**
   * Prints an informational, success, warning or error message.
   *
   * The type's symbol takes the place of the bar on the first line, and the
   * message is drawn in the type's color.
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
    $r = self::runtime();
    PromptyNote::assertType($type);
    $r->output->printLines($r->note->lines($message, $type));
  }

  /**
   * Prints an intro banner.
   *
   * @param string $message
   *   The message.
   */
  public static function intro(string $message): void {
    $r = self::runtime();
    $r->output->printLines($r->banner->opening($message));
  }

  /**
   * Prints an outro banner.
   *
   * @param string $message
   *   The message.
   */
  public static function outro(string $message): void {
    $r = self::runtime();
    $r->output->printLines($r->banner->closing($message, !$r->hasDrawn));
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
    self::runtime()->output->printLines($lines);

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
    return self::runtime()->style->layered($text, $styles);
  }

  /**
   * Removes ANSI escape sequences from text.
   *
   * No escape byte or C1 control is left. Other control characters, such as
   * newlines, tabs and carriage returns, stay.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return string
   *   The text without its escape sequences.
   */
  public static function strip(string $text): string {
    return self::runtime()->text->strip($text);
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
    return max(array_map(self::runtime()->text->displayWidth(...), explode("\n", $text)));
  }

  /**
   * Returns the terminal width Prompty wraps its lines to.
   *
   * @return int
   *   The configured 'width', a positive COLUMNS environment variable, the
   *   width 'stty size' reports, or 80, in that order.
   */
  public static function terminalWidth(): int {
    $r = self::runtime();

    // Reading the frame width would fix it until the next frame is printed.
    $width = $r->settings->current()->width;

    return $width > 0 ? $width : $r->terminal->detectedColumns();
  }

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
   * @param bool $editor
   *   TRUE to let Ctrl+G open the text in the editor that the VISUAL or EDITOR
   *   environment variable names. The text is written to a temporary file
   *   while the editor runs. The key does nothing when neither variable is
   *   set, or when Ctrl+G is the back key.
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
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return string|null
   *   The entered string, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When a discovered value, or the default answered without input, is blank
   *   while $required is set, or fails $validate. Also when $timeout is
   *   negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module text
   */
  public static function text(
    string $label,
    #[\SensitiveParameter] string $default = '',
    string $placeholder = '',
    string $description = '',
    bool $editor = FALSE,
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?string {
    return self::ask(PromptyTextControl::class, get_defined_vars());
  }

  /**
   * Renders a text input for several lines.
   *
   * Enter starts a new line and Ctrl+D submits, also when Ctrl+D is the back
   * key of the flow. The submit key is drawn below the input.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param string $default
   *   Pre-filled value that the first printable key replaces. Any other key
   *   edits it, and Enter adds a line to it. Also the answer when no input is
   *   read.
   * @param string $placeholder
   *   Placeholder text shown while the input is empty. It is never the answer.
   * @param string $description
   *   Optional description rendered below the label.
   * @param int $rows
   *   The rows of text shown at once. A longer text scrolls.
   * @param bool $editor
   *   TRUE to let Ctrl+G open the text in the editor that the VISUAL or EDITOR
   *   environment variable names. The text is written to a temporary file
   *   while the editor runs. The key does nothing when neither variable is
   *   set, or when Ctrl+G is the back key.
   * @param string $help
   *   Optional help rendered below the input while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It keeps its newlines
   *   and is not trimmed. A blank value resolves to $default.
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
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return string|null
   *   The entered string with its newlines as "\n", or NULL when the widget is
   *   cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $rows is below 1. When a discovered value, or the default answered
   *   without input, is blank while $required is set, or fails $validate. Also
   *   when $timeout is negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module textarea
   */
  public static function textarea(
    string $label,
    #[\SensitiveParameter] string $default = '',
    string $placeholder = '',
    string $description = '',
    int $rows = 5,
    bool $editor = FALSE,
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?string {
    return self::ask(PromptyTextareaControl::class, get_defined_vars());
  }

  /**
   * Renders a text input that never shows what is typed.
   *
   * The input draws 1 mask symbol for each typed character. An answered,
   * cancelled or rejected widget draws a mask of a fixed length instead, and
   * an exception message quotes that mask. An empty answer draws no mask.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param string $description
   *   Optional description rendered below the label.
   * @param string $help
   *   Optional help rendered below the input while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It is trimmed.
   * @param callable|null $transform
   *   Optional transform. Receives the answer string and returns the string
   *   the widget answers with.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with. Checked after $transform and before $validate.
   * @param callable|null $validate
   *   Optional validator. Receives the answer string and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not. The message is drawn as given, so it must not
   *   hold the answer.
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return string|null
   *   The entered string, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When a discovered value, or the empty answer given without input, is
   *   blank while $required is set, or fails $validate. Also when $timeout is
   *   negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module password
   */
  public static function password(
    string $label,
    string $description = '',
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?string {
    return self::ask(PromptyPasswordControl::class, get_defined_vars());
  }

  /**
   * Renders an input that accepts only a whole number.
   *
   * A key that can't be part of a number does nothing. The up and down keys
   * change the number by $step and stop at the limits. An empty input is
   * rejected, since NULL means that the widget is cancelled.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param int|null $default
   *   Pre-filled number. The first typed digit replaces it.
   * @param string $description
   *   Optional description rendered below the label.
   * @param int|null $min
   *   The lowest answer. NULL sets no limit.
   * @param int|null $max
   *   The highest answer. NULL sets no limit.
   * @param int $step
   *   How much an arrow key changes the number. A typed number does not have
   *   to be a multiple of it.
   * @param string $help
   *   Optional help rendered below the input while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. A blank value takes
   *   the default.
   * @param callable|null $transform
   *   Optional transform. Receives the number and returns the integer the
   *   widget answers with, which is not checked against the limits.
   * @param bool|string $required
   *   TRUE to reject an empty input with the 'required' label, or the message
   *   to reject it with. FALSE rejects it with the message for the limits.
   * @param callable|null $validate
   *   Optional validator. Receives the number and the flow results collected
   *   so far, and returns NULL when the answer is valid or an error message
   *   when it is not.
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return int|null
   *   The number, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $min is above $max, $step is below 1, $default or a discovered value
   *   is not a whole number within the limits, there is no $default to answer
   *   with when no input is read, or an answer given without input fails
   *   $validate. Also when $timeout is negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than an integer, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module number
   */
  public static function number(
    string $label,
    #[\SensitiveParameter] ?int $default = NULL,
    string $description = '',
    ?int $min = NULL,
    ?int $max = NULL,
    int $step = 1,
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?int {
    return self::ask(PromptyNumberControl::class, get_defined_vars());
  }

  /**
   * Renders a single-select widget, returning the chosen option key.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string|array<int|string, string>> $options
   *   Map of option key to display label. Must not be empty. A nested map is a
   *   group: its key is the heading drawn above its options. A group must not
   *   be empty, and an option key can appear only once.
   * @param string $default
   *   Option key to focus initially. An empty string focuses the first enabled
   *   option; anything else must be the key of an enabled option.
   * @param string $description
   *   Optional description rendered below the label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint text.
   * @param array<int|string, string> $disabled
   *   Map of option key to the reason the option can't be chosen. The option
   *   is drawn with its reason, and never takes focus. Every key must be a key
   *   of $options, and at least 1 option must stay enabled.
   * @param int|null $scroll
   *   Options drawn at once; the window shifts to keep the focused option in
   *   view. 0 draws every option, and NULL uses the configured value.
   * @param bool $filter
   *   TRUE to narrow $options to the ones whose label contains the typed text,
   *   ignoring case. The answer is still the key of 1 of $options.
   * @param string $help
   *   Optional help rendered below the options while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. Must be the key of an
   *   enabled option. A blank value is rejected: a single choice has no answer
   *   that means "nothing chosen".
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
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return string|null
   *   The selected option key, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options or a group in it is empty, an option key is declared
   *   twice, every option is disabled, a key of $disabled is not an option
   *   key, a default or discovered value is not the key of an enabled option,
   *   $scroll is negative, or the answer resolved without input is blank while
   *   $required is set, or fails $validate. Also when $timeout is negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module select
   */
  public static function select(
    string $label,
    array $options = [],
    #[\SensitiveParameter] string $default = '',
    string $description = '',
    array $hints = [],
    array $disabled = [],
    ?int $scroll = NULL,
    bool $filter = FALSE,
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?string {
    return self::ask(PromptySelectControl::class, get_defined_vars());
  }

  /**
   * Renders a multi-select widget, returning an array of chosen option keys.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string|array<int|string, string>> $options
   *   Map of option key to display label. Must not be empty. A nested map is a
   *   group: its key is the heading drawn above its options. A group must not
   *   be empty, and an option key can appear only once.
   * @param list<int|string> $default
   *   Option keys pre-checked when the widget is rendered interactively, and
   *   the answer when it is not. Every entry must be the key of an enabled
   *   option; an empty list pre-checks nothing.
   * @param string $description
   *   Optional description rendered below the label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint text.
   * @param array<int|string, string> $disabled
   *   Map of option key to the reason the option can't be chosen. The option
   *   is drawn with its reason, and never takes focus. Every key must be a key
   *   of $options, and at least 1 option must stay enabled.
   * @param int|null $scroll
   *   Options drawn at once; the window shifts to keep the focused option in
   *   view, and opens on the first pre-checked option. 0 draws every option,
   *   and NULL uses the configured value.
   * @param bool $filter
   *   TRUE to narrow $options to the ones whose label contains the typed text,
   *   ignoring case. Space toggles the focused option and is never typed. An
   *   option stays checked while it is hidden.
   * @param string|\Closure $order
   *   The order of the answered keys. 'options' follows $options. 'default'
   *   puts the keys of $default first, in $default order, then the rest in
   *   option order. 'selection' follows the order the keys were checked, with
   *   $default checked first; a discovered value keeps the order it gives.
   *   A closure is a comparator, as for usort(): it receives 2 option keys
   *   and returns an int. Keys it ranks equal keep the 'selection' order.
   * @param int|null $min
   *   The fewest options to accept, or NULL for no limit. The limits are drawn
   *   below the options, and checked after $required and before $validate.
   * @param int|null $max
   *   The most options to accept, or NULL for no limit. A key that would check
   *   an option and exceed it shows a message instead.
   * @param string $help
   *   Optional help rendered below the options while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. Every entry must be
   *   the key of an enabled option. A blank value selects nothing.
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
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return list<string>|null
   *   The selected option keys, deduplicated and in $order, or NULL when the
   *   widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options or a group in it is empty, an option key is declared
   *   twice, every option is disabled, a key of $disabled is not an option
   *   key, a default or discovered entry is not the key of an enabled option,
   *   $scroll is negative, $order is not a known order, $min or $max is
   *   negative, $min is above $max or the number of enabled options, or the
   *   answer resolved without input is empty while $required is set, is
   *   outside the limits, or fails $validate. Also when $timeout is negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a list of strings, an
   *   $order closure returns anything other than an int, or $validate returns
   *   neither NULL nor a string.
   *
   * @prompty-module multiselect
   */
  public static function multiselect(
    string $label,
    array $options = [],
    #[\SensitiveParameter] array $default = [],
    string $description = '',
    array $hints = [],
    array $disabled = [],
    ?int $scroll = NULL,
    bool $filter = FALSE,
    string|\Closure $order = 'options',
    ?int $min = NULL,
    ?int $max = NULL,
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?array {
    return self::ask(PromptyMultiselectControl::class, get_defined_vars());
  }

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
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return string|null
   *   The focused suggestion, or the typed text when no suggestion is focused,
   *   or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is an empty list, $scroll is negative, or the answer
   *   resolved without input is blank while $required is set or fails
   *   $validate. Also when $timeout is negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module suggest
   */
  public static function suggest(
    string $label,
    array|\Closure $options = [],
    #[\SensitiveParameter] string $default = '',
    string $placeholder = '',
    string $description = '',
    ?int $scroll = NULL,
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?string {
    return self::ask(PromptySuggestControl::class, get_defined_vars());
  }

  /**
   * Renders a text input that completes file and directory names.
   *
   * The suggestions are the entries of the typed directory that start with the
   * rest of the text. The widget lists directories and opens no file. A path
   * that does not exist is a valid answer.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param string $default
   *   Pre-filled path, and the answer when it is submitted unedited or no input
   *   is read. Typing adds to a default that ends with a separator, and
   *   replaces any other one.
   * @param string $placeholder
   *   Placeholder text shown when the input is empty. It is never the answer.
   * @param string $description
   *   Optional description rendered below the label.
   * @param int|null $scroll
   *   Entries drawn at once. 0 draws every entry, and NULL uses the configured
   *   value, or 10 when that value is 0.
   * @param bool $directories_only
   *   Suggest only directories. It does not reject a path to a file.
   * @param string $help
   *   Optional help rendered below the suggestions while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It is trimmed, and an
   *   empty result resolves to $default.
   * @param callable|null $transform
   *   Optional transform. Receives the path and returns the string the widget
   *   answers with.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with.
   * @param callable|null $validate
   *   Optional validator. Receives the path and the flow results collected so
   *   far, and returns NULL when the answer is valid or an error message when
   *   it is not.
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return string|null
   *   The path, with a '~' at its start replaced by the home directory, or
   *   NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $scroll is negative, or the answer resolved without input is blank
   *   while $required is set or fails $validate. Also when $timeout is
   *   negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module path
   */
  public static function path(
    string $label,
    #[\SensitiveParameter] string $default = '',
    string $placeholder = '',
    string $description = '',
    ?int $scroll = NULL,
    bool $directories_only = FALSE,
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?string {
    return self::ask(PromptyPathControl::class, get_defined_vars());
  }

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
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return bool|null
   *   TRUE for yes and FALSE for no, or NULL when the widget is cancelled or
   *   answered no with $cancel_on_no.
   *
   * @throws \InvalidArgumentException
   *   When a discovered value appears in neither the truthy nor falsy list, or
   *   the answer resolved without input fails $validate. Also when $timeout is
   *   negative.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a boolean, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module confirm
   */
  public static function confirm(
    string $label,
    #[\SensitiveParameter] bool $default = TRUE,
    string $description = '',
    bool $cancel_on_no = FALSE,
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ): ?bool {
    return self::ask(PromptyConfirmControl::class, get_defined_vars());
  }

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
   * @param int|null $timeout
   *   Seconds to wait for a key before the widget answers as it does when no
   *   input is read. They are counted down below the input, and any key stops
   *   the countdown. 0 waits forever, and NULL uses the configured value.
   *
   * @return bool|null
   *   TRUE once a key continues or the time is up, or NULL when the widget is
   *   cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $timeout is negative.
   *
   * @prompty-module pause
   */
  public static function pause(
    string $label,
    string $description = '',
    string $help = '',
    bool $enter_only = FALSE,
    bool $erase = FALSE,
    ?int $timeout = NULL,
  ): ?bool {
    return self::ask(PromptyPauseControl::class, get_defined_vars());
  }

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
   * action, since a stream prints each line as it arrives. Plain mode prints
   * the label before the action too.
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
   *
   * @return mixed
   *   The action's return value.
   *
   * @throws \UnexpectedValueException
   *   When a $hint, $success or $failure callable returns anything other than
   *   a string.
   *
   * @prompty-module tasks
   */
  public static function task(
    string $label,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
    bool $stream = FALSE,
  ): mixed {
    $r = self::runtime();

    return (new PromptyTask($r, new PromptyStepContext($r->text), $label, $action, $hint, $success, $failure, $stream))->run();
  }

  /**
   * Runs an action for each item, and draws a bar of how many are done.
   *
   * While the items are worked through, a bar under the label shows the number
   * of finished items and the total. Once the last one is done, the label, the
   * hint and a result line replace the bar.
   *
   * Without a live terminal, and inside a streamed task's action, no bar is
   * drawn. The rest is printed as it is for task().
   *
   * An exception from the action stops the work and draws the failure line,
   * then is rethrown. FALSE is a result like any other, not a failure.
   *
   * @param string $label
   *   The label shown to the user.
   * @param array<mixed> $items
   *   The items to work through, in order. With no items, the action is not
   *   called, no bar is drawn and the work succeeds.
   * @param callable $action
   *   The work to run for 1 item, which it receives.
   * @param string|callable $hint
   *   Optional dim line under the label once the work ends, or a callable that
   *   receives the results and returns the line. A callable is not called when
   *   the action throws.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the results and
   *   returns the line. '' draws the 'done' label.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the exception
   *   and returns the line. '' draws the exception message, or the 'failed'
   *   label when there is none.
   *
   * @return array<mixed>
   *   The action's return values, in the order of the items and under their
   *   keys.
   *
   * @throws \UnexpectedValueException
   *   When a $hint, $success or $failure callable returns anything other than
   *   a string.
   *
   * @prompty-module tasks
   */
  public static function progress(
    string $label,
    array $items,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
  ): array {
    $r = self::runtime();

    return (array) (new PromptyProgress($r, new PromptyStepContext($r->text), $label, $items, $action, $hint, $success, $failure))->run();
  }

  /**
   * Starts a flow, returning the builder that declares and runs its steps.
   *
   * @return \AlexSkrypnyk\Prompty\PromptyFlow
   *   An empty flow.
   *
   * @prompty-module flow
   */
  public static function flow(): PromptyFlow {
    // The instance is looked up when the flow runs, because it can be replaced
    // after the flow is built.
    return new PromptyFlow(static fn(array $steps, array $options): ?array => (new PromptyFlowRunner(self::runtime()))->runSteps($steps, $options));
  }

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
    $r = self::runtime();
    $r->output->printLines((new PromptyTable($r->settings, $r->terminal, $r->text, $r->style, $r->layout))->lines($rows, $headers));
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
    $r = self::runtime();
    $r->output->printLines((new PromptyBox($r->settings, $r->terminal, $r->text, $r->style, $r->layout))->lines($content, $title));
  }

  /**
   * Asks with a control that is not a step of a flow.
   *
   * @param class-string<\AlexSkrypnyk\Prompty\PromptyControl<T>> $control
   *   The class of the control.
   * @param array<string, mixed> $arguments
   *   The arguments of the widget, keyed by name.
   *
   * @return T|null
   *   The answer, or NULL when the control is cancelled.
   *
   * @template T of string|int|bool|list<string>
   *
   * @prompty-module input
   */
  protected static function ask(string $control, #[\SensitiveParameter] array $arguments): string|int|bool|array|null {
    $r = self::runtime();

    return (new $control($r, new PromptyStepContext($r->text), ...$arguments))->ask();
  }

}
