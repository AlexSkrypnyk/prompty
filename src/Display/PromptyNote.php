<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Renders a note, and checks its type.
 *
 * @prompty-internal
 */
class PromptyNote {

  /**
   * The types a note can have.
   *
   * Each type has a 'note_<type>' symbol and a 'note_<type>' colour.
   */
  public const array TYPES = ['info', 'success', 'warning', 'error'];

  /**
   * Wraps the message.
   */
  protected PromptyText $text;

  /**
   * Applies the configured colors and symbols.
   */
  protected PromptyStyle $style;

  /**
   * Draws the gutter and the first row.
   */
  protected PromptyLayout $layout;

  /**
   * Constructs a note.
   *
   * @param PromptyText $text
   *   Wraps the message.
   * @param PromptyStyle $style
   *   Applies the configured colors and symbols.
   * @param PromptyLayout $layout
   *   Draws the gutter and the first row.
   */
  public function __construct(PromptyText $text, PromptyStyle $style, PromptyLayout $layout) {
    $this->text = $text;
    $this->style = $style;
    $this->layout = $layout;
  }

  /**
   * Rejects a note type that has no symbol and colour.
   *
   * @param string $type
   *   The note type to check.
   *
   * @throws \InvalidArgumentException
   *   When the type is not one of TYPES.
   */
  public static function assertType(string $type): void {
    if (!in_array($type, static::TYPES, TRUE)) {
      throw new \InvalidArgumentException(sprintf('Note type "%s" is not valid. Use 1 of: %s.', $type, implode(', ', static::TYPES)));
    }
  }

  /**
   * Renders a note: its type's symbol, then the message in its type's colour.
   *
   * @param string $message
   *   The message. A newline starts another line, and SGR styling is kept.
   * @param string $type
   *   The note type, 1 of TYPES.
   * @param int $depth
   *   The nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows, closed with a blank one.
   */
  public function lines(string $message, string $type, int $depth = 0, array $open = []): array {
    $key = 'note_' . $type;
    $body = $this->layout->gutter($depth, $open);
    $text_lines = explode("\n", $message);

    $lines = $this->layout->label($this->style->styled(array_shift($text_lines), $key), $key, $key, $depth, $open);

    foreach ($text_lines as $text_line) {
      $lines = array_merge($lines, $this->text->wrapIndented($body, $this->style->styled($text_line, $key), $body));
    }

    $lines[] = $this->layout->blank($depth, $open);

    return $lines;
  }

}
