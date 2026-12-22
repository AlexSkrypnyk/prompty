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
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    $plain_label = $label;

    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;

    // An environment variable holds 1 string, so several answers arrive
    // comma-separated, and a scalar from either source is split the same way.
    // A list is taken as given, so it can select an option key with a comma.
    if (is_scalar($resolved)) {
      $resolved = explode(',', (string) $resolved);
    }

    // Validate before raw mode is entered, so a rejected call cannot leave
    // the terminal unrestored.
    $p->assertDeclaredOptions($label, $options);
    /** @var list<int|string> $default */
    $default = $p->previousAnswer($ctx, $default, fn(mixed $answer): bool => is_array($answer) && array_is_list($answer) && $answer === array_values(array_filter($answer, fn(mixed $key): bool => is_string($key) && array_key_exists($key, $options))));
    $default_keys = $p->assertOptionKeys('Default', $label, $default, $options);
    $resolved_keys = $resolved === NULL ? NULL : $p->assertOptionKeys('Discovered', $label, $resolved, $options);
    $visible = $p->visibleOptions($label, $scroll, count($options));
    $p->assertOrder($order, $label);
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];

    if ($resolved_keys === NULL && !$p->cfgIsInteractive) {
      $resolved_keys = $default_keys;
    }

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($resolved_keys !== NULL) {
      $resolved_keys = $p->orderKeys($plain_label, $resolved_keys, $order, $options, $default_keys);
      $resolved_keys = $p->transformKeys($plain_label, $transform, $resolved_keys);
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $resolved_keys, $results, fn(string $error): array => $p->renderFailed($label, $p->optionsDisplay($resolved_keys, $options), $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    $option_keys = $p->optionKeys($options);
    $option_labels = array_map($p->printable(...), array_values($options));
    $ordered_hints = array_map(fn(string $key) => $hints[$key] ?? '', $option_keys);

    if ($resolved_keys !== NULL) {
      $open = $p->settleOpen($resolved_keys, $open);
      $p->printLines($p->renderCompleted($label, $p->optionsDisplay($resolved_keys, $options), $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $resolved_keys;
    }

    $render_active = function (int $focused, array $checked, int $first, ?string $error) use ($p, $label, $option_labels, $description, $ordered_hints, $help, $visible, $depth, $open): array {
      $window = array_slice($option_labels, $first, $visible, TRUE);
      $rows = [];

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);

        foreach ($window as $index => $option) {
          $is_checked = $checked[$index] ?? FALSE;
          $is_focused = $index === $focused;
          $check = $p->color($p->cfgSymbols[$is_checked ? 'check_on' : 'check_off'], $is_focused || $is_checked ? 'green' : 'dim');
          $text = $is_focused || $is_checked ? $option : $p->color($option, 'dim');

          $rows = array_merge($rows, $p->wrap($p->bar() . $p->pointer($is_focused) . $check . ' ', $text, $p->bar() . $p->pad($p->pointer(FALSE) . $check . ' ')));

          if ($is_focused && ($ordered_hints[$index] ?? '') !== '') {
            $rows = array_merge($rows, $p->renderHint($ordered_hints[$index]));
          }
        }

        $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($option_labels)));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('multiselect'));
        $lines[] = $p->bar();

        return $lines;
      }

      $body_prefix = $p->bodyPrefix($depth, $open);

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);

      foreach ($window as $index => $option) {
        $is_checked = $checked[$index] ?? FALSE;
        $is_focused = $index === $focused;
        $check = $p->color($p->cfgSymbols[$is_checked ? 'check_on' : 'check_off'], $is_focused || $is_checked ? 'green' : 'dim');
        $text = $is_focused || $is_checked ? $option : $p->color($option, 'dim');

        $rows = array_merge($rows, $p->wrap($p->bar() . $body_prefix . $p->pointer($is_focused) . $check . ' ', $text, $p->bar() . $body_prefix . $p->pad($p->pointer(FALSE) . $check . ' ')));

        if ($is_focused && ($ordered_hints[$index] ?? '') !== '') {
          $rows = array_merge($rows, $p->renderHint($ordered_hints[$index], $depth, $open));
        }
      }

      $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($option_labels), $depth, $open));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('multiselect', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $focused = 0;

    // A window that opened at the top could hide every pre-checked option, so
    // it opens on the first one. A list drawn in full keeps focus at the top.
    if ($visible < count($option_keys) && $default_keys !== []) {
      $focused = (int) array_search($p->orderKeys($plain_label, $default_keys, 'options', $options, [])[0], $option_keys, TRUE);
    }

    $checked = array_map(fn(string $key): bool => in_array($key, $default_keys, TRUE), $option_keys);
    // Checked keys in the order they were checked, with the default first.
    $selection = $default_keys;
    $error = NULL;
    $first = $p->scrollWindow(0, $focused, $visible);
    $line_count = $p->printLines($render_active($focused, $checked, $first, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, '', $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $ordered_keys = $p->orderKeys($plain_label, $selection, $order, $options, $default_keys);
        $selected_keys = $p->transformKeys($plain_label, $transform, $ordered_keys);
        $error = $p->validateAnswer($plain_label, $required, $validate, $selected_keys, $results);

        if ($error === NULL) {
          $p->recordInput($ordered_keys);
          $open = $p->settleOpen($selected_keys, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $p->optionsDisplay($selected_keys, $options), $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $selected_keys;
        }

        $line_count = $p->redraw($line_count, $render_active($focused, $checked, $first, $error));

        continue;
      }

      $previous = $checked;

      if ($key === 'space') {
        $checked[$focused] = !$checked[$focused];
        $selection = array_values(array_diff($selection, [$option_keys[$focused]]));

        if ($checked[$focused]) {
          $selection[] = $option_keys[$focused];
        }
      }
      elseif ($key === 'up' || $key === 'left') {
        $focused = ($focused - 1 + count($option_labels)) % count($option_labels);
      }
      elseif ($key === 'down' || $key === 'right') {
        $focused = ($focused + 1) % count($option_labels);
      }

      if ($checked !== $previous) {
        $error = NULL;
      }

      $first = $p->scrollWindow($first, $focused, $visible);
      $line_count = $p->redraw($line_count, $render_active($focused, $checked, $first, $error));
    }
  }

  /**
   * Validates supplied multiselect values against the declared options.
   *
   * Entries that are empty after trimming are dropped, so an empty value and a
   * trailing comma both mean "nothing selected". Surviving entries are checked
   * for membership and returned in the order given, each at its first
   * position.
   *
   * @param string $parameter
   *   The parameter that supplied the value, capitalized, opening the error
   *   message: 'Discovered' or 'Default'.
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param mixed $value
   *   The supplied value: a list of option keys, or a single option key.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return list<string>
   *   The selected option keys, deduplicated and in the order given.
   *
   * @throws \InvalidArgumentException
   *   When any entry is not a key of $options.
   */
  protected function assertOptionKeys(string $parameter, string $label, mixed $value, array $options): array {
    $entries = is_array($value) ? $value : [$value];
    $selected = [];

    foreach ($entries as $entry) {
      if (is_scalar($entry) && trim((string) $entry) === '') {
        continue;
      }

      $selected[] = $this->assertOptionKey($parameter, $label, $entry, $options);
    }

    return array_values(array_unique($selected));
  }

  /**
   * Rejects a multiselect answer order that is not known.
   *
   * @param string|\Closure $order
   *   The order to check. A closure is always accepted.
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   *
   * @throws \InvalidArgumentException
   *   When $order is a string other than 'options', 'default' or 'selection'.
   */
  protected function assertOrder(string|\Closure $order, string $label): void {
    if (is_string($order) && !in_array($order, ['options', 'default', 'selection'], TRUE)) {
      throw new \InvalidArgumentException($this->printable(sprintf('Order "%s" for "%s" is not valid. Use "options", "default" or "selection".', $order, $label)));
    }
  }

  /**
   * Arranges selected multiselect keys in an answer order.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param list<string> $keys
   *   The selected option keys, in the order they were selected.
   * @param string|\Closure $order
   *   One of 'options', 'default' or 'selection', or a comparator closure.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   * @param list<string> $default_keys
   *   The default option keys, in default order.
   *
   * @return list<string>
   *   The selected keys in $order.
   *
   * @throws \UnexpectedValueException
   *   When a comparator returns anything other than an int.
   */
  protected function orderKeys(string $label, array $keys, string|\Closure $order, array $options, array $default_keys): array {
    if ($order instanceof \Closure) {
      // usort() is stable, so keys the comparator ranks equal keep the order
      // they were selected in.
      usort($keys, function (string $a, string $b) use ($label, $order): int {
        $result = $order($a, $b);

        if (!is_int($result)) {
          $this->teardownTty();

          throw new \UnexpectedValueException($this->printable(sprintf('Order for "%s" returned %s. An order closure compares 2 option keys and returns an int, as for usort().', $label, get_debug_type($result))));
        }

        return $result;
      });

      return $keys;
    }

    $in_options = array_values(array_filter($this->optionKeys($options), fn(string $key): bool => in_array($key, $keys, TRUE)));

    return match ($order) {
      'selection' => $keys,
      'default' => [
        ...array_values(array_filter($default_keys, fn(string $key): bool => in_array($key, $keys, TRUE))),
        ...array_values(array_filter($in_options, fn(string $key): bool => !in_array($key, $default_keys, TRUE))),
      ],
      default => $in_options,
    };
  }

  /**
   * Returns the text the completed line shows for a list of answer keys.
   *
   * @param list<string> $keys
   *   The answer keys.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return string
   *   The comma-separated labels, or the 'none' label for an empty list.
   */
  protected function optionsDisplay(array $keys, array $options): string {
    if ($keys === []) {
      return $this->label('none');
    }

    return implode(', ', array_map(fn(string $key): string => $this->optionDisplay($key, $options), $keys));
  }

}
