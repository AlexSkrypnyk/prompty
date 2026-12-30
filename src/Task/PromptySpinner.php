<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Redraws the spinner of a task from a child process while the action runs.
 *
 * @prompty-internal
 * @prompty-module tasks
 */
class PromptySpinner {

  /**
   * Microseconds between the frames.
   */
  protected const int INTERVAL = 80000;

  /**
   * The process IDs of the running children.
   *
   * @var array<int, int>
   */
  protected array $children = [];

  /**
   * Starts a child process that redraws the spinner frames.
   *
   * @param resource|\Closure|null $output
   *   The output target the first frame is drawn on (NULL = echo).
   * @param \Closure $frame
   *   Receives the frame index and returns the rows of that frame.
   * @param int $rows
   *   The number of terminal rows each frame occupies.
   *
   * @return int|null
   *   The child's process ID, or NULL when the spinner cannot animate.
   */
  public function animate($output, \Closure $frame, int $rows): ?int {
    // A buffered echo reaches the terminal after the child's frames, and a
    // callable target cannot be written from another process.
    if (!function_exists('pcntl_fork') || !function_exists('posix_kill') || $output instanceof \Closure || ($output === NULL && ob_get_level() > 0)) {
      return NULL;
    }

    // @codeCoverageIgnoreStart
    $parent = getmypid();
    $pid = pcntl_fork();

    if ($pid !== 0) {
      return $pid > 0 ? $this->children[$pid] = $pid : NULL;
    }

    $target = $output ?? STDOUT;
    $index = 0;

    // The loop ends once the parent exits without stopping the child, such as
    // on a signal. The parent is checked after the wait, so no frame is drawn
    // once it has exited.
    for (usleep(static::INTERVAL); posix_getppid() === $parent; usleep(static::INTERVAL)) {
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
  public function stopAnimation(?int $pid): void {
    if ($pid === NULL) {
      return;
    }

    // @codeCoverageIgnoreStart
    // The child inherits any SIGTERM handler the script installed, which
    // could keep it running.
    posix_kill($pid, SIGKILL);
    pcntl_waitpid($pid, $status);
    unset($this->children[$pid]);
    // @codeCoverageIgnoreEnd
  }

  /**
   * Stops every spinner that runs.
   */
  public function stopAnimations(): void {
    array_map($this->stopAnimation(...), $this->children);
  }

}
