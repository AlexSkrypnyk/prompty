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
   * The instance the text is styled and measured with.
   */
  protected Prompty $prompty;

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
   * @param \AlexSkrypnyk\Prompty\Prompty $prompty
   *   The instance to style and measure with.
   * @param string $text
   *   The text to start with.
   * @param string $placeholder
   *   The text to show while the buffer is empty.
   * @param bool $is_default
   *   Whether $text is a default that typing replaces.
   */
  public function __construct(Prompty $prompty, string $text, string $placeholder, bool $is_default) {
    $this->prompty = $prompty;
    $this->before = $text;
    $this->placeholder = $placeholder;
    $this->isDefaultUntouched = $is_default && $text !== '';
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
   * lastCluster() measure it. A key that does not edit changes nothing.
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
      [$this->before, $this->after] = $this->isDefaultUntouched ? [$typed, ''] : [$this->before . $typed, $this->after];
      $this->isDefaultUntouched = FALSE;

      return TRUE;
    }

    if (!in_array($key, ['left', 'right', 'home', 'end', 'backspace', 'delete'], TRUE)) {
      return FALSE;
    }

    $last = $this->prompty->lastCluster($this->before);
    $next = $this->prompty->firstCluster($this->after);
    $shortened = substr($this->before, 0, strlen($this->before) - strlen($last));
    $remaining = substr($this->after, strlen($next));

    [$this->before, $this->after] = match ($key) {
      'left' => [$shortened, $last . $this->after],
      'right' => [$this->before . $next, $remaining],
      'home' => ['', $this->contents()],
      'end' => [$this->contents(), ''],
      'backspace' => [$shortened, $this->after],
      'delete' => [$this->before, $remaining],
    };

    $this->isDefaultUntouched = FALSE;

    return FALSE;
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
    $block = $this->prompty->color('█', 'cyan');

    if ($this->contents() === '') {
      return $this->prompty->color($this->placeholder, 'gray') . $block;
    }

    $style = $this->isDefaultUntouched ? 'input_default' : 'white';

    // The buffer holds bytes as typed, and a paste can put a control
    // character among them.
    $before = $this->prompty->color($this->prompty->printable($this->before), $style);
    $after = $this->prompty->printable($this->after);

    if ($after === '') {
      return $before . $block;
    }

    $next = $this->prompty->firstCluster($after);
    $rest = $this->prompty->color(substr($after, strlen($next)), $style);
    /** @var array<string, string> $colors */
    $colors = $this->prompty::config()['colors'];

    return $before . ($colors['input_cursor'] === '' ? $block . $next : $this->prompty->color($next, 'input_cursor')) . $rest;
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
