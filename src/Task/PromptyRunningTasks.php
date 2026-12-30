<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds what the tasks of 1 runtime share while they run.
 *
 * The action of a task can run another task, which draws into the stream of
 * the first one. Both end together when the process exits.
 *
 * @prompty-internal
 * @prompty-module tasks
 */
class PromptyRunningTasks {

  /**
   * The object of each runtime.
   *
   * @var \WeakMap<PromptyRuntime, self>|null
   */
  protected static ?\WeakMap $instances = NULL;

  /**
   * Captures the output of streamed tasks.
   */
  public readonly PromptyTaskStreams $streams;

  /**
   * Animates the label of the tasks without a stream.
   */
  public readonly PromptySpinner $spinner;

  /**
   * What the library shares.
   */
  protected PromptyRuntime $runtime;

  /**
   * Whether the output target is a terminal (NULL = detect).
   */
  protected ?bool $isTerminal = NULL;

  /**
   * The output targets of the running tasks that have the cursor hidden.
   *
   * @var list<resource|\Closure|null>
   */
  protected array $hiddenCursors = [];

  /**
   * The process that ends the tasks when it exits, or NULL before the first.
   */
  protected ?int $process = NULL;

  /**
   * Constructs the object of a runtime.
   *
   * @param PromptyRuntime $runtime
   *   What the library shares.
   */
  protected function __construct(PromptyRuntime $runtime) {
    $this->runtime = $runtime;
    $this->streams = new PromptyTaskStreams($runtime->output);
    $this->spinner = new PromptySpinner();
  }

  /**
   * Returns the object that the tasks of a runtime share.
   *
   * @param PromptyRuntime $runtime
   *   The runtime.
   */
  public static function of(PromptyRuntime $runtime): self {
    self::$instances ??= new \WeakMap();

    return self::$instances[$runtime] ??= new self($runtime);
  }

  /**
   * Checks whether output can be redrawn in place while work runs.
   *
   * @return bool
   *   TRUE when the task is interactive, ANSI is on and the output target is
   *   a terminal. A set $isTerminal decides the last condition; otherwise a
   *   callable target is never a terminal.
   */
  public function isLive(): bool {
    $config = $this->runtime->settings->current();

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
   * Notes that a task runs with the cursor hidden.
   *
   * @param resource|\Closure|null $output
   *   The output target the task started on (NULL = echo).
   */
  public function pushCursor($output): void {
    $this->hiddenCursors[] = $output;
  }

  /**
   * Forgets the last target given to pushCursor().
   */
  public function popCursor(): void {
    array_pop($this->hiddenCursors);
  }

  /**
   * Ends the running tasks when the process exits.
   */
  public function endOnExit(): void {
    if ($this->process === NULL) {
      $this->process = (int) getmypid();
      register_shutdown_function($this->end(...));
    }
  }

  /**
   * Stops the spinners, ends the streams and shows the cursor.
   *
   * An action that calls exit(), or fails with a fatal error, skips the
   * finally blocks that do it otherwise. An exception from the output target
   * is dropped, because it would replace the exit status of the process and
   * skip the shutdown functions registered later.
   */
  protected function end(): void {
    // A process forked by an action inherits the shutdown function, and the
    // tasks of its parent still run.
    if (getmypid() !== $this->process) {
      return;
    }

    $this->spinner->stopAnimations();
    $this->streams->endStreams();

    if ($this->hiddenCursors === []) {
      return;
    }

    $output = $this->hiddenCursors[0];
    $this->hiddenCursors = [];

    try {
      // Last, because an open stream captures the sequence.
      $this->runtime->output->drawTo($output, $this->runtime->terminal->showCursor(...));
    }
    catch (\Throwable) {
      // The process is already exiting.
    }
  }

}
