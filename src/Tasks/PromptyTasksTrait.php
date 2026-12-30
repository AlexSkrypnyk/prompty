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
   * Output drawn while the stream's buffer handler runs, or NULL outside it.
   */
  protected ?string $streamBuffer = NULL;

  /**
   * {@inheritdoc}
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
    $is_standalone = !$p->terminal->isActive();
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
        'message' => $message !== '' ? $message : $p->style->label($has_succeeded ? 'done' : 'failed'),
        // No later sibling runs after an exception, so their conditions are
        // not evaluated.
        'open' => $throwable instanceof \Throwable ? $open : $p->settleOpen($has_succeeded, $open),
      ];
    };

    $output = $p->settings->current()->output;

    if ($is_live && $is_standalone) {
      $p->terminal->hideCursor();
    }

    // A flow holds the terminal in raw mode, where Ctrl+C is a key rather than
    // SIGINT. Outside raw mode, Ctrl+C stops the action and its child processes
    // read a normal terminal.
    $is_suspended = $p->terminal->suspend();

    try {
      return $stream ? $p->runStreamed($label, $action, $outcome, $depth, $open, $is_live) : $p->runSpinner($label, $action, $outcome, $depth, $open, $is_live);
    }
    finally {
      if ($is_suspended) {
        $p->terminal->resume();
      }

      if ($is_live && $is_standalone) {
        $p->output->drawTo($output, $p->terminal->showCursor(...));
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
    $config = $this->settings->current();

    if (!$config->isInteractive || !$config->useAnsi) {
      return FALSE;
    }

    if ($this->isTerminal !== NULL) {
      return $this->isTerminal;
    }

    if ($config->output instanceof \Closure) {
      return FALSE;
    }

    return stream_isatty($config->output ?? STDOUT);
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
      throw new \UnexpectedValueException($this->text->printable(sprintf('The %s callable for task "%s" returned %s. It must return the text to draw.', $parameter, $label, get_debug_type($resolved))), 0, $value instanceof \Throwable ? $value : NULL);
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
    $output = $this->settings->current()->output;
    $frames = preg_split('//u', $this->style->symbol('spinner'), -1, PREG_SPLIT_NO_EMPTY) ?: [$this->style->symbol('spinner')];
    $frame = fn(int $index): array => $this->runtime->layout->markedLabel($label, $this->style->color($frames[$index % count($frames)], 'cyan'), $depth, $open);

    // Without redraw, the label is printed after the action, so it shows the
    // final symbol. An enclosing stream shows each line as it arrives, so the
    // label is printed first there.
    $is_label_held = !$is_live && !$this->isCapturedByStream();
    $rows = match (TRUE) {
      $is_live => $this->output->printLines($frame(0)),
      $is_label_held => 0,
      default => $this->output->printLines($this->runtime->layout->label($label, 'active', 'cyan', $depth, $open)),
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
        $this->output->drawTo($output, fn() => $this->output->clearRows($rows));
      }

      throw $throwable;
    }

    $this->stopAnimation($spinner);

    $result = $this->renderTaskResult($resolved['ok'], $resolved['hint'], $resolved['details'], $resolved['message'], '', $depth, $resolved['open']);
    $label_rows = $is_live || $is_label_held ? $this->renderTaskLabel($label, $resolved['ok'], $depth, $resolved['open']) : [];
    $drawn = [...$label_rows, ...$result];
    // The action can configure another target, so the one it started on is
    // pinned.
    $this->output->drawTo($output, fn(): int => $is_live ? $this->output->redraw($rows, $drawn) : $this->output->printLines($drawn));

    if ($thrown instanceof \Throwable) {
      $this->runtime->throwDrawn($thrown);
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
    $output = $this->settings->current()->output;
    // Printed before the stream starts, so an enclosing stream captures it.
    $rows = $this->output->printLines($this->runtime->layout->label($label, 'active', 'cyan', $depth, $open));
    $index = count($this->streams);

    $draw = $is_live ? function () use ($index, $label, $depth, $open, &$rows): void {
      $rows = $this->output->redraw($rows, array_merge($this->runtime->layout->label($label, 'active', 'cyan', $depth, $open), $this->renderTaskWindow($this->streams[$index], $depth, $open)));
    } : function (string $line) use ($depth, $open): void {
      $this->output->printLines($this->renderTaskLine($line, $depth, $open));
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
        $failed = array_merge($this->runtime->layout->label($label, 'active', 'red', $depth, $open), $this->renderTaskLines($lines, $depth, $open));
        $this->output->drawTo($output, fn(): int => $this->output->redraw($rows, $failed));
      }

      throw $throwable;
    }

    $has_succeeded = $resolved['ok'];
    $settled = $resolved['open'];
    $gap = $lines !== [] ? [$this->runtime->layout->blank($depth, $settled)] : [];
    $count = count($lines);

    // A collapsed window draws the count of the lines it hid.
    $note = $is_live && $has_succeeded && $count > 0 ? sprintf(' (%d %s)', $count, $this->style->label($count === 1 ? 'line' : 'lines')) : '';
    $result = $this->renderTaskResult($has_succeeded, $resolved['hint'], $resolved['details'], $resolved['message'], $note, $depth, $settled);

    if ($is_live) {
      // A failure keeps every line, since the cause is among them.
      $body = $has_succeeded ? $result : array_merge($this->renderTaskLines($lines, $depth, $settled), $gap, $result);
      $drawn = array_merge($this->renderTaskLabel($label, $has_succeeded, $depth, $settled), $body);
      $this->output->drawTo($output, fn(): int => $this->output->redraw($rows, $drawn));
    }
    else {
      $this->output->drawTo($output, fn(): int => $this->output->printLines(array_merge($gap, $result)));
    }

    if ($thrown instanceof \Throwable) {
      $this->runtime->throwDrawn($thrown);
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
    $output = $this->settings->current()->output;

    // A buffered echo reaches the terminal after the child's frames, and a
    // callable target cannot be written from another process.
    if (!function_exists('pcntl_fork') || !function_exists('posix_kill') || $output instanceof \Closure || ($output === NULL && ob_get_level() > 0)) {
      return NULL;
    }

    // @codeCoverageIgnoreStart
    $parent = getmypid();
    $pid = pcntl_fork();

    if ($pid !== 0) {
      return $pid > 0 ? $pid : NULL;
    }

    $target = $output ?? STDOUT;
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
   * Returns where output is drawn now.
   *
   * While a streamed task runs, the target is the one the outermost stream
   * started on, since every stream draws into it.
   *
   * @param resource|\Closure|null $target
   *   The target pinned or configured (NULL = echo).
   *
   * @return resource|\Closure|null
   *   The output target (NULL = echo).
   */
  #[\Override]
  public function outputTarget($target) {
    return $this->streams !== [] ? $this->streams[0]['output'] : $target;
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
  #[\Override]
  public function captureWrite(string $chunk, $target): bool {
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
  #[\Override]
  public function isCapturedByStream(): bool {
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
    return $has_succeeded ? $this->runtime->layout->label($label, 'completed', 'cyan', $depth, $open) : $this->runtime->layout->label($label, 'active', 'red', $depth, $open);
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
    $gutter = $this->runtime->layout->gutter($depth, $open);
    $lines = [];

    if ($hint !== '') {
      foreach (explode("\n", $hint) as $text_line) {
        $lines = array_merge($lines, $this->text->wrapIndented($gutter, $this->style->styled($text_line, 'dim'), $gutter));
      }
    }

    foreach ($details as $detail) {
      $lines = array_merge($lines, $this->renderTaskLine($detail, $depth, $open));
    }

    $marker = $this->style->symbol($has_succeeded ? 'success' : 'error') . ' ';
    $result = $this->style->color($marker . $this->text->printable($message), $has_succeeded ? 'green' : 'red') . ($note !== '' ? $this->style->color($note, 'dim') : '');
    $lines = array_merge($lines, $this->text->wrap($gutter, $result, $gutter . $this->text->pad($marker)));
    $lines[] = $this->runtime->layout->blank($depth, $open);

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
    $indent = $this->settings->current()->spacing['indent'];
    $body = $this->runtime->layout->gutter($depth, $open);
    $rows = $hidden > 0 ? [$body . $this->style->color($this->style->symbol('scroll_up') . ' ' . $hidden . ' ' . $this->style->label('more'), 'dim')] : [];

    $ellipsis = $this->style->mark('ellipsis', 'dim');

    foreach (array_slice($lines, $hidden) as $line) {
      $rows[] = $this->text->fitRow($body . $indent, $this->style->styled($line, 'dim'), $ellipsis);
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
    $indent = $this->settings->current()->spacing['indent'];
    $gutter = $this->runtime->layout->gutter($depth, $open) . $indent;

    return $this->text->wrapIndented($gutter, $this->style->styled($line, 'dim'), $gutter);
  }

}
