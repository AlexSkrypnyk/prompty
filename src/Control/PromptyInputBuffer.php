<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds the text a user types, split at the cursor.
 *
 * @prompty-module input
 * @prompty-internal
 */
class PromptyInputBuffer {

  /**
   * Makes the drawn text printable and splits it into characters.
   */
  protected PromptyText $text;

  /**
   * Styles the drawn text.
   */
  protected PromptyStyle $style;

  /**
   * The text before the cursor.
   */
  protected string $before;

  /**
   * The text from the cursor on.
   */
  protected string $after = '';

  /**
   * The text shown while the buffer is empty.
   */
  protected string $placeholder;

  /**
   * Whether the buffer holds a default that no key has edited.
   *
   * The first typed character then replaces the whole buffer.
   */
  protected bool $isDefaultUntouched;

  /**
   * Constructs a buffer with the cursor at the end of its text.
   *
   * @param PromptyText $text
   *   Makes the drawn text printable and splits it into characters.
   * @param PromptyStyle $style
   *   Styles the drawn text.
   * @param string $contents
   *   The text to start with.
   * @param string $placeholder
   *   The text to show while the buffer is empty.
   * @param bool $is_default
   *   Whether $contents is a default that typing replaces.
   */
  public function __construct(PromptyText $text, PromptyStyle $style, string $contents, string $placeholder, bool $is_default) {
    $this->text = $text;
    $this->style = $style;
    $this->before = $contents;
    $this->placeholder = $placeholder;
    $this->isDefaultUntouched = $is_default && $contents !== '';
  }

  /**
   * Returns the whole text, as typed.
   */
  public function contents(): string {
    return $this->before . $this->after;
  }

  /**
   * Applies a key to the buffer.
   *
   * Moving and deleting step over 1 character, as firstCluster() and
   * lastCluster() measure it, or over 1 word and the spaces between it and the
   * cursor. Words are separated by spaces. A key that does not edit changes
   * nothing.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE when the key typed a character.
   */
  public function edit(string $key): bool {
    $typed = $this->typedCharacter($key);

    if ($typed !== NULL) {
      $this->insert($typed);

      return TRUE;
    }

    $last = $this->text->lastCluster($this->before);
    $next = $this->text->firstCluster($this->after);
    $shortened = substr($this->before, 0, strlen($this->before) - strlen($last));
    $remaining = substr($this->after, strlen($next));

    // The space added in front makes the position that of the word's first
    // byte, and 0 for the first word.
    $word_start = (int) strrpos(' ' . rtrim($this->before, ' '), ' ');
    $spaces = strspn($this->after, ' ');
    $word_end = $spaces + strcspn($this->after, ' ', $spaces);

    $edited = match ($key) {
      'left' => [$shortened, $last . $this->after],
      'right' => [$this->before . $next, $remaining],
      'home', 'ctrl-a' => ['', $this->contents()],
      'end', 'ctrl-e' => [$this->contents(), ''],
      'backspace' => [$shortened, $this->after],
      'delete' => [$this->before, $remaining],
      'word-left' => [substr($this->before, 0, $word_start), substr($this->before, $word_start) . $this->after],
      'word-right' => [$this->before . substr($this->after, 0, $word_end), substr($this->after, $word_end)],
      'word-backspace', 'ctrl-w' => [substr($this->before, 0, $word_start), $this->after],
      'ctrl-k' => [$this->before, ''],
      default => NULL,
    };

    if ($edited === NULL) {
      return FALSE;
    }

    [$this->before, $this->after] = $edited;
    $this->isDefaultUntouched = FALSE;

    return FALSE;
  }

  /**
   * Inserts pasted text as 1 printable line, without its trailing newlines.
   *
   * @param string $text
   *   The text as the terminal sent it.
   *
   * @return bool
   *   TRUE when there was text to insert.
   */
  public function paste(#[\SensitiveParameter] string $text): bool {
    $text = $this->text->printable(rtrim($text, "\r\n"));

    if ($text === '') {
      return FALSE;
    }

    $this->insert($text);

    return TRUE;
  }

  /**
   * Inserts text at the cursor, or in place of an untouched default.
   *
   * @param string $text
   *   The text.
   */
  protected function insert(#[\SensitiveParameter] string $text): void {
    [$this->before, $this->after] = $this->isDefaultUntouched ? [$text, ''] : [$this->before . $text, $this->after];
    $this->isDefaultUntouched = FALSE;
  }

  /**
   * Renders the text with its cursor.
   *
   * An untouched default draws in 'input_default', any other text in 'white',
   * and an empty buffer shows the placeholder. The cursor is a block after the
   * text, or the character under it drawn in 'input_cursor'. That style draws
   * nothing with ANSI off, so the block goes before the character.
   *
   * @return string
   *   The styled text, without a gutter.
   */
  public function rendered(): string {
    $block = $this->style->color('█', 'cyan');

    if ($this->contents() === '') {
      return $this->style->color($this->placeholder, 'gray') . $block;
    }

    $style = $this->isDefaultUntouched ? 'input_default' : 'white';

    $before = $this->style->color($this->drawn($this->before), $style);
    $after = $this->drawn($this->after);

    if ($after === '') {
      return $before . $block;
    }

    $next = $this->text->firstCluster($after);
    $rest = $this->style->color(substr($after, strlen($next)), $style);

    return $before . ($this->style->code('input_cursor') === '' ? $block . $next : $this->style->color($next, 'input_cursor')) . $rest;
  }

  /**
   * Returns the text that shows a part of the buffer.
   *
   * @param string $text
   *   The part, as typed. A paste can put a control character in it.
   *
   * @return string
   *   The printable text.
   */
  protected function drawn(#[\SensitiveParameter] string $text): string {
    return $this->text->printable($text);
  }

  /**
   * Returns the character a key types.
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

}
