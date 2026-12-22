<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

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
