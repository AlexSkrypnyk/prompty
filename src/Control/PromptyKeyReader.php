<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Reads keys from the input stream of the runtime.
 *
 * @prompty-module input
 * @prompty-internal
 */
class PromptyKeyReader {

  /**
   * Microseconds to wait for each further byte of a key.
   *
   * A key is an escape sequence or a multibyte character, and a terminal
   * writes all bytes of a key's sequence at once. The wait covers a
   * sequence split in transit, such as over SSH, and is the delay before a
   * lone Escape press registers.
   */
  protected const ESCAPE_TIMEOUT = 50000;

  /**
   * What a terminal sends after pasted text.
   */
  protected const PASTE_END = "\033[201~";

  /**
   * A byte in a seekable stream that stands for a wait with no key.
   */
  protected const WAIT = "\0";

  /**
   * Holds the input stream, which can be replaced between 2 reads.
   */
  protected PromptyRuntime $runtime;

  /**
   * The text of the last paste, as the terminal sent it.
   */
  protected string $pasted = '';

  /**
   * Constructs a key reader.
   *
   * @param PromptyRuntime $runtime
   *   The runtime whose input stream is read.
   */
  public function __construct(PromptyRuntime $runtime) {
    $this->runtime = $runtime;
  }

  /**
   * Reads a single keypress from the input stream and returns its name.
   *
   * A stream that is exhausted or cannot be read yields 'eof', which ends the
   * control instead of being retried. Any other control byte from 0x01 to
   * 0x1A reads as 'ctrl-a' to 'ctrl-z'. A whole paste reads as 'paste', and
   * pasted() returns its text.
   *
   * @return string
   *   The key name.
   */
  public function readKey(): string {
    $stream = $this->runtime->input() ?? STDIN;
    $char = $this->readByte($stream);

    if ($char === '') {
      return 'eof';
    }

    return match (TRUE) {
      $char === "\x03" => 'ctrl-c',
      $char === "\n", $char === "\r" => 'enter',
      $char === "\x7f", $char === "\x08" => 'backspace',
      $char === "\t" => 'tab',
      $char === ' ' => 'space',
      $char === "\x1b" => $this->readEscapeSequence($stream),
      ord($char) >= 0x01 && ord($char) <= 0x1A => 'ctrl-' . chr(ord($char) + 0x60),
      default => $char,
    };
  }

  /**
   * Reads a line up to its newline.
   *
   * @return string|null
   *   The line without its line ending, or NULL when the stream has ended or
   *   the line holds a Ctrl+C byte.
   */
  public function readLine(): ?string {
    $stream = $this->runtime->input() ?? STDIN;
    $line = '';

    while (($byte = $this->readByte($stream)) !== '' && $byte !== "\n") {
      if ($byte === "\x03") {
        return NULL;
      }

      $line .= $byte;
    }

    return $byte === '' && $line === '' ? NULL : preg_replace('/\r$/D', '', $line);
  }

  /**
   * Waits for the first byte of a key, which stays unread.
   *
   * A seekable stream holds all its keys from the start, so nothing is waited
   * for. There, a WAIT byte lets the time run out at once.
   *
   * @param int $seconds
   *   The seconds to wait.
   * @param \Closure $tick
   *   Receives the seconds left, from $seconds down to 1, as each one starts.
   *
   * @return bool
   *   TRUE when a key arrived or the stream has ended, or FALSE when the time
   *   is up.
   */
  public function waitForKey(int $seconds, \Closure $tick): bool {
    $end = hrtime(TRUE) / 1e9 + $seconds;

    for ($left = $seconds; $left > 0; $left--) {
      $tick($left);

      // Measured from the end, so the time that a tick takes does not add up.
      if ($this->isKeyReady($end - $left + 1 - hrtime(TRUE) / 1e9)) {
        return TRUE;
      }
    }

    // Only a WAIT byte is still unread when the time is up.
    $this->runtime->unread = '';

    return FALSE;
  }

