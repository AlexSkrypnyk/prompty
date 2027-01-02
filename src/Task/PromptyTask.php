<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Runs 1 action, and draws a spinner or its output while it runs.
 *
 * @phpstan-type PromptyTaskOutcome array{ok: bool, hint: string, details: list<string>, message: string}
 *
 * @prompty-internal
 * @prompty-module tasks
 */
class PromptyTask {

  /**
   * Lines of output a live streaming task keeps on screen.
   */
  protected const int STREAM_WINDOW = 5;

  /**
   * The most bytes of an output line to wrap at once.
   */
  protected const int LINE_BYTES = 16384;

  /**
   * What the library shares.
   */
  protected PromptyRuntime $runtime;

  /**
   * The flow step the task runs in.
   */
  protected PromptyStepContext $context;

  /**
   * What the tasks of the runtime share.
   */
  protected PromptyRunningTasks $tasks;

  /**
   * The task label as the caller gave it.
   */
  protected string $label;

  /**
   * The label to draw, numbered and printable.
   */
  protected string $drawnLabel;

  /**
   * The work to run.
   */
  protected \Closure $action;

  /**
   * The hint, or a closure that returns it.
   */
  protected string|\Closure $hint;

  /**
   * The result line on success, or a closure that returns it.
   */
  protected string|\Closure $success;

  /**
   * The result line on failure, or a closure that returns it.
   */
  protected string|\Closure $failure;

  /**
   * Whether to draw what the action writes instead of a spinner.
   */
  protected bool $isStreamed;

  /**
   * Constructs a task.
   *
   * Prompty::task() documents the arguments after the first 2.
   *
   * @param PromptyRuntime $runtime
   *   What the library shares.
   * @param PromptyStepContext $context
   *   The flow step the task runs in, or a neutral context outside a flow.
   * @param string $label
   *   The task label.
   * @param callable $action
   *   The work to run.
   * @param string|callable $hint
   *   The hint, or a callable that receives the action's return value.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the action's
   *   return value.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the action's
   *   return value or the exception it threw.
   * @param bool $stream
   *   Whether to draw what the action writes instead of a spinner.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
    bool $stream = FALSE,
  ) {
    $this->runtime = $runtime;
    $this->context = $context;
    $this->tasks = PromptyRunningTasks::of($runtime);
    $this->label = $label;
    $this->drawnLabel = $context->label($label);
    $this->action = $action(...);
    // A string is text, even when it names a function.
    $this->hint = is_string($hint) ? $hint : $hint(...);
    $this->success = is_string($success) ? $success : $success(...);
    $this->failure = is_string($failure) ? $failure : $failure(...);
    $this->isStreamed = $stream;
  }

  /**
   * Runs the action and draws how it went.
   *
   * @return mixed
   *   The action's return value.
   */
  public function run(): mixed {
    $terminal = $this->runtime->terminal;
    $output = $this->runtime->settings->current()->output;
    // A task inside a streamed task's action prints its lines into that
    // stream, which cannot hold cursor movement.
    $is_live = $this->tasks->isLive() && !$this->tasks->streams->isCapturing();
    // A session around the task hides the cursor itself.
    $is_cursor_owner = $is_live && !$terminal->isActive();

    if ($is_cursor_owner) {
      $terminal->hideCursor();
    }

    // A flow holds the terminal in raw mode, where Ctrl+C is a key rather than
    // SIGINT. Outside raw mode, Ctrl+C stops the action and its child processes
    // read a normal terminal.
    $is_suspended = $terminal->suspend();
    $is_cursor_hidden = $is_suspended || $is_cursor_owner;
    $this->tasks->endOnExit();

    if ($is_cursor_hidden) {
      $this->tasks->pushCursor($output);
    }

    try {
      return $this->isStreamed ? $this->runStreamed($is_live) : $this->runDrawn($is_live);
    }
    finally {
      if ($is_cursor_hidden) {
        $this->tasks->popCursor();
      }

      if ($is_suspended) {
        $terminal->resume();
      }

      if ($is_cursor_owner) {
        $this->runtime->output->drawTo($output, $terminal->showCursor(...));
      }
    }
  }

