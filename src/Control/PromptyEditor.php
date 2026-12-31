<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Opens text in the editor that the user configured for the shell.
 *
 * @prompty-module input
 * @prompty-internal
 */
class PromptyEditor {

  /**
   * The key that opens the editor.
   */
  public const KEY = 'ctrl-g';

  /**
   * What the control shares with the rest of the library.
   */
  protected PromptyRuntime $runtime;

  /**
   * Constructs an editor.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   */
  public function __construct(PromptyRuntime $runtime) {
    $this->runtime = $runtime;
  }

  /**
   * Checks whether the key opens an editor.
   *
   * @return bool
   *   FALSE when no editor is configured, or when the key is the back key.
   */
  public function isAvailable(): bool {
    return $this->command() !== '' && $this->runtime->settings->current()->backKey !== static::KEY;
  }

  /**
   * Lets the user edit text, and waits until the editor exits.
   *
   * The caller erases what it has drawn first, because an editor can leave the
   * cursor on any row. The cursor is at the start of an empty row afterwards.
   *
   * @param string $text
   *   The text to edit.
   *
   * @return string|null
   *   The saved text without the newline that ends its last line, or NULL when
   *   the editor failed.
   */
  public function open(#[\SensitiveParameter] string $text): ?string {
    // Only the owner can read the file. PHP removes it when the handle closes,
    // which exit() and a fatal error also do.
    $file = @tmpfile();

    // @codeCoverageIgnoreStart
    if ($file === FALSE) {
      return NULL;
    }
    // @codeCoverageIgnoreEnd

    $path = stream_get_meta_data($file)['uri'] ?? '';

    try {
      if (@fwrite($file, $text . "\n") !== strlen($text) + 1 || !$this->run($path)) {
        return NULL;
      }

      // Read by path, because an editor can replace the file instead of
      // writing to it.
      $saved = @file_get_contents($path);
    }
    finally {
      fclose($file);
    }

    return $saved === FALSE ? NULL : (string) preg_replace('/\r?\n\z/', '', $saved);
  }

  /**
   * Returns the configured command, or '' when there is none.
   */
  protected function command(): string {
    $visual = trim((string) getenv('VISUAL'));

    return $visual === '' ? trim((string) getenv('EDITOR')) : $visual;
  }

  /**
   * Runs the editor on the terminal, outside raw mode.
   *
   * @param string $path
   *   The file to edit.
   *
   * @return bool
   *   TRUE when the editor exits without an error.
   */
  protected function run(string $path): bool {
    $terminal = $this->runtime->terminal;
    $output = $this->runtime->settings->current()->output;
    // The editor inherits the other descriptors. Passing STDIN would drop the
    // keys that PHP has read ahead.
    $descriptors = is_resource($output) && stream_isatty($output) ? [1 => $output] : [];
    $is_suspended = $terminal->suspend();

    if ($is_suspended) {
      $terminal->showCursor();
    }

    // Ctrl+C reaches every process on the terminal, and would end this one
    // before the file is removed. The editor starts with the default handler.
    $handler = function_exists('pcntl_signal') ? pcntl_signal_get_handler(SIGINT) : NULL;

    if ($handler !== NULL) {
      pcntl_signal(SIGINT, static function (): void {});
    }

    try {
      // The shell splits the command, so it can hold arguments and quotes.
      $process = proc_open($this->command() . ' ' . escapeshellarg($path), $descriptors, $pipes);

      return is_resource($process) && proc_close($process) === 0;
    }
    finally {
      if ($handler !== NULL) {
        pcntl_signal_dispatch();
        pcntl_signal(SIGINT, $handler);
      }

      if ($is_suspended) {
        $terminal->resume();
        $terminal->hideCursor();
      }

      $this->runtime->output->write("\r\033[J");
    }
  }

}
