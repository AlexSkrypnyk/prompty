<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for 1 option.
 *
 * Holds the option checks and the scrolling every option list draws with.
 *
 * @prompty-module select
 * @prompty-requires input
 */
trait PromptySelectTrait {

  /**
   * Renders a single-select widget, returning the chosen option key.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string> $options
   *   Map of option key to display label. Must not be empty.
   * @param string $default
   *   Option key to focus initially. An empty string focuses the first option;
   *   anything else must be a key of $options.
   * @param string $description
   *   Optional description rendered below the label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint text.
   * @param int|null $scroll
   *   Options drawn at once; the window shifts to keep the focused option in
   *   view. 0 draws every option, and NULL uses the configured value.
   * @param string $help
   *   Optional help rendered below the options while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. Must be a key of
   *   $options. A blank value is rejected: a single choice has no answer that
   *   means "nothing chosen".
   * @param callable|null $transform
   *   Optional transform. Receives the selected option key and returns the
   *   string the widget answers with. The completed line shows the option
   *   label for a key of $options, and the string itself for any other value.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with. Checked after $transform and before $validate. A
   *   selected key is never blank, so only a transformed answer can fail.
   * @param callable|null $validate
   *   Optional validator. Receives the selected option key and the flow
   *   results collected so far, and returns NULL when the answer is valid or
   *   an error message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return string|null
   *   The selected option key, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty, a default or discovered value is not a key of
   *   $options, $scroll is negative, or the answer resolved without input is
   *   blank while $required is set, or fails $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   */
  public static function select(
    string $label,
    array $options = [],
    string $default = '',
    string $description = '',
    array $hints = [],
    ?int $scroll = NULL,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?string {
    $p = static::instance();

    return (new PromptySelectControl($p, $p->runtime, $label, $options, $default, $description, $hints, $scroll, $help, $discovered, $transform, $required, $validate, $ctx))->ask();
  }

}
