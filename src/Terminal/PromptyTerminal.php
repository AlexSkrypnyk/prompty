<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Switches the terminal to raw mode and back, and measures its width.
 *
 * A session is the time in which keys are read. The caller that begins one
 * finishes it, so a widget that runs inside a flow leaves the terminal as the
 * flow set it up. While a session is suspended, another one can begin.
 *
 * @prompty-internal
 */
class PromptyTerminal {

  /**
   * Where shell commands send their errors.
   *
   * Windows' cmd.exe cannot open /dev/null, and a failed redirect skips the
   * command and prints an error instead.
   */
  protected const string NULL_DEVICE = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';

  /**
   * Columns assumed when the terminal width cannot be detected.
   */
  protected const int DEFAULT_COLUMNS = 80;

  /**
   * Seconds a detected terminal width is reused before it is measured again.
   */
  protected const int COLUMNS_REFRESH = 1;

  /**
   * Makes the terminal wrap pasted text in markers.
   */
  public const string PASTE_ON = "\033[?2004h";

  /**
   * Makes the terminal send pasted text as if it was typed.
   */
  public const string PASTE_OFF = "\033[?2004l";

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Receives the escape sequences that set the cursor and the paste mode.
   */
  protected \Closure $write;

  /**
   * The number of sessions running.
   *
   * Each one after the first began while the one before it was suspended.
   */
  protected int $sessions = 0;

  /**
   * Whether raw mode is left until resume() is called.
   */
  protected bool $isSuspended = FALSE;

  /**
   * The settings that raw mode replaced, or NULL outside raw mode.
   */
  protected ?string $saved = NULL;

  /**
   * Terminal columns fixed for the frame being rendered.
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
   * Constructs a terminal.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param \Closure $write
   *   Receives the bytes to write to the output target.
   */
  public function __construct(PromptySettings $settings, \Closure $write) {
    $this->settings = $settings;
    $this->write = $write;
  }

  /**
   * Begins a session, unless one is running and not suspended.
   *
   * @param bool $is_raw
   *   Whether to enter raw mode and hide the cursor. Nothing changes when
   *   stdin is not a terminal.
   *
   * @return bool
   *   TRUE when the caller owns the session and has to call finish(). FALSE
   *   when an outer caller owns it.
   */
  public function begin(bool $is_raw): bool {
    if ($this->isSuspended && $is_raw) {
      $this->resume();
      $this->sessions++;

      return TRUE;
    }

    if ($this->sessions > 0) {
      return FALSE;
    }

    $saved = $is_raw ? $this->stty('-g') : '';

    if ($saved !== '') {
      // Hidden first, because an output target can throw.
      $this->hideCursor();
      $this->enterRawMode();
      $this->saved = $saved;
      // A fatal error skips the caller's finally.
      register_shutdown_function($this->release(...));
    }

    $this->sessions++;

    return TRUE;
  }

  /**
   * Ends the session and leaves the terminal as it was before begin().
   *
   * @prompty-module input
   */
  public function finish(): void {
    // Counted before the terminal is touched, because an output target can
    // throw.
    if (--$this->sessions > 0) {
      $this->suspend();

      return;
    }

    $this->release();
  }

  /**
   * Checks whether a session is running.
   */
  public function isActive(): bool {
    return $this->sessions > 0;
  }

  /**
   * Leaves raw mode without ending the session.
   *
   * The outermost session also shows the cursor. A later one leaves the
   * terminal suspended for the session around it, and nothing changes while
   * the terminal is suspended already.
   *
   * @prompty-module input
   */
  public function restore(): void {
    if ($this->isSuspended || $this->sessions > 1) {
      $this->suspend();

      return;
    }

    $this->release();
  }

  /**
   * Leaves raw mode until resume() is called.
   *
   * @return bool
   *   TRUE when the caller has to call resume(). FALSE outside raw mode, or
   *   when an outer caller suspended it.
   */
  public function suspend(): bool {
    if ($this->saved === NULL || $this->isSuspended) {
      return FALSE;
    }

    // Written after the settings and the state change, because an output
    // target can throw.
    $this->stty($this->saved);
    $this->isSuspended = TRUE;
    ($this->write)(static::PASTE_OFF);

    return TRUE;
  }

  /**
   * Enters raw mode again after suspend().
   */
  public function resume(): void {
    if ($this->isSuspended) {
      $this->isSuspended = FALSE;
      $this->enterRawMode();
    }
  }