  /**
   * Resolves what is drawn for the action, and settles the step.
   *
   * @param mixed $value
   *   The action's return value, or NULL when it threw.
   * @param \Throwable|null $thrown
   *   The exception the action threw, or NULL.
   *
   * @return PromptyTaskOutcome
   *   Whether the action succeeded, and the texts to draw.
   */
  protected function outcome(mixed $value, ?\Throwable $thrown): array {
    $has_succeeded = !$thrown instanceof \Throwable && $value !== FALSE;
    $message = $has_succeeded ? $this->text('success', $this->success, $value) : $this->text('failure', $this->failure, $thrown ?? $value);

    if ($message === '' && $thrown instanceof \Throwable) {
      $message = $thrown->getMessage();
    }

    $outcome = [
      'ok' => $has_succeeded,
      'hint' => !$thrown instanceof \Throwable || is_string($this->hint) ? $this->text('hint', $this->hint, $value) : '',
      'details' => $this->details($value),
      'message' => $message !== '' ? $message : $this->runtime->style->label($has_succeeded ? 'done' : 'failed'),
    ];

    // No later sibling runs after an exception, so their conditions are not
    // evaluated.
    if (!$thrown instanceof \Throwable) {
      $this->context->settle($has_succeeded);
    }

    return $outcome;
  }

  /**
   * Returns the detail lines to draw for what the action returned.
   *
   * @param mixed $value
   *   The action's return value, or NULL when it threw.
   *
   * @return list<string>
   *   The value when it is a list of strings, or no lines.
   */
  protected function details(mixed $value): array {
    return is_array($value) && array_is_list($value) && count(array_filter($value, is_string(...))) === count($value) ? $value : [];
  }

  /**
   * Resolves the hint or a result text.
   *
   * @param string $parameter
   *   The task() parameter the text came from.
   * @param string|\Closure $text
   *   The text, or a closure that receives $value.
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
  protected function text(string $parameter, string|\Closure $text, mixed $value): string {
    if (is_string($text)) {
      return $text;
    }

    $resolved = $text($value);

    if (!is_string($resolved)) {
      throw new \UnexpectedValueException($this->runtime->text->printable(sprintf('The %s callable for task "%s" returned %s. It must return the text to draw.', $parameter, $this->label, get_debug_type($resolved))), 0, $value instanceof \Throwable ? $value : NULL);
    }

    return $resolved;
  }

  /**
   * Renders the rows drawn while the action runs.
   *
   * @param int $index
   *   The number of frames drawn before this one.
   *
   * @return list<string>
   *   The label rows, with a frame of the spinner as the symbol.
   */
  protected function frame(int $index): array {
    $spinner = $this->runtime->style->symbol('spinner');
    $frames = preg_split('//u', $spinner, -1, PREG_SPLIT_NO_EMPTY) ?: [$spinner];

    return $this->runtime->layout->markedLabel($this->drawnLabel, $this->runtime->style->color($frames[$index % count($frames)], 'cyan'), $this->context->depth(), $this->context->open());
  }

  /**
   * Starts to redraw the frames from a child process.
   *
   * @param resource|\Closure|null $output
   *   The output target the first frame is drawn on (NULL = echo).
   * @param int $rows
   *   The number of terminal rows each frame occupies.
   *
   * @return int|null
   *   The child's process ID, or NULL when no child draws.
   */
  protected function animate($output, int $rows): ?int {
    return $this->tasks->spinner->animate($output, $this->frame(...), $rows);
  }

  /**
   * Does the work.
   *
   * @param \Closure $redraw
   *   Draws frame(0) again in place, or does nothing without a live terminal.
   *
   * @return mixed
   *   The action's return value.
   */
  protected function perform(\Closure $redraw): mixed {
    return ($this->action)();
  }

