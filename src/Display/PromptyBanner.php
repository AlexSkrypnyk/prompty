<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Renders the intro and the outro, which open and close the tree.
 *
 * @prompty-internal
 */
class PromptyBanner {

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Makes the message printable and wraps it.
   */
  protected PromptyText $text;

  /**
   * Applies the configured colors and symbols.
   */
  protected PromptyStyle $style;

  /**
   * Draws the gutter.
   */
  protected PromptyLayout $layout;

  /**
   * Constructs a banner.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param PromptyText $text
   *   Makes the message printable and wraps it.
   * @param PromptyStyle $style
   *   Applies the configured colors and symbols.
   * @param PromptyLayout $layout
   *   Draws the gutter.
   */
  public function __construct(PromptySettings $settings, PromptyText $text, PromptyStyle $style, PromptyLayout $layout) {
    $this->settings = $settings;
    $this->text = $text;
    $this->style = $style;
    $this->layout = $layout;
  }

  /**
   * Renders the intro.
   *
   * @param string $message
   *   The message.
   *
   * @return array<int, string>
   *   The rows: an empty one, the message and a bar.
   */
  public function opening(string $message): array {
    $message = $this->text->printable($message);
    $gutter = $this->style->mark('intro', 'gray') . $this->settings->current()->spacing['indent'];

    return [
      '',
      ...$this->text->wrap($gutter, $this->style->color($message, 'bold'), $this->layout->gutter(0, [])),
      $this->layout->bar(),
    ];
  }

  /**
   * Renders the outro.
   *
   * @param string $message
   *   The message.
   * @param bool $is_first
   *   Whether nothing has been drawn above the outro in the flow. A drawn
   *   entry ends with a bar line, so the outro draws its own only when first.
   * @param string $color
   *   The color of the message.
   *
   * @return array<int, string>
   *   The rows: the bar when $is_first is TRUE, the message and an empty one.
   */
  public function closing(string $message, bool $is_first = TRUE, string $color = 'green'): array {
    $message = $this->text->printable($message);
    $gutter = $this->style->mark('outro', 'gray') . $this->settings->current()->spacing['indent'];

    // The outro ends the tree, so its continuation rows draw no bar.
    return [
      ...($is_first ? [$this->layout->bar()] : []),
      ...$this->text->wrap($gutter, $this->style->color($message, $color), $this->text->pad($gutter)),
      '',
    ];
  }

}
