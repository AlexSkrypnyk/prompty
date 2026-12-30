<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for any number of options, and orders the answer.
 *
 * @prompty-module multiselect
 * @prompty-requires input select
 */
trait PromptyMultiselectTrait {

  /**
   * Renders a multi-select widget, returning an array of chosen option keys.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string> $options
   *   Map of option key to display label. Must not be empty.
   * @param list<int|string> $default
   *   Option keys pre-checked when the widget is rendered interactively, and
   *   the answer when it is not. Every entry must be a key of $options; an
   *   empty list pre-checks nothing.
   * @param string $description
   *   Optional description rendered below the label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint text.
   * @param int|null $scroll
   *   Options drawn at once; the window shifts to keep the focused option in
   *   view, and opens on the first pre-checked option. 0 draws every option,
   *   and NULL uses the configured value.
   * @param string|\Closure $order
   *   The order of the answered keys. 'options' follows $options. 'default'
   *   puts the keys of $default first, in $default order, then the rest in
   *   option order. 'selection' follows the order the keys were checked, with
   *   $default checked first; a discovered value keeps the order it gives.
   *   A closure is a comparator, as for usort(): it receives 2 option keys
   *   and returns an int. Keys it ranks equal keep the 'selection' order.
   * @param string $help
   *   Optional help rendered below the options while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. Every entry must be a
   *   key of $options. A blank value selects nothing.
   * @param callable|null $transform
   *   Optional transform. Receives the list of selected option keys and
   *   returns the list of strings the widget answers with. The completed line
   *   shows the option label for each key of $options, and the string itself
   *   for any other entry.
   * @param bool|string $required
   *   TRUE to reject an empty selection with the 'required' label, or the
   *   message to reject it with. Checked after $transform and before
   *   $validate.
   * @param callable|null $validate
   *   Optional validator. Receives the list of selected option keys and the
   *   flow results collected so far, and returns NULL when the answer is valid
   *   or an error message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return list<string>|null
   *   The selected option keys, deduplicated and in $order, or NULL when the
   *   widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty, a default or discovered entry is not a key of
   *   $options, $scroll is negative, $order is not a known order, or the
   *   answer resolved without input is empty while $required is set, or fails
   *   $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a list of strings, an
   *   $order closure returns anything other than an int, or $validate returns
   *   neither NULL nor a string.
   */
  public static function multiselect(
    string $label,
    array $options = [],
    array $default = [],
    string $description = '',
    array $hints = [],
    ?int $scroll = NULL,
    string|\Closure $order = 'options',
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?array {
    $p = static::instance();

    return (new PromptyMultiselectControl($p, $p->runtime, $label, $options, $default, $description, $hints, $scroll, $order, $help, $discovered, $transform, $required, $validate, $ctx))->ask();
  }

}