  /**
   * Drops what was typed or pasted before a question is asked.
   *
   * A terminal hands over only whole lines until canonical mode is off, so an
   * unfinished line is read there too.
   *
   * @prompty-module input
   */
  public function discardInput(): void {
    $saved = $this->stty('-g');

    if ($saved === '') {
      return;
    }

    $this->stty('-echo -isig -icanon min 1 time 0');
    $write = NULL;
    $except = NULL;

    do {
      $read = [STDIN];
      $has_input = stream_select($read, $write, $except, 0) > 0 && !in_array(fread(STDIN, 8192), ['', FALSE], TRUE);
    } while ($has_input);

    $this->stty($saved);
  }

  /**
   * Stops the terminal from showing what is typed on a line.
   *
   * Ctrl+C ends the line as a byte. As SIGINT it would end the process and
   * leave the terminal without echo.
   *
   * @return string
   *   The settings to hand to showInput(), or '' when nothing was changed.
   *
   * @prompty-module password
   */
  public function hideInput(): string {
    $saved = $this->stty('-g');

    if ($saved !== '') {
      $this->stty("-echo -isig eol '^C'");
    }

    return $saved;
  }

  /**
   * Restores the settings that hideInput() replaced.
   *
   * @param string $saved
   *   The value hideInput() returned.
   *
   * @prompty-module password
   */
  public function showInput(string $saved): void {
    if ($saved !== '') {
      $this->stty($saved);
    }
  }

  /**
   * Shows the terminal cursor.
   */
  public function showCursor(): void {
    ($this->write)("\033[?25h");
  }

  /**
   * Hides the terminal cursor.
   */
  public function hideCursor(): void {
    ($this->write)("\033[?25l");
  }

  /**
   * Returns the terminal columns that rendered lines wrap to.
   *
   * Takes the configured width, then a positive COLUMNS environment
   * variable, then the width 'stty size' reports, then DEFAULT_COLUMNS.
   * A detected width is kept until releaseColumns() is called.
   */
  public function columns(): int {
    $width = $this->settings->current()->width;

    if ($width > 0) {
      return $width;
    }

    return $this->columns ??= $this->detectedColumns();
  }

  /**
   * Ends the frame that columns() fixed the width for.
   */
  public function releaseColumns(): void {
    $this->columns = NULL;
  }

  /**
   * Returns the detected terminal width, measuring it again once it expires.
   *
   * @return int
   *   The width measureColumns() returned within the last COLUMNS_REFRESH
   *   seconds.
   */
  public function detectedColumns(): int {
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
    return preg_match('/^\d+ ([1-9]\d*)$/', $this->stty('size'), $matches) === 1 ? (int) $matches[1] : static::DEFAULT_COLUMNS;
    // @codeCoverageIgnoreEnd
  }

  /**
   * Restores the settings that raw mode replaced and shows the cursor.
   */
  protected function release(): void {
    if ($this->saved === NULL) {
      return;
    }

    // Also while suspended, because the code that runs then can change the
    // settings.
    $this->stty($this->saved);
    $this->saved = NULL;
    $was_suspended = $this->isSuspended;
    $this->isSuspended = FALSE;

    if (!$was_suspended) {
      ($this->write)(static::PASTE_OFF);
    }

    $this->showCursor();
  }

  /**
   * Switches the terminal to unbuffered input without echo or signals.
   *
   * Pasted text arrives between markers, so it can be told from typed keys.
   */
  protected function enterRawMode(): void {
    // Written before the settings change, because an output target can throw.
    ($this->write)(static::PASTE_ON);
    // -isig delivers Ctrl+C to readKey() as a byte rather than as SIGINT,
    // which would end the process before the terminal is restored. -ixon and
    // -iexten deliver Ctrl+S, Ctrl+Q, Ctrl+V and Ctrl+O, which the terminal
    // driver otherwise consumes, so each can be the back key. -icrnl keeps a
    // pasted CR LF as sent, which otherwise arrives as 2 newlines.
    $this->stty('-echo -icanon -isig -icrnl -ixon -iexten min 1 time 0');
  }

  /**
   * Runs 'stty' and returns what it prints.
   *
   * @param string $arguments
   *   The arguments, which reach a shell: constants, or settings that
   *   'stty -g' printed.
   *
   * @return string
   *   The trimmed output, or '' when stdin is not a terminal.
   */
  protected function stty(string $arguments): string {
    return trim((string) shell_exec('stty ' . $arguments . ' 2>' . static::NULL_DEVICE));
  }

}
