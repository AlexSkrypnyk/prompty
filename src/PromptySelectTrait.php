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
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    $plain_label = $label;

    // Validate before raw mode is entered, so a rejected call cannot leave
    // the terminal unrestored.
    $p->assertDeclaredOptions($label, $options);
    /** @var string $default */
    $default = $p->previousAnswer($ctx, $default, fn(mixed $answer): bool => is_string($answer) && array_key_exists($answer, $options));
    $default_key = $default === '' ? NULL : $p->assertOptionKey('Default', $label, $default, $options);
    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;
    $resolved_key = $resolved === NULL ? NULL : $p->assertOptionKey('Discovered', $label, $resolved, $options);
    $visible = $p->visibleOptions($label, $scroll, count($options));
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];

    if ($resolved_key === NULL && !$p->cfgIsInteractive) {
      $resolved_key = $default_key ?? $p->optionKeys($options)[0];
    }

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($resolved_key !== NULL) {
      $resolved_key = $p->transformString($plain_label, $transform, $resolved_key);
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $resolved_key, $results, fn(string $error): array => $p->renderFailed($label, $p->optionDisplay($resolved_key, $options), $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    $option_keys = $p->optionKeys($options);
    $option_labels = array_map($p->printable(...), array_values($options));
    $ordered_hints = array_map(fn(string $key) => $hints[$key] ?? '', $option_keys);

    if ($resolved_key !== NULL) {
      $open = $p->settleOpen($resolved_key, $open);
      $p->printLines($p->renderCompleted($label, $p->optionDisplay($resolved_key, $options), $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $resolved_key;
    }

    $render_active = function (int $focused, int $first, ?string $error) use ($p, $label, $option_labels, $description, $ordered_hints, $help, $visible, $depth, $open): array {
      $window = array_slice($option_labels, $first, $visible, TRUE);
      $rows = [];

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);

        foreach ($window as $index => $option) {
          $is_focused = $index === $focused;
          $radio = $p->color($p->cfgSymbols[$is_focused ? 'radio_on' : 'radio_off'], $is_focused ? 'green' : 'dim');
          $text = $is_focused ? $option : $p->color($option, 'dim');

          $rows = array_merge($rows, $p->wrap($p->bar() . $p->pointer($is_focused) . $radio . ' ', $text, $p->bar() . $p->pad($p->pointer(FALSE) . $radio . ' ')));

          if ($is_focused && ($ordered_hints[$index] ?? '') !== '') {
            $rows = array_merge($rows, $p->renderHint($ordered_hints[$index]));
          }
        }

        $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($option_labels)));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('select'));
        $lines[] = $p->bar();

        return $lines;
      }

      $body_prefix = $p->bodyPrefix($depth, $open);

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);

      foreach ($window as $index => $option) {
        $is_focused = $index === $focused;
        $radio = $p->color($p->cfgSymbols[$is_focused ? 'radio_on' : 'radio_off'], $is_focused ? 'green' : 'dim');
        $text = $is_focused ? $option : $p->color($option, 'dim');

        $rows = array_merge($rows, $p->wrap($p->bar() . $body_prefix . $p->pointer($is_focused) . $radio . ' ', $text, $p->bar() . $body_prefix . $p->pad($p->pointer(FALSE) . $radio . ' ')));

        if ($is_focused && ($ordered_hints[$index] ?? '') !== '') {
          $rows = array_merge($rows, $p->renderHint($ordered_hints[$index], $depth, $open));
        }
      }

      $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($option_labels), $depth, $open));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('select', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $focused = 0;

    if ($default_key !== NULL) {
      // The default was checked against the same keys, so it is always found.
      $focused = (int) array_search($default_key, $option_keys, TRUE);
    }

    $error = NULL;
    $first = $p->scrollWindow(0, $focused, $visible);
    $line_count = $p->printLines($render_active($focused, $first, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, $option_labels[$focused], $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $selected_key = $p->transformString($plain_label, $transform, $option_keys[$focused]);
        $error = $p->validateAnswer($plain_label, $required, $validate, $selected_key, $results);

        if ($error === NULL) {
          $p->recordInput($option_keys[$focused]);
          $open = $p->settleOpen($selected_key, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $p->optionDisplay($selected_key, $options), $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $selected_key;
        }

        $line_count = $p->redraw($line_count, $render_active($focused, $first, $error));

        continue;
      }

      $previous = $focused;

      if ($key === 'up' || $key === 'left') {
        $focused = ($focused - 1 + count($option_labels)) % count($option_labels);
      }
      elseif ($key === 'down' || $key === 'right') {
        $focused = ($focused + 1) % count($option_labels);
      }

      if ($focused !== $previous) {
        $error = NULL;
      }

      $first = $p->scrollWindow($first, $focused, $visible);
      $line_count = $p->redraw($line_count, $render_active($focused, $first, $error));
    }
  }

  /**
   * Rejects a widget declared without options.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty.
   */
  protected function assertDeclaredOptions(string $label, array $options): void {
    if ($options === []) {
      throw new \InvalidArgumentException($this->printable(sprintf('No options declared for "%s". Provide at least one option.', $label)));
    }
  }

  /**
   * Validates a supplied value against a widget's declared options.
   *
   * @param string $parameter
   *   The parameter that supplied the value, capitalized, opening the error
   *   message: 'Discovered' or 'Default'.
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param mixed $value
   *   The supplied value.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return string
   *   The supplied value as a trimmed option key.
   *
   * @throws \InvalidArgumentException
   *   When the value is not a key of $options.
   */
  protected function assertOptionKey(string $parameter, string $label, mixed $value, array $options): string {
    $key = is_scalar($value) ? trim((string) $value) : get_debug_type($value);

    if (!array_key_exists($key, $options)) {
      $available = $options === [] ? 'none' : implode(', ', $this->optionKeys($options));

      throw new \InvalidArgumentException($this->printable(sprintf('%s value "%s" for "%s" is not a valid option. Available options: %s.', $parameter, $key, $label, $available)));
    }

    return $key;
  }

  /**
   * Lists a widget's option keys as strings.
   *
   * PHP casts a canonical decimal-integer string array key to an int, so
   * array_keys() over options such as ['10' => 'Table 10'] yields ints.
   *
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return list<string>
   *   The option keys in declaration order.
   */
  protected function optionKeys(array $options): array {
    return array_map(strval(...), array_keys($options));
  }

  /**
   * Returns the text the completed line shows for a single answer key.
   *
   * @param string $key
   *   The answer key.
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   *
   * @return string
   *   The option label for a key of $options, or the key itself.
   */
  protected function optionDisplay(string $key, array $options): string {
    return array_key_exists($key, $options) ? $options[$key] : $key;
  }

  /**
   * Resolves how many of a widget's options are drawn at once.
   *
   * @param string $label
   *   The widget label, used to identify the widget in the error message.
   * @param int|null $scroll
   *   The widget's scroll size, or NULL to use the configured one.
   * @param int $count
   *   The number of declared options.
   *
   * @return int
   *   The number of options to draw, at most $count.
   *
   * @throws \InvalidArgumentException
   *   When the scroll size is negative.
   */
  protected function visibleOptions(string $label, ?int $scroll, int $count): int {
    $scroll ??= $this->cfgScroll;
    $this->assertScroll($scroll, $label);

    return $scroll === 0 ? $count : min($scroll, $count);
  }

  /**
   * Moves a window of options so that it contains the focused option.
   *
   * @param int $first
   *   Index of the first option in the window.
   * @param int $focused
   *   Index of the focused option.
   * @param int $visible
   *   The number of options in the window.
   *
   * @return int
   *   Index of the first option in the moved window. It changes only when the
   *   focused option is outside the window.
   */
  protected function scrollWindow(int $first, int $focused, int $visible): int {
    if ($focused < $first) {
      return $focused;
    }

    if ($focused >= $first + $visible) {
      return $focused - $visible + 1;
    }

    return $first;
  }

  /**
   * Returns the pointer gutter shown before an option's indicator.
   *
   * Marks the focused row independently of the selection state, so it stays
   * distinguishable even when it is already checked.
   *
   * @param bool $is_focused
   *   Whether this option is the focused one.
   *
   * @return string
   *   The styled pointer when focused, or equal-width padding when not,
   *   followed by a separating space.
   */
  protected function pointer(bool $is_focused): string {
    return ($is_focused ? $this->color($this->cfgSymbols['pointer'], 'cyan') : ' ') . ' ';
  }

  /**
   * Frames a window of option rows with the count hidden on each side.
   *
   * Both indicator rows are drawn while the list is windowed, blank on a side
   * with nothing hidden, so the widget keeps its height as the window moves.
   *
   * @param array<int, string> $rows
   *   The rendered rows of the options in the window, hints included.
   * @param int $first
   *   Index of the first option in the window.
   * @param int $visible
   *   The number of options in the window.
   * @param int $count
   *   The number of declared options.
   * @param int $depth
   *   The current nesting depth.
   * @param array<int, bool> $open
   *   Tracks which depth levels have continuing siblings.
   *
   * @return array<int, string>
   *   The rows between the indicators, or the rows alone when every option is
   *   in the window.
   */
  protected function renderScrollWindow(array $rows, int $first, int $visible, int $count, int $depth = 0, array $open = []): array {
    if ($visible >= $count) {
      return $rows;
    }

    $prefix = $this->bar() . ($depth > 0 ? $this->bodyPrefix($depth, $open) : '');
    $indicator = fn(string $symbol, int $hidden): string => $hidden > 0
      ? $prefix . $this->pointer(FALSE) . $this->color($this->cfgSymbols[$symbol] . ' ' . $hidden . ' ' . $this->label('more'), 'dim')
      : $prefix;

    return [
      $indicator('scroll_up', $first),
      ...$rows,
      $indicator('scroll_down', $count - $first - $visible),
    ];
  }

}
