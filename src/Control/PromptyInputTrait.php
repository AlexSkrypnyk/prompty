<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Reads keys, and switches the terminal to raw mode while they are read.
 *
 * @prompty-module input
 */
trait PromptyInputTrait {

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
   * Reads a single keypress from the input stream and returns its name.
   *
   * A stream that is exhausted or cannot be read yields 'eof', which ends the
   * widget instead of being retried. Any other control byte from 0x01 to
   * 0x1A reads as 'ctrl-a' to 'ctrl-z'.
   *
   * Reading a key marks the flow step being rendered as one that asked,
   * unless $is_asking is FALSE.
   *
   * @param bool $is_asking
   *   Whether the key answers a question the step can be reopened for.
   *
   * @return string
   *   The key name.
   */
  public function readKey(bool $is_asking = TRUE): string {
    if ($is_asking) {
      $this->recordAsked();
    }

    $stream = $this->runtime->input() ?? STDIN;
    $char = fread($stream, 1);

    if ($char === FALSE || $char === '') {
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
   * Reads the rest of an escape sequence and returns the key it encodes.
   *
   * A terminal sends a cursor key as ESC followed by a CSI ('[') or SS3 ('O')
   * sequence. Any other ESC reads as the Escape key, including ESC followed
   * by a plain byte, which a terminal sends for a key pressed with Alt.
   *
   * @param resource $stream
   *   The input stream, positioned after the ESC byte.
   *
   * @return string
   *   'up', 'down', 'right', 'left', 'home' or 'end' for a cursor key,
   *   'delete' for the Delete key, 'unknown' for any other complete
   *   sequence, or 'escape'.
   */
  protected function readEscapeSequence($stream): string {
    $introducer = $this->readSequenceByte($stream);

    if ($introducer !== '[' && $introducer !== 'O') {
      return 'escape';
    }

    $sequence = '';

    // An SS3 sequence ends after 1 byte. A CSI sequence continues through
    // bytes in 0x20-0x3F and ends with the first byte outside that range.
    do {
      $byte = $this->readSequenceByte($stream);

      if ($byte === '') {
        return 'escape';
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
      default => 'unknown',
    };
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
    $read = [$stream];
    $write = NULL;
    $except = NULL;

    // Seekable streams such as php://memory are read without a poll: their
    // bytes are all present, and stream_select() rejects a memory stream. A
    // failed poll returns FALSE, not 0, and falls through to the read.
    if (!stream_get_meta_data($stream)['seekable'] && stream_select($read, $write, $except, 0, static::ESCAPE_TIMEOUT) === 0) {
      return '';
    }

    return (string) fread($stream, 1);
  }

  /**
   * Reads the remaining bytes of a UTF-8 character whose first byte is a key.
   *
   * A key is read 1 byte at a time by readKey(), so a multibyte character left
   * unread would reach the next widget as stray bytes. A byte that cannot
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

  /**
   * Puts the terminal into raw mode and saves the settings it replaces.
   *
   * Leaves prevTty NULL when an input stream is injected or stdin is not a
   * TTY.
   */
  public function setupTty(): void {
    $this->prevTty = $this->runtime->input() === NULL ? (shell_exec('stty -g 2>' . static::NULL_DEVICE) ?: NULL) : NULL;

    if ($this->prevTty !== NULL) {
      // @codeCoverageIgnoreStart
      $this->prevTty = trim($this->prevTty);
      $this->enterRawMode();
      $this->hideCursor();
      // @codeCoverageIgnoreEnd
    }
  }

  /**
   * Restores the terminal settings saved by setupTty() and shows the cursor.
   */
  public function teardownTty(): void {
    if ($this->prevTty !== NULL) {
      // @codeCoverageIgnoreStart
      $this->restoreTty($this->prevTty);
      $this->showCursor();
      $this->prevTty = NULL;
      // @codeCoverageIgnoreEnd
    }
  }

}
