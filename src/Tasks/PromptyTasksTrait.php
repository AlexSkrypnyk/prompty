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
   * Lines of output a live streaming task keeps on screen.
   */
  protected const int STREAM_WINDOW = 5;

  /**
   * Whether the output target is a terminal (NULL = detect).
   */
  protected ?bool $isTerminal = NULL;

  /**
   * Captures the output of streamed tasks, or NULL before the first task.
   */
  protected ?PromptyTaskStreams $taskStreams = NULL;

  /**
   * Animates the label of the tasks without a stream.
   */
  protected ?PromptySpinner $taskSpinner = NULL;

  /**
   * The output targets of the running tasks that have the cursor hidden.
   *
   * @var list<resource|\Closure|null>
   */
  protected array $hiddenCursors = [];

  /**
   * The process that ends the tasks when it exits, or NULL before the first.
   */
  protected ?int $taskProcess = NULL;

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
    $is_live = $p->isLive() && !$p->taskStreams()->isCapturing();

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
    $is_cursor_hidden = $is_suspended || ($is_live && $is_standalone);
    $p->endTasksOnExit();

    if ($is_cursor_hidden) {
      $p->hiddenCursors[] = $output;
    }

    try {
      return $stream ? $p->runStreamed($label, $action, $outcome, $depth, $open, $is_live) : $p->runSpinner($label, $action, $outcome, $depth, $open, $is_live);
    }
    finally {
      if ($is_cursor_hidden) {
        array_pop($p->hiddenCursors);
      }

      if ($is_suspended) {
        $p->terminal->resume();
      }

      if ($is_live && $is_standalone) {
        $p->output->drawTo($output, $p->terminal->showCursor(...));
      }
    }
  }

  /**
   * Returns the streams of the running tasks.
   */
  protected function taskStreams(): PromptyTaskStreams {
    return $this->taskStreams ??= new PromptyTaskStreams($this->output);
  }

  /**
   * Returns the spinner of the running tasks.
   */
  protected function taskSpinner(): PromptySpinner {
    return $this->taskSpinner ??= new PromptySpinner();
  }

  /**
   * Ends the running tasks when the process exits.
   */
  protected function endTasksOnExit(): void {
    if ($this->taskProcess === NULL) {
      $this->taskProcess = (int) getmypid();
      register_shutdown_function($this->endTasks(...));
    }
  }

  /**
   * Stops the spinners, ends the streams and shows the cursor.
   *
   * An action that calls exit(), or fails with a fatal error, skips the
   * finally blocks that do it otherwise.
   */
  protected function endTasks(): void {
    // A process forked by an action inherits the shutdown function, and the
    // tasks of its parent still run.
    if (getmypid() !== $this->taskProcess) {
      return;
    }

    $this->taskSpinner()->stopAnimations();

    try {
      $this->taskStreams()->endStreams();
    }
    finally {
      // Last, because an open stream captures the sequence.
      if ($this->hiddenCursors !== []) {
        $this->output->drawTo($this->hiddenCursors[0], $this->terminal->showCursor(...));
        $this->hiddenCursors = [];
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
    $is_label_held = !$is_live && !$this->taskStreams()->isCapturing();
    $rows = match (TRUE) {
      $is_live => $this->output->printLines($frame(0)),
      $is_label_held => 0,
      default => $this->output->printLines($this->runtime->layout->label($label, 'active', 'cyan', $depth, $open)),
    };
    $spinner = $is_live ? $this->taskSpinner()->animate($output, $frame, $rows) : NULL;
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
      $this->taskSpinner()->stopAnimation($spinner);

      if ($is_live) {
        $this->output->drawTo($output, fn() => $this->output->clearRows($rows));
      }

      throw $throwable;
    }

    $this->taskSpinner()->stopAnimation($spinner);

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

    $draw = $is_live ? function (int $index) use ($label, $depth, $open, &$rows): void {
      $rows = $this->output->redraw($rows, array_merge($this->runtime->layout->label($label, 'active', 'cyan', $depth, $open), $this->renderTaskWindow($this->taskStreams()->stream($index), $depth, $open)));
    } : function (string $line) use ($depth, $open): void {
      $this->output->printLines($this->renderTaskLine($line, $depth, $open));
    };

    $index = $this->taskStreams()->startStream($output, $is_live, $draw);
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
        $lines = $this->taskStreams()->endStream($index);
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
      $lines[] = $this->taskStreams()->lastFrame($stream['partial']);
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
