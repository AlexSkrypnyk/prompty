<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for a line of text.
 *
 * @prompty-module text
 * @prompty-requires input
 */
trait PromptyTextTrait {

  /**
   * Renders a text input widget, returning the user's input string.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param string $default
   *   Pre-filled value seeded into the input buffer. The first printable key
   *   replaces it, and any other key leaves it in the buffer to edit. It is
   *   the answer when it is submitted unedited or no input is read.
   * @param string $placeholder
   *   Placeholder text shown when the input is empty. It is never the answer.
   * @param string $description
   *   Optional description rendered below the label.
   * @param string $help
   *   Optional help rendered below the input while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It is trimmed, and an
   *   empty result resolves to $default.
   * @param callable|null $transform
   *   Optional transform. Receives the answer string and returns the string
   *   the widget answers with.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with. Checked after $transform and before $validate.
   * @param callable|null $validate
   *   Optional validator. Receives the answer string and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return string|null
   *   The entered string, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When a discovered value, or the default answered without input, is
   *   blank while $required is set, or fails $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   */
  public static function text(
    string $label,
    string $default = '',
    string $placeholder = '',
    string $description = '',
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?string {
    $p = static::instance();

    return (new PromptyTextControl($p, $p->runtime, $label, $default, $placeholder, $description, $help, $discovered, $transform, $required, $validate, $ctx))->ask();
  }

}
