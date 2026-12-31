<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Renders content in a box.
 *
 * @prompty-module table-box
 * @prompty-internal
 */
class PromptyBox extends PromptyFrame {

  /**
   * Renders a box.
   *
   * @param string $content
   *   The text in the box.
   * @param string $title
   *   The title, or '' for none.
   *
   * @return list<string>
   *   The lines, closed with a bar.
   */
  public function lines(string $content, string $title): array {
    if ($this->settings->current()->isPlain) {
      $title_lines = $title === '' ? [] : $this->layout->body($title, '', 0, []);

      return [...$title_lines, ...$this->layout->body($content, '', 0, []), ''];
    }

    $width = max(1, min($this->availableWidth(1), max($this->contentWidth($content, ''), $this->contentWidth($title, 'bold'))));

    $lines = [$this->rule([$width], FALSE, FALSE, 'top')];

    if ($title !== '') {
      $title_lines = $this->contentLines($title, 'bold', $width);
      $underline = max(0, ...array_map($this->text->displayWidth(...), $title_lines));

      $lines = array_merge($lines, $this->rowLines([$title], [$width], 'bold'));
      $lines[] = $this->bordered([$this->style->color(str_repeat($this->style->symbol('box_horizontal'), $underline), 'gray')], [$width]);
    }

    return [
      ...$lines,
      ...$this->rowLines([$content], [$width], ''),
      $this->rule([$width], FALSE, FALSE, 'bottom'),
      $this->layout->bar(),
    ];
  }

}