  /**
   * Runs the action under the drawn frames and draws the outcome.
   *
   * @param bool $is_live
   *   Whether the output can be redrawn in place.
   *
   * @return mixed
   *   The action's return value.
   */
  protected function runDrawn(bool $is_live): mixed {
    $output = $this->runtime->settings->current()->output;

    // Without redraw, the label is printed after the action, so it shows the
    // final symbol. An enclosing stream shows each line as it arrives and plain
    // mode has no symbols, so both print the label first.
    $is_label_held = !$is_live && !$this->tasks->streams->isCapturing() && !$this->runtime->settings->current()->isPlain;
    $rows = match (TRUE) {
      $is_live => $this->runtime->output->printLines($this->frame(0)),
      $is_label_held => 0,
      default => $this->runtime->output->printLines($this->renderLabel('active', 'cyan')),
    };
    $spinner = $is_live ? $this->animate($output, $rows) : NULL;
    $redraw = function () use ($is_live, $output, &$rows): void {
      if ($is_live) {
        $this->runtime->output->drawTo($output, function () use (&$rows): void {
          $rows = $this->runtime->output->redraw($rows, $this->frame(0));
        });
      }
    };
    $value = NULL;
    $thrown = NULL;

    try {
      try {
        $value = $this->perform($redraw);
      }
      catch (\Throwable $thrown) {
        // Drawn as the failure, then rethrown.
      }

      $resolved = $this->outcome($value, $thrown);
    }
    catch (\Throwable $throwable) {
      $this->tasks->spinner->stopAnimation($spinner);

      if ($is_live) {
        $this->runtime->output->drawTo($output, fn() => $this->runtime->output->clearRows($rows));
      }

      throw $throwable;
    }

    $this->tasks->spinner->stopAnimation($spinner);

    $result = $this->renderResult($resolved['ok'], $resolved['hint'], $resolved['details'], $resolved['message']);
    $label_rows = $is_live || $is_label_held ? $this->renderSettledLabel($resolved['ok']) : [];
    $drawn = [...$label_rows, ...$result];
    // The action can configure another target, so the one it started on is
    // pinned.
    $this->runtime->output->drawTo($output, fn(): int => $is_live ? $this->runtime->output->redraw($rows, $drawn) : $this->runtime->output->printLines($drawn));

    if ($thrown instanceof \Throwable) {
      $this->runtime->throwDrawn($thrown);
    }

    return $value;
  }

  /**
   * Runs a task's action and draws every line it writes under the label.
   *
   * @param bool $is_live
   *   Whether the output can be redrawn in place. A live task shows the last
   *   lines in a window; otherwise every line is printed as it arrives.
   *
   * @return mixed
   *   The action's return value.
   */
  protected function runStreamed(bool $is_live): mixed {
    $output = $this->runtime->settings->current()->output;
    // Printed before the stream starts, so an enclosing stream captures it.
    $rows = $this->runtime->output->printLines($this->renderLabel('active', 'cyan'));

    $draw = $is_live ? function (int $index) use (&$rows): void {
      $rows = $this->runtime->output->redraw($rows, array_merge($this->renderLabel('active', 'cyan'), $this->renderWindow($this->tasks->streams->stream($index))));
    } : function (string $line): void {
      $this->runtime->output->printLines($this->renderLine($line));
    };

    $index = $this->tasks->streams->startStream($output, $is_live, $draw);
    $lines = [];
    $value = NULL;
    $thrown = NULL;

    try {
      try {
        $value = ($this->action)();
      }
      catch (\Throwable $thrown) {
        // Drawn as the failure, then rethrown.
      }
      finally {
        $lines = $this->tasks->streams->endStream($index);
      }

      $resolved = $this->outcome($value, $thrown);
    }
    catch (\Throwable $throwable) {
      if ($is_live) {
        $failed = array_merge($this->renderLabel('active', 'red'), $this->renderLines($lines));
        $this->runtime->output->drawTo($output, fn(): int => $this->runtime->output->redraw($rows, $failed));
      }

      throw $throwable;
    }

    $has_succeeded = $resolved['ok'];
    $gap = $lines !== [] ? [$this->blank()] : [];
    $count = count($lines);

    // A collapsed window draws the count of the lines it hid.
    $note = $is_live && $has_succeeded && $count > 0 ? sprintf(' (%d %s)', $count, $this->runtime->style->label($count === 1 ? 'line' : 'lines')) : '';
    $result = $this->renderResult($has_succeeded, $resolved['hint'], $resolved['details'], $resolved['message'], $note);

    if ($is_live) {
      // A failure keeps every line, since the cause is among them.
      $body = $has_succeeded ? $result : array_merge($this->renderLines($lines), $gap, $result);
      $drawn = array_merge($this->renderSettledLabel($has_succeeded), $body);
      $this->runtime->output->drawTo($output, fn(): int => $this->runtime->output->redraw($rows, $drawn));
    }
    else {
      $this->runtime->output->drawTo($output, fn(): int => $this->runtime->output->printLines(array_merge($gap, $result)));
    }

    if ($thrown instanceof \Throwable) {
      $this->runtime->throwDrawn($thrown);
    }

    return $value;
  }

