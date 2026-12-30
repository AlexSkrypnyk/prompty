<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for text, and suggests the options that match it.
 *
 * @prompty-module suggest
 * @prompty-requires input select
 */
trait PromptySuggestTrait {

  /**
   * Renders a text input that suggests matching options as the user types.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure that receives the typed text and returns
   *   the suggestions for it. A list is filtered to the entries that contain
   *   the typed text, ignoring case; its keys are ignored. A closure's return
   *   value is drawn as given: a value that is not an array suggests nothing,
   *   and entries that are not scalar are skipped. A list must not be empty.
   * @param string $default
   *   Pre-filled value seeded into the input buffer. The first printable key
   *   replaces it, and any other key leaves it in the buffer to edit. It is
   *   the answer when it is submitted unedited or no input is read.
   * @param string $placeholder
   *   Placeholder text shown when the input is empty. It is never the answer.
   * @param string $description
   *   Optional description rendered below the label.
   * @param int|null $scroll
   *   Suggestions drawn at once; the window shifts to keep the focused one in
   *   view. 0 draws every suggestion, and NULL uses the configured value.
   * @param string $help
   *   Optional help rendered below the suggestions while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It is trimmed, and an
   *   empty result resolves to $default. It need not be one of the
   *   suggestions.
   * @param callable|null $transform
   *   Optional transform. Receives the answer string and returns the string
   *   the widget answers with.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with.
   * @param callable|null $validate
   *   Optional validator. Receives the answer string and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return string|null
   *   The focused suggestion, or the typed text when no suggestion is focused,
   *   or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is an empty list, $scroll is negative, or the answer
   *   resolved without input is blank while $required is set or fails
   *   $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   */
  public static function suggest(
    string $label,
    array|\Closure $options = [],
    string $default = '',
    string $placeholder = '',
    string $description = '',
    ?int $scroll = NULL,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?string {
    $p = static::instance();

    return (new PromptySuggestControl($p, $p->runtime, $label, $options, $default, $placeholder, $description, $scroll, $help, $discovered, $transform, $required, $validate, $ctx))->ask();
  }

}
