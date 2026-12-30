<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Writes rendered lines to the output target, and counts the rows they take.
 *
 * @prompty-internal
 */
class PromptyOutput {

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Fixes the width of each frame.
   */
  protected PromptyTerminal $terminal;

  /**
   * Measures the printed lines.
   */
  protected PromptyText $text;

  /**
   * Holds the seams that capture output, or NULL when nothing can.
   */
  protected ?PromptySeams $seams = NULL;

  /**
   * Output targets pinned by drawTo(), innermost last.
   *
   * @var list<resource|\Closure|null>
   */
  protected array $pinned = [];

  /**
   * Terminal rows printed since resetRows() was called.
   */
  protected int $rows = 0;

  /**
   * Whether printLines() prints nothing.
   */
  protected bool $isMuted = FALSE;

  /**
   * Constructs an output.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param PromptyTerminal $terminal
   *   The terminal whose width the lines are drawn for.
   * @param PromptyText $text
   *   Measures the printed lines.
   */
  public function __construct(PromptySettings $settings, PromptyTerminal $terminal, PromptyText $text) {
    $this->settings = $settings;
    $this->terminal = $terminal;
    $this->text = $text;
  }

  /**
   * Sets the object whose seams can capture output.
   *
   * @param PromptySeams $seams
   *   The object.
   */
  public function captureWith(PromptySeams $seams): void {
    $this->seams = $seams;
  }

  /**
   * Writes a chunk of rendered output to its target.
   *
   * @param string $chunk
   *   The bytes to write, escape sequences included.
   */
  public function write(string $chunk): void {
    $target = $this->pinned === [] ? $this->settings->current()->output : $this->pinned[count($this->pinned) - 1];

    if ($this->seams instanceof PromptySeams) {
      $target = $this->seams->outputTarget($target);

      if ($this->seams->captureWrite($chunk, $target)) {
        return;
      }
    }

    if ($target instanceof \Closure) {
      $target($chunk);

      return;
    }

    if ($target !== NULL) {
      fwrite($target, $chunk);

      return;
    }

    echo $chunk;
  }

  /**
   * Prints an array of lines to the output target and returns the row count.
   *
   * @param array<int, string> $lines
   *   Lines to print.
   *
   * @return int
   *   The number of terminal rows the lines occupy, or 0 while muted. A line
   *   wider than the terminal occupies 1 row per terminal width.
   */
  public function printLines(array $lines): int {
    if ($this->isMuted) {
      return 0;
    }

    $this->write(implode(PHP_EOL, $lines) . PHP_EOL);

    $columns = $this->terminal->columns();
    $rows = 0;

    foreach ($lines as $line) {
      $rows += max(1, (int) ceil($this->text->displayWidth($line) / $columns));
    }

    $this->terminal->releaseColumns();
    $this->countRows($rows);

    return $rows;
  }

  /**
   * Clears previously printed rows and redraws with new content.
   *
   * @param int $prev_line_count
   *   The number of terminal rows previously printed to clear.
   * @param array<int, string> $lines
   *   Lines to redraw.
   *
   * @return int
   *   The number of terminal rows printed.
   */
  public function redraw(int $prev_line_count, array $lines): int {
    $this->clearRows($prev_line_count);

    return $this->printLines($lines);
  }

  /**
   * Erases previously printed rows and leaves the cursor where they began.
   *
   * @param int $rows
   *   The number of terminal rows to erase.
   */
  public function clearRows(int $rows): void {
    if ($rows <= 0) {
      return;
    }

    $this->write("\033[{$rows}A\r\033[J");
    $this->countRows(-$rows);
  }

  /**
   * Runs a draw against an output target, leaving the configuration alone.
   *
   * @param resource|\Closure|null $target
   *   The output target to draw on (NULL = echo).
   * @param \Closure $draw
   *   Draws the output.
   *
   * @prompty-module tasks
   */
  public function drawTo($target, \Closure $draw): void {
    $this->pinned[] = $target;

    try {
      $draw();
    }
    finally {
      array_pop($this->pinned);
    }
  }

  /**
   * Sets whether printed lines are dropped.
   *
   * Rows are still erased, and the cursor is still shown and hidden.
   *
   * @param bool $is_muted
   *   TRUE to drop them.
   *
   * @prompty-module flow
   */
  public function mute(bool $is_muted): void {
    $this->isMuted = $is_muted;
  }

  /**
   * Returns the terminal rows printed since resetRows() was called.
   *
   * @return int
   *   The rows on screen. Captured output is not counted.
   */
  public function rows(): int {
    return $this->rows;
  }

  /**
   * Starts counting the printed rows from 0.
   */
  public function resetRows(): void {
    $this->rows = 0;
  }

  /**
   * Adds to the printed rows, unless the output was captured.
   *
   * @param int $rows
   *   The rows printed, or the rows erased as a negative number.
   */
  protected function countRows(int $rows): void {
    if (!$this->seams?->isCapturedByStream()) {
      $this->rows += $rows;
    }
  }

}