  /**
   * Checks whether a byte arrives in time.
   *
   * @param float $seconds
   *   The seconds to wait. A negative number does not wait.
   *
   * @return bool
   *   TRUE when a byte can be read or the stream has ended.
   */
  protected function isKeyReady(float $seconds): bool {
    $stream = $this->runtime->input() ?? STDIN;

    if (stream_get_meta_data($stream)['seekable']) {
      if ($this->runtime->unread === '') {
        $this->runtime->unread = $this->readByte($stream);
      }

      return $this->runtime->unread !== static::WAIT;
    }

    return $this->runtime->unread !== '' || $this->isReadable($stream, (int) (max(0, $seconds) * 1e6));
  }

  /**
   * Returns the text of the last paste.
   *
   * @return string
   *   The bytes the terminal sent, control characters included.
   */
  public function pasted(): string {
    return $this->pasted;
  }

  /**
   * Checks whether more input follows the last key at once.
   *
   * A terminal without the paste mode sends pasted text as keys, with no pause
   * between them.
   *
   * @return bool
   *   TRUE when input is waiting, or arrives within ESCAPE_TIMEOUT. Input that
   *   does not come from a terminal is never waiting.
   */
  public function isKeyPending(): bool {
    $stream = $this->runtime->input() ?? STDIN;

    return $this->runtime->unread !== '' || (stream_isatty($stream) && $this->isReadable($stream, static::ESCAPE_TIMEOUT));
  }

  /**
   * Reads the rest of an escape sequence and returns the key it encodes.
   *
   * A terminal sends a cursor key as ESC followed by a CSI ('[') or SS3 ('O')
   * sequence, and a key pressed with Alt as ESC followed by that key. An ESC
   * with nothing after it is the Escape key.
   *
   * @param resource $stream
   *   The input stream, positioned after the ESC byte.
   *
   * @return string
   *   'up', 'down', 'right', 'left', 'home' or 'end' for a cursor key,
   *   'page-up' or 'page-down' for a page key, 'delete' for the Delete key,
   *   'word-left', 'word-right' or 'word-backspace' for a key that edits by
   *   word, 'paste' for a paste, 'escape' for the Escape key, or 'unknown' for
   *   any other sequence.
   */
  protected function readEscapeSequence($stream): string {
    $sequence = '';

    // Some terminals send Alt with a cursor key as ESC before the sequence of
    // that key.
    while (($introducer = $this->readSequenceByte($stream)) === "\x1b") {
      $sequence = 'alt-';
    }

    if ($introducer === '') {
      return $sequence === '' ? 'escape' : 'unknown';
    }

    if ($introducer !== '[' && $introducer !== 'O') {
      $this->readCharacterRest($introducer);

      return match ($introducer) {
        'b', 'B' => 'word-left',
        'f', 'F' => 'word-right',
        "\x7f", "\x08" => 'word-backspace',
        default => 'unknown',
      };
    }

    // An SS3 sequence ends after 1 byte. A CSI sequence continues through
    // bytes in 0x20-0x3F and ends with the first byte outside that range.
    do {
      $byte = $this->readSequenceByte($stream);

      // Alt with '[' or 'O' sends the introducer alone.
      if ($byte === '') {
        return 'unknown';
      }

      $sequence .= $byte;
    } while ($introducer === '[' && ord($byte) >= 0x20 && ord($byte) <= 0x3F);

    return match ($sequence) {
      'A' => 'up',
      'B' => 'down',
      'C' => 'right',
      'D' => 'left',
      // Terminals disagree on Home and End: xterm sends 'H' and 'F', the
      // Linux console '1~' and '4~', rxvt '7~' and '8~'.
      'H', '1~', '7~' => 'home',
      'F', '4~', '8~' => 'end',
      '3~' => 'delete',
      '5~' => 'page-up',
      '6~' => 'page-down',
      // The number after ';' is the modifier: 3 or 9 for Alt, 5 for Ctrl.
      'alt-D', '1;3D', '1;5D', '1;9D' => 'word-left',
      'alt-C', '1;3C', '1;5C', '1;9C' => 'word-right',
      // A paste can follow an Escape press at once.
      '200~', 'alt-200~' => $this->readPaste($stream),
      default => 'unknown',
    };
  }

