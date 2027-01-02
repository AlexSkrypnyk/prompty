<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Splits the output of the running streamed tasks into lines and draws them.
 *
 * Each stream has an output buffer for what its action echoes. Output written
 * to a stream or callable target arrives through capture() instead.
 *
 * @prompty-internal
 * @prompty-module tasks
 */
class PromptyTaskStreams extends PromptyCapture {

  /**
   * The output that is captured while a stream is open.
   */
  protected PromptyOutput $output;

  /**
   * The open streams, outermost first.
   *
   * 'partial' is the text after the last newline. 'output' is the target the
   * stream started on, and 'level' the output buffering level before its
   * buffer was started.
   *
   * 'draw' runs after new output. It receives the index of the stream for a
   * live window, and each complete line otherwise.
   *
   * @var list<array{lines: list<string>, partial: string, is_live: bool, draw: \Closure, output: resource|\Closure|null, level: int}>
   */
  protected array $streams = [];

  /**
   * The index of the stream drawing its output, or NULL when none draws.
   *
   * Output written while a stream draws is captured by the stream below it.
   */
  protected ?int $drawing = NULL;

  /**
   * Output drawn while a buffer handler runs, or NULL outside it.
   */
  protected ?string $buffer = NULL;

  /**
   * Constructs the streams.
   *
   * @param PromptyOutput $output
   *   The output to capture.
   */
  public function __construct(PromptyOutput $output) {
    $this->output = $output;
  }

  /**
   * Opens a stream inside the innermost open one.
   *
   * @param resource|\Closure|null $output
   *   The output target the task started on (NULL = echo).
   * @param bool $is_live
   *   Whether the stream draws a window that is redrawn in place.
   * @param \Closure $draw
   *   Draws the live stream whose index it receives, or prints the line it
   *   receives.
   *
   * @return int
   *   The index of the stream.
   */
  public function startStream($output, bool $is_live, \Closure $draw): int {
    $index = count($this->streams);
    $this->streams[] = [
      'lines' => [],
      'partial' => '',
      'is_live' => $is_live,
      'draw' => $draw,
      'output' => $output,
      'level' => ob_get_level(),
    ];
    $this->output->captureWith($this);

    // Chunk size 1 hands every write to the handler as it is made. The handler
    // is bound to its stream, because PHP passes an inner stream's drawn
    // output on to the handler of the stream below it.
    ob_start(fn(string $buffer): string => $this->captureStream($index, $buffer), 1);

    return $index;
  }

  /**
   * Returns what an open stream has received.
   *
   * @param int $index
   *   The index of the stream.
   *
   * @return array{lines: list<string>, partial: string}
   *   The lines, and the text after the last newline.
   */
  public function stream(int $index): array {
    return $this->streams[$index];
  }

  /**
   * Closes a stream's output buffer, draws its last line and removes it.
   *
   * @param int $index
   *   The index of the stream.
   *
   * @return list<string>
   *   The lines the stream's action wrote.
   */
  public function endStream(int $index): array {
    $level = $this->streams[$index]['level'];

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

      if ($this->streams === []) {
        $this->output->captureWith(NULL);
      }

      // A flush that threw leaves the buffers below it open. The stream is
      // already removed, so its handler draws nothing.
      while (ob_get_level() > $level) {
        ob_end_clean();
      }
    }
  }

  /**
   * Ends every open stream, innermost first, as the process exits.
   *
   * An exception from the output target is dropped, so every stream ends.
   */
  public function endStreams(): void {
    while ($this->streams !== []) {
      try {
        $this->endStream(count($this->streams) - 1);
      }
      catch (\Throwable) {
        // endStream() removes the stream even when it throws.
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
  public function lastFrame(string $line): string {
    $line = rtrim($line, "\r");
    $cut = strrpos($line, "\r");

    return $cut === FALSE ? $line : substr($line, $cut + 1);
  }

  /**
   * Returns the target the outermost stream started on.
   *
   * Every stream draws into the outermost one.
   *
   * @return resource|\Closure|null
   *   The output target (NULL = echo).
   */
  #[\Override]
  public function target() {
    return $this->streams[0]['output'] ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function capture(string $chunk): bool {
    // The cursor sequences of a flow or a widget are not text of the action,
    // and would leave an empty line. The task shows the cursor when it ends.
    if ($this->isCapturing() && in_array($chunk, ["\033[?25h", "\033[?25l"], TRUE)) {
      return TRUE;
    }

    // The paste mode of a flow inside the action has to reach the terminal.
    // An echo would go into the stream.
    if ($this->isCapturing() && in_array($chunk, [PromptyTerminal::PASTE_ON, PromptyTerminal::PASTE_OFF], TRUE)) {
      if ($this->target() !== NULL) {
        return FALSE;
      }

      fwrite(STDOUT, $chunk);

      return TRUE;
    }

    // Echoed output reaches the stream through its buffer, so only writes to
    // a stream or callable target are streamed here.
    if ($this->target() === NULL) {
      if ($this->buffer === NULL) {
        return FALSE;
      }

      $this->buffer .= $chunk;

      return TRUE;
    }

    $capturing = $this->capturingStream();

    if ($capturing === NULL) {
      return FALSE;
    }

    $this->feedStream($capturing, $chunk);

    return TRUE;
  }

  /**
   * Checks whether output goes into a stream.
   *
   * A stream draws its action's output, and counts the rows, itself.
   *
   * @return bool
   *   TRUE while a stream is open, outside the drawing of the outermost one.
   */
  #[\Override]
  public function isCapturing(): bool {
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
    $index = ($this->drawing ?? count($this->streams)) - 1;

    return $index >= 0 ? $index : NULL;
  }

  /**
   * Turns a chunk of buffered action output into drawn lines.
   *
   * An output handler cannot echo, so capture() collects what is drawn while
   * the handler runs, and the handler returns it in place of the chunk.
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
    $this->buffer = '';

    try {
      $this->feedStream($index, $buffer);

      return $this->buffer ?? '';
    }
    finally {
      $this->buffer = NULL;
    }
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

    // Appended in place, because joining a long line again for every write
    // takes time in proportion to its length.
    if (strpbrk($chunk, "\r\n") === FALSE && !str_ends_with($this->streams[$index]['partial'], "\r")) {
      $this->streams[$index]['partial'] .= $chunk;
      $chunk = '';
    }

    // Restored afterwards, since drawing a stream can feed the one below it.
    $drawing = $this->drawing;
    $this->drawing = $index;
    $stream = $this->streams[$index];

    $lines = [];

    if ($chunk !== '') {
      $lines = explode("\n", $stream['partial'] . $chunk);
      $partial = array_pop($lines);

      // lastFrame() keeps only the text after the last "\r", so a progress
      // meter that redraws 1 line keeps the partial line short. A trailing "\r"
      // stays, since the "\n" of a "\r\n" can arrive in the next write.
      $cut = strrpos(rtrim($partial, "\r"), "\r");
      $this->streams[$index]['partial'] = $cut === FALSE ? $partial : substr($partial, $cut + 1);
    }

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
        ($stream['draw'])($index);
      }
    }
    finally {
      $this->drawing = $drawing;
    }
  }

}
