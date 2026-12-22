<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Reads and edits what the user types, and checks the answer it makes.
 *
 * Holds key reading, input editing, raw terminal mode, and the transform,
 * required and validate checks every question widget runs on its answer.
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
   * Coerces a discovered value to a boolean using the truthy/falsy lists.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param mixed $value
   *   The discovered value.
   * @param list<string> $truthy
   *   Values treated as TRUE.
   * @param list<string> $falsy
   *   Values treated as FALSE.
   *
   * @return bool
   *   The coerced boolean.
   *
   * @throws \InvalidArgumentException
   *   When the value appears in neither list.
   */
  protected function assertDiscoveredBool(string $label, mixed $value, array $truthy, array $falsy): bool {
    if (is_bool($value)) {
      return $value;
    }

    $display = is_scalar($value) ? trim((string) $value) : get_debug_type($value);
    $normalize = fn(string $token): string => strtolower(trim($token));
    $normalized = $normalize($display);

    if (in_array($normalized, array_map($normalize, $truthy), TRUE)) {
      return TRUE;
    }

    if (in_array($normalized, array_map($normalize, $falsy), TRUE)) {
      return FALSE;
    }

    $accepted = implode(', ', array_merge($truthy, $falsy));

    throw new \InvalidArgumentException($this->printable(sprintf('Discovered value "%s" for "%s" is not a valid answer. Accepted values: %s.', $display, $label, $accepted)));
  }

  /**
   * Applies a widget's transform to a string answer.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param callable|null $transform
   *   The transform, or NULL when the widget has none.
   * @param string $value
   *   The answer, as the widget would return it.
   *
   * @return string
   *   The transformed answer, or $value when there is no transform.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a string.
   */
  protected function transformString(string $label, ?callable $transform, string $value): string {
    if ($transform === NULL) {
      return $value;
    }

    $transformed = $this->runTransform($transform, $value);

    if (!is_string($transformed)) {
      $this->rejectTransformed($label, get_debug_type($transformed), 'a string');
    }

    return $transformed;
  }

  /**
   * Applies a widget's transform to a list of option keys.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param callable|null $transform
   *   The transform, or NULL when the widget has none.
   * @param list<string> $value
   *   The answer, as the widget would return it.
   *
   * @return list<string>
   *   The transformed answer, or $value when there is no transform.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a list of strings.
   */
  protected function transformKeys(string $label, ?callable $transform, array $value): array {
    if ($transform === NULL) {
      return $value;
    }

    $transformed = $this->runTransform($transform, $value);

    if (!is_array($transformed) || !array_is_list($transformed)) {
      $this->rejectTransformed($label, get_debug_type($transformed), 'a list of strings');
    }

    $keys = [];

    foreach ($transformed as $entry) {
      if (!is_string($entry)) {
        $this->rejectTransformed($label, 'a list holding ' . get_debug_type($entry), 'a list of strings');
      }

      $keys[] = $entry;
    }

    return $keys;
  }

  /**
   * Applies a widget's transform to a boolean answer.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param callable|null $transform
   *   The transform, or NULL when the widget has none.
   * @param bool $value
   *   The answer, as the widget would return it.
   *
   * @return bool
   *   The transformed answer, or $value when there is no transform.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a boolean.
   */
  protected function transformBool(string $label, ?callable $transform, bool $value): bool {
    if ($transform === NULL) {
      return $value;
    }

    $transformed = $this->runTransform($transform, $value);

    if (!is_bool($transformed)) {
      $this->rejectTransformed($label, get_debug_type($transformed), 'a boolean');
    }

    return $transformed;
  }

  /**
   * Calls a widget's transform.
   *
   * The transform is caller code that can run while the terminal is in raw
   * mode, so the terminal is restored before any exception leaves the widget.
   *
   * @param callable $transform
   *   The transform.
   * @param string|bool|list<string> $value
   *   The answer, as the widget would return it.
   *
   * @return mixed
   *   Whatever the transform returns.
   */
  protected function runTransform(callable $transform, string|bool|array $value): mixed {
    try {
      return $transform($value);
    }
    catch (\Throwable $throwable) {
      $this->teardownTty();

      throw $throwable;
    }
  }

  /**
   * Rejects a transformed answer of the wrong type.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param string $actual
   *   A description of what the transform returned.
   * @param string $expected
   *   A description of the type the widget answers with.
   *
   * @throws \UnexpectedValueException
   *   Always.
   */
  protected function rejectTransformed(string $label, string $actual, string $expected): never {
    $this->teardownTty();

    throw new \UnexpectedValueException($this->printable(sprintf('Transform for "%s" returned %s. A transform returns %s, the type the widget answers with.', $label, $actual, $expected)));
  }

  /**
   * Runs a widget's validator against an answer.
   *
   * The validator is caller code that can run while the terminal is in raw
   * mode, so the terminal is restored before any exception leaves the widget.
   *
   * An empty answer to a required widget is rejected before the validator
   * runs, so the validator only receives answers that are not empty.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param bool|string $required
   *   FALSE, TRUE to reject an empty answer with the 'required' label, or the
   *   message to reject it with.
   * @param callable|null $validate
   *   The validator, or NULL when the widget has none.
   * @param string|bool|list<string> $value
   *   The answer, as the widget would return it.
   * @param array<string, mixed> $results
   *   The flow results collected so far.
   *
   * @return string|null
   *   The trimmed error message, or NULL when the answer is valid. A message
   *   with no printable text counts as valid.
   *
   * @throws \UnexpectedValueException
   *   When the validator returns neither NULL nor a string.
   */
  protected function validateAnswer(string $label, bool|string $required, ?callable $validate, string|bool|array $value, array $results): ?string {
    $is_empty = is_array($value) ? $value === [] : is_string($value) && trim($value) === '';

    if (($required === FALSE || !$is_empty) && $validate === NULL) {
      return NULL;
    }

    try {
      if ($required !== FALSE && $is_empty) {
        // A blank message would read as no error, so it takes the label.
        $error = is_string($required) && trim($this->printable($required)) !== '' ? trim($required) : $this->label('required');
      }
      else {
        /** @var callable $validate */
        $error = $validate($value, $results);

        if ($error !== NULL && !is_string($error)) {
          throw new \UnexpectedValueException($this->printable(sprintf('Validator for "%s" returned %s. A validator returns NULL for a valid answer or an error message string.', $label, get_debug_type($error))));
        }

        $error = $error === NULL || trim($this->printable($error)) === '' ? NULL : trim($error);
      }

      if ($error !== NULL && static::$onInvalid instanceof \Closure) {
        (static::$onInvalid)($label, $value, $error);
      }
    }
    catch (\Throwable $throwable) {
      $this->teardownTty();

      throw $throwable;
    }

    return $error;
  }

  /**
   * Rejects an empty or invalid answer that was resolved without input.
   *
   * The rejected answer is drawn with its error message before the exception
   * is thrown.
   *
   * @param string $parameter
   *   The source of the answer, capitalized, opening the error message:
   *   'Discovered' or 'Default'.
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param bool|string $required
   *   FALSE, TRUE to reject an empty answer with the 'required' label, or the
   *   message to reject it with.
   * @param callable|null $validate
   *   The validator, or NULL when the widget has none.
   * @param string|bool|list<string> $value
   *   The resolved answer, as the widget would return it.
   * @param array<string, mixed> $results
   *   The flow results collected so far.
   * @param \Closure $render_failed
   *   Receives the error message and returns the lines that draw the rejected
   *   answer.
   *
   * @throws \InvalidArgumentException
   *   When the answer is required and empty, or the validator returns an
   *   error message.
   */
  protected function assertResolvedValid(string $parameter, string $label, bool|string $required, ?callable $validate, string|bool|array $value, array $results, \Closure $render_failed): void {
    $error = $this->validateAnswer($label, $required, $validate, $value, $results);

    if ($error === NULL) {
      return;
    }

    // A list is shown in the comma-separated form a variable supplies it in.
    $display = match (TRUE) {
      is_bool($value) => $value ? 'true' : 'false',
      is_array($value) => implode(',', $value),
      default => $value,
    };

    /** @var array<int, string> $lines */
    $lines = $render_failed($error);
    $this->printLines($lines);

    $this->throwDrawn(new \InvalidArgumentException($this->printable(sprintf('%s value "%s" for "%s" is not valid. %s', $parameter, $display, $label, $error))));
  }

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
  protected function readKey(bool $is_asking = TRUE): string {
    if ($is_asking) {
      $this->recordAsked();
    }

    $stream = $this->input ?? STDIN;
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
  protected function readCharacterRest(string $key): void {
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

    $stream = $this->input ?? STDIN;

    // A Latin-1 terminal sends an accented letter as 1 byte that reads as a
    // lead byte, so a missing byte ends the read instead of blocking.
    while ($rest > 0 && $this->readSequenceByte($stream) !== '') {
      $rest--;
    }
  }

  /**
   * Checks whether a key leaves the widget without an answer.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE for the 2 cancel keys and for the end of the input stream.
   */
  protected function isCancelKey(string $key): bool {
    return in_array($key, ['ctrl-c', 'escape', 'eof'], TRUE);
  }

  /**
   * Checks whether a key types into an input buffer or moves its cursor.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE for a printable character, the space and the keys editInput()
   *   moves or deletes with.
   */
  protected function isEditKey(string $key): bool {
    if ($this->typedCharacter($key) !== NULL) {
      return TRUE;
    }

    return in_array($key, ['left', 'right', 'home', 'end', 'backspace', 'delete'], TRUE);
  }

  /**
   * Returns the character a key types into an input buffer.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return string|null
   *   ' ' for the space, the byte itself for a printable byte, or NULL for a
   *   key that types nothing.
   */
  protected function typedCharacter(string $key): ?string {
    return match (TRUE) {
      $key === 'space' => ' ',
      // Bytes 0x80-0xFF are typed characters, as printable ASCII is, so a
      // UTF-8 character read 1 byte per readKey() call accumulates in the
      // buffer.
      strlen($key) === 1 && ord($key) >= 32 => $key,
      default => NULL,
    };
  }

  /**
   * Applies a key to an input buffer split at the cursor.
   *
   * Moving and deleting step over 1 character, as firstCluster() and
   * lastCluster() measure it.
   *
   * @param string $key
   *   A key name returned by readKey().
   * @param string $before
   *   The buffer before the cursor.
   * @param string $after
   *   The buffer from the cursor on.
   * @param bool $is_replacing
   *   TRUE to replace the whole buffer with a typed character instead of
   *   inserting it at the cursor.
   *
   * @return array{string, string}
   *   The buffer before and from the cursor once the key is applied. A key
   *   that does not edit leaves both unchanged.
   */
  protected function editInput(string $key, string $before, string $after, bool $is_replacing = FALSE): array {
    $typed = $this->typedCharacter($key);

    if ($typed !== NULL) {
      return $is_replacing ? [$typed, ''] : [$before . $typed, $after];
    }

    $last = $this->lastCluster($before);
    $next = $this->firstCluster($after);

    return match (TRUE) {
      $key === 'left' => [substr($before, 0, strlen($before) - strlen($last)), $last . $after],
      $key === 'right' => [$before . $next, substr($after, strlen($next))],
      $key === 'home' => ['', $before . $after],
      $key === 'end' => [$before . $after, ''],
      $key === 'backspace' => [substr($before, 0, strlen($before) - strlen($last)), $after],
      $key === 'delete' => [$before, substr($after, strlen($next))],
      default => [$before, $after],
    };
  }

  /**
   * Puts the terminal into raw mode and saves the settings it replaces.
   *
   * Leaves prevTty NULL when an input stream is injected or stdin is not a
   * TTY.
   */
  protected function setupTty(): void {
    $this->prevTty = $this->input === NULL ? (shell_exec('stty -g 2>' . static::NULL_DEVICE) ?: NULL) : NULL;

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
  protected function teardownTty(): void {
    if ($this->prevTty !== NULL) {
      // @codeCoverageIgnoreStart
      $this->restoreTty($this->prevTty);
      $this->showCursor();
      $this->prevTty = NULL;
      // @codeCoverageIgnoreEnd
    }
  }

  /**
   * Renders the input of a text or suggest widget with its cursor.
   *
   * An untouched default draws in 'input_default', any other buffer in
   * 'white', and an empty buffer shows $placeholder. The cursor is a block
   * after the buffer, or the character under it drawn in 'input_cursor'. That
   * style draws nothing with ANSI off, so the block goes before the character.
   *
   * @param string $before
   *   The buffer before the cursor.
   * @param string $after
   *   The buffer from the cursor on.
   * @param bool $is_default_untouched
   *   TRUE while the buffer holds the seeded default and no key has edited
   *   it or moved its cursor.
   * @param string $placeholder
   *   Text shown while the buffer is empty.
   *
   * @return string
   *   The styled input, without a gutter.
   */
  protected function renderInput(string $before, string $after, bool $is_default_untouched, string $placeholder): string {
    $block = $this->color('█', 'cyan');

    if ($before === '' && $after === '') {
      return $this->color($placeholder, 'gray') . $block;
    }

    $style = $is_default_untouched ? 'input_default' : 'white';

    // The buffer holds bytes as typed, and a paste can put a control
    // character among them.
    $before = $this->color($this->printable($before), $style);
    $after = $this->printable($after);

    if ($after === '') {
      return $before . $block;
    }

    $next = $this->firstCluster($after);
    $rest = $this->color(substr($after, strlen($next)), $style);

    if ($this->cfgColors['input_cursor'] === '') {
      return $before . $block . $next . $rest;
    }

    return $before . $this->color($next, 'input_cursor') . $rest;
  }

}
