<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Holds typed text that is drawn as a mask.
 *
 * @prompty-module password
 * @prompty-requires input
 * @prompty-internal
 */
class PromptyMaskedBuffer extends PromptyInputBuffer {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function drawn(#[\SensitiveParameter] string $text): string {
    // A UTF-8 character arrives 1 byte at a time, so only the bytes that start
    // a character count.
    return str_repeat($this->style->symbol('mask'), (int) preg_match_all('/[^\x80-\xBF]/', $this->text->printable($text)));
  }

}
