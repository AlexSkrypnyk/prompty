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
   * Returns the placeholder while the buffer is empty, or ''.
   */
  public function visiblePlaceholder(): string {
    return $this->contents() === '' ? $this->placeholder : '';
  }

  /**
   * Applies a key to the buffer.
   *
   * Moving and deleting step over 1 character, as firstCluster() and
   * lastCluster() measure it, or over 1 word and the spaces between it and the
   * cursor. Spaces and newlines separate words. The keys that act on a line
   * stop at a newline. A key that does not edit changes nothing.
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

    // The separator added in front makes the position that of the first byte
    // after the last separator, and 0 when there is none.
    $words = rtrim($this->before, " \n");
    $word_start = (int) max(strrpos(' ' . $words, ' '), strrpos("\n" . $words, "\n"));
    $line_start = (int) strrpos("\n" . $this->before, "\n");
    $spaces = strspn($this->after, " \n");
    $word_end = $spaces + strcspn($this->after, " \n", $spaces);
    $line_end = strcspn($this->after, "\n");

    $edited = match ($key) {
      'left' => [$shortened, $last . $this->after],
      'right' => [$this->before . $next, $remaining],
      'home', 'ctrl-a' => [substr($this->before, 0, $line_start), substr($this->before, $line_start) . $this->after],
      'end', 'ctrl-e' => [$this->before . substr($this->after, 0, $line_end), substr($this->after, $line_end)],
      'backspace' => [$shortened, $this->after],
      'delete' => [$this->before, $remaining],
      'word-left' => [substr($this->before, 0, $word_start), substr($this->before, $word_start) . $this->after],
      'word-right' => [$this->before . substr($this->after, 0, $word_end), substr($this->after, $word_end)],
      'word-backspace', 'ctrl-w' => [substr($this->before, 0, $word_start), $this->after],
      'ctrl-k' => [$this->before, substr($this->after, $line_end)],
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
   * Replaces the whole text and moves the cursor to its end.
   *
   * @param string $text
   *   The printable text.
   */
  public function replace(#[\SensitiveParameter] string $text): void {
    $this->before = $text;
    $this->after = '';
    $this->isDefaultUntouched = FALSE;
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
    if ($this->contents() === '') {
      return $this->style->color($this->placeholder, 'gray') . $this->style->color('█', 'cyan');
    }

    return $this->withCursor($this->before, $this->after);
  }

  /**
   * Returns the color that the text is drawn in.
   */
  protected function textStyle(): string {
    return $this->isDefaultUntouched ? 'input_default' : 'white';
  }

  /**
   * Renders text with the cursor in it.
   *
   * @param string $before
   *   The text before the cursor, as typed.
   * @param string $after
   *   The text from the cursor on, as typed.
   *
   * @return string
   *   The styled text.
   */
  protected function withCursor(#[\SensitiveParameter] string $before, #[\SensitiveParameter] string $after): string {
    $block = $this->style->color('█', 'cyan');
    $style = $this->textStyle();

    $before = $this->style->color($this->drawn($before), $style);
    $after = $this->drawn($after);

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