  /**
   * Renders the label at the depth of the task.
   *
   * @param string $symbol
   *   The symbol name.
   * @param string $color
   *   The color name of the symbol.
   *
   * @return list<string>
   *   The label rows.
   */
  protected function renderLabel(string $symbol, string $color): array {
    return $this->runtime->layout->label($this->drawnLabel, $symbol, $color, $this->context->depth(), $this->context->open());
  }

  /**
   * Renders what precedes each row under the label.
   */
  protected function gutter(): string {
    return $this->runtime->layout->gutter($this->context->depth(), $this->context->open());
  }

  /**
   * Renders an empty row under the label.
   */
  protected function blank(): string {
    return $this->runtime->layout->blank($this->context->depth(), $this->context->open());
  }

  /**
   * Renders a task's label once its action has returned.
   *
   * @param bool $has_succeeded
   *   Whether the action succeeded.
   *
   * @return list<string>
   *   The label rows.
   */
  protected function renderSettledLabel(bool $has_succeeded): array {
    return $has_succeeded ? $this->renderLabel('completed', 'cyan') : $this->renderLabel('active', 'red');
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
   *
   * @return array<int, string>
   *   The rendered lines, closed with a bar line.
   */
  protected function renderResult(bool $has_succeeded, string $hint, array $details, string $message, string $note = ''): array {
    $gutter = $this->gutter();
    $lines = $hint === '' ? [] : $this->runtime->layout->body($hint, 'dim', $this->context->depth(), $this->context->open());
    $lines = array_merge($lines, $this->renderLines($details));

    $marker = ltrim($this->runtime->style->symbol($has_succeeded ? 'success' : 'error') . ' ');
    $result = $this->runtime->style->color($marker . $this->runtime->text->printable($message), $has_succeeded ? 'green' : 'red') . ($note !== '' ? $this->runtime->style->color($note, 'dim') : '');
    $lines = array_merge($lines, $this->runtime->text->wrap($gutter, $result, $gutter . $this->runtime->text->pad($marker)));
    $lines[] = $this->blank();

    return $lines;
  }

  /**
   * Renders lines of task output.
   *
   * @param list<string> $lines
   *   The lines.
   *
   * @return array<int, string>
   *   The rendered rows.
   */
  protected function renderLines(array $lines): array {
    $rows = [];

    foreach ($lines as $line) {
      $rows = array_merge($rows, $this->renderLine($line));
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
   *
   * @return array<int, string>
   *   The rendered rows: the count while lines are hidden, then the window.
   */
  protected function renderWindow(array $stream): array {
    $lines = $stream['lines'];

    if ($stream['partial'] !== '') {
      $lines[] = $this->tasks->streams->lastFrame($stream['partial']);
    }

    $hidden = max(0, count($lines) - static::STREAM_WINDOW);
    $indent = $this->runtime->settings->current()->spacing['indent'];
    $body = $this->gutter();
    $rows = $hidden > 0 ? [$body . $this->runtime->style->more('scroll_up', $hidden)] : [];

    $ellipsis = $this->runtime->style->mark('ellipsis', 'dim');
    $limit = max(128, $this->runtime->terminal->columns() * 64);

    foreach (array_slice($lines, $hidden) as $line) {
      // Only 1 row is drawn, and wrapping the rest of a long line for every
      // write takes time in proportion to its length.
      $line = $this->runtime->text->head($line, $limit);
      $rows[] = $this->runtime->text->fitRow($body . $indent, $this->runtime->style->styled($line, 'dim'), $ellipsis);
    }

    return $rows;
  }

  /**
   * Renders 1 line of task output, dim and indented below the task's body.
   *
   * A line longer than LINE_BYTES is rendered in parts, because wrapping takes
   * many times the memory of its text. Each part starts a row and a style.
   *
   * @param string $line
   *   The line. SGR sequences in it are kept.
   *
   * @return array<int, string>
   *   The rendered rows. A wrapped row keeps the indent.
   */
  protected function renderLine(string $line): array {
    $indent = $this->runtime->settings->current()->spacing['indent'];
    $gutter = $this->gutter() . $indent;

    $rows = [];

    do {
      $part = $this->runtime->text->head($line, static::LINE_BYTES);
      $line = substr($line, strlen($part));
      array_push($rows, ...$this->runtime->text->wrapIndented($gutter, $this->runtime->style->styled($part, 'dim'), $gutter));
    } while ($line !== '');

    return $rows;
  }

}