  /**
   * Reads pasted text up to the marker that ends it.
   *
   * Waits for the marker without a timeout, so the rest of a slow paste is
   * never read as keys. The end of the stream also ends the paste.
   *
   * Not every terminal removes an end marker from the text it pastes, so only
   * the last one of a burst ends the paste. A seekable stream holds all its
   * keys from the start, and there the first end marker ends the paste.
   *
   * @param resource $stream
   *   The input stream, positioned after the start marker.
   *
   * @return string
   *   'paste'.
   */
  protected function readPaste($stream): string {
    $text = '';

    do {
      $byte = $this->readByte($stream);
      $text .= $byte;
    } while ($byte !== '' && !str_ends_with($text, static::PASTE_END));

    $ahead = '';

    while (!stream_get_meta_data($stream)['seekable'] && ($byte = $this->readSequenceByte($stream)) !== '') {
      $ahead .= $byte;

      if (str_ends_with($ahead, static::PASTE_END)) {
        $text .= $ahead;
        $ahead = '';
      }
    }

    // The bytes belong to the next key, which another control can read.
    $this->runtime->unread = $ahead;

    $this->pasted = str_ends_with($text, static::PASTE_END) ? substr($text, 0, -strlen(static::PASTE_END)) : $text;

    return 'paste';
  }

  /**
   * Reads the next byte, waiting until it arrives.
   *
   * @param resource $stream
   *   The input stream.
   *
   * @return string
   *   The byte, or an empty string when the stream has ended.
   */
  protected function readByte($stream): string {
    $unread = $this->runtime->unread;

    if ($unread === '') {
      return (string) fread($stream, 1);
    }

    $this->runtime->unread = substr($unread, 1);

    return $unread[0];
  }

  /**
   * Reads the next byte of a key if it arrives in time.
   *
   * A key is an escape sequence or a multibyte character.
   *
   * @param resource $stream
   *   The input stream.
   *
   * @return string
   *   The byte, or an empty string when none arrives within ESCAPE_TIMEOUT or
   *   the stream has ended.
   */
  protected function readSequenceByte($stream): string {
    // Seekable streams such as php://memory are read without a poll: their
    // bytes are all present, and stream_select() rejects a memory stream.
    if ($this->runtime->unread === '' && !stream_get_meta_data($stream)['seekable'] && !$this->isReadable($stream, static::ESCAPE_TIMEOUT)) {
      return '';
    }

    return $this->readByte($stream);
  }

  /**
   * Polls a stream until it can be read.
   *
   * @param resource $stream
   *   The stream, which is not seekable.
   * @param int $microseconds
   *   The most microseconds to wait.
   *
   * @return bool
   *   FALSE when nothing arrived in time. A poll that a signal interrupts
   *   starts again for the time left. Any other failed poll returns TRUE, so
   *   the caller goes on to read.
   */
  protected function isReadable($stream, int $microseconds): bool {
    $end = hrtime(TRUE) / 1e3 + $microseconds;
    $is_interrupted = FALSE;

    // The error number of stream_select() is only in its warning. 4 is EINTR.
    set_error_handler(static function (int $level, string $message) use (&$is_interrupted): bool {
      return $is_interrupted = str_contains($message, 'select [4]');
    });

    try {
      do {
        $read = [$stream];
        $write = NULL;
        $except = NULL;
        $count = stream_select($read, $write, $except, 0, (int) max(0, $end - hrtime(TRUE) / 1e3));
      } while ($count === FALSE && $is_interrupted);
    }
    finally {
      restore_error_handler();
    }

    return $count !== 0;
  }

  /**
   * Reads the remaining bytes of a UTF-8 character whose first byte is a key.
   *
   * A key is read 1 byte at a time by readKey(), so a multibyte character left
   * unread would reach the next control as stray bytes. A byte that cannot
   * lead a UTF-8 character is read alone.
   *
   * @param string $key
   *   A key returned by readKey().
   */
  public function readCharacterRest(string $key): void {
    if (strlen($key) !== 1) {
      return;
    }

    $byte = ord($key);
    $rest = match (TRUE) {
      $byte >= 0xC2 && $byte <= 0xDF => 1,
      $byte >= 0xE0 && $byte <= 0xEF => 2,
      $byte >= 0xF0 && $byte <= 0xF4 => 3,
      default => 0,
    };

    $stream = $this->runtime->input() ?? STDIN;

    // A Latin-1 terminal sends an accented letter as 1 byte that reads as a
    // lead byte, so a missing byte ends the read instead of blocking.
    while ($rest > 0 && $this->readSequenceByte($stream) !== '') {
      $rest--;
    }
  }

}
