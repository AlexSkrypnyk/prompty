<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for an answer with a list of options.
 *
 * Holds the option checks, the focus and the scrolling of the list.
 *
 * @template T of string|list<string>
 *
 * @prompty-module select
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<T>
 */
abstract class PromptyOptionsControl extends PromptyControl {

  /**
   * Map of option key to display label.
   *
   * @var array<int|string, string>
   */
  protected array $options = [];

  /**
   * The option keys as strings, or NULL until optionKeys() lists them.
   *
   * @var list<string>|null
   */
  protected ?array $keys = NULL;

  /**
   * The index of each option by its key, or NULL until optionIndex() needs it.
   *
   * @var array<int|string, int>|null
   */
  protected ?array $indexes = NULL;

  /**
   * The option labels as drawn, in order.
   *
   * @var list<string>
   */
  protected array $optionLabels = [];

  /**
   * The heading of each option as drawn, or '' for none, in order.
   *
   * @var list<string>
   */
  protected array $headings = [];

  /**
   * The number of the group of each option, or 0 for none, in order.
   *
   * @var list<int>
   */
  protected array $groups = [];

  /**
   * The hint of each option, or '' for none, in order.
   *
   * @var list<string>
   */
  protected array $hints = [];

  /**
   * The text after the label of each disabled option, keyed by its index.
   *
   * It is the reason in parentheses, or '' for a blank reason.
   *
   * @var array<int, string>
   */
  protected array $disabled = [];

  /**
   * The options drawn at once, or 0 for every one.
   */
  protected int $scroll = 0;

  /**
   * The index of the focused option, or NULL when none has focus.
   */
  protected ?int $focused = NULL;

  /**
   * The index of the first option drawn.
   */
  protected int $first = 0;

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    $count = count($this->optionLabels);
    $visible = $this->visibleCount();
    $prefix = $this->prefix();
    $rows = [];

    foreach (array_slice($this->optionLabels, $this->first, $visible, TRUE) as $index => $label) {
      array_push($rows, ...$this->headingLines($index, $index === $this->first));

      $marker = isset($this->disabled[$index]) ? $this->style->mark('disabled', 'dim') . ' ' : $this->marker($index);
      $text = $this->isHighlighted($index) ? $label : $this->style->color($label . ($this->disabled[$index] ?? ''), 'dim');
      $gutter = $prefix . $this->pointer($index === $this->focused) . $marker;
      $continuation = $prefix . $this->text->pad($this->pointer(FALSE) . $marker);
      array_push($rows, ...$this->text->wrap($gutter, $text, $continuation));

      if ($index === $this->focused && ($this->hints[$index] ?? '') !== '') {
        array_push($rows, ...$this->runtime->layout->hint($this->hints[$index], $this->depth, $this->open));
      }
    }

    if ($visible >= $count) {
      return $rows;
    }

    // Both rows are drawn while the list is windowed, blank on a side with
    // nothing hidden, and blank rows take the place of headings outside the
    // window, so the control keeps its height as the window moves.
    return [
      $this->hiddenLine('scroll_up', $this->first),
      ...$rows,
      ...array_fill(0, $this->headingPadding(), $prefix),
      $this->hiddenLine('scroll_down', $count - $this->first - $visible),
    ];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendKeys(): array {
    return [$this->legendKey('move', 'vertical'), ...parent::legendKeys()];
  }

  /**
   * Returns the mark drawn before an option, with the space after it.
   *
   * @param int $index
   *   The index of the option.
   *
   * @return string
   *   '', since an option has no mark by default.
   */
  protected function marker(int $index): string {
    return '';
  }

  /**
   * Checks whether an option is drawn bright.
   *
   * @param int $index
   *   The index of the option.
   *
   * @return bool
   *   TRUE for the focused option.
   */
  protected function isHighlighted(int $index): bool {
    return $index === $this->focused;
  }

  /**
   * Returns the pointer gutter shown before an option's mark.
   *
   * Marks the focused row independently of the selection state, so it stays
   * distinguishable even when it is already checked.
   *
   * @param bool $is_focused
   *   Whether the option has focus.
   *
   * @return string
   *   The styled pointer when focused, or equal-width padding when not,
   *   followed by a separating space.
   */
  protected function pointer(bool $is_focused): string {
    return ($is_focused ? $this->style->mark('pointer', 'cyan') : ' ') . ' ';
  }

  /**
   * Renders the row that counts the options hidden on 1 side.
   *
   * @param string $symbol
   *   The name of the arrow symbol.
   * @param int $hidden
   *   The number of hidden options.
   *
   * @return string
   *   The row, blank when nothing is hidden.
   */
  protected function hiddenLine(string $symbol, int $hidden): string {
    return $this->prefix() . ($hidden > 0 ? $this->pointer(FALSE) . $this->style->more($symbol, $hidden) : '');
  }

  /**
   * Renders the heading above an option.
   *
   * The first option of a window repeats the heading of its group. An option
   * outside a group has a blank row above it when it follows a group.
   *
   * @param int $index
   *   The index of the option.
   * @param bool $is_first
   *   Whether the option is the first one in the window.
   *
   * @return list<string>
   *   The rows, or an empty list when the option has none above it.
   */
  protected function headingLines(int $index, bool $is_first): array {
    if (($this->groups[$index] ?? 0) === ($is_first ? 0 : $this->groups[$index - 1] ?? 0)) {
      return [];
    }

    $prefix = $this->prefix();
    $gutter = $prefix . $this->pointer(FALSE);

    return $this->headings[$index] === '' ? [$prefix] : $this->text->wrap($gutter, $this->style->color($this->headings[$index], 'bold'), $gutter);
  }

  /**
   * Counts the rows that the headings of the window leave unused.
   *
   * @return int
   *   The difference to the window whose headings take the most rows.
   */
  protected function headingPadding(): int {
    $offset = $this->visibleCount() - 1;
    $tops = [];
    $sums = [];

    foreach (array_keys($this->optionLabels) as $index) {
      $rows = count($this->headingLines($index, FALSE));
      $sums[] = ($sums[$index - 1] ?? 0) + $rows;
      // An option without a heading of its own repeats the one before it.
      $tops[] = ($this->groups[$index] ?? 0) === 0 ? 0 : ($rows ?: $tops[$index - 1]);
    }

    $totals = array_map(static fn(int $first): int => $tops[$first] + $sums[$first + $offset] - $sums[$first], range(0, count($tops) - $offset - 1));

    return max($totals) - $totals[$this->first];
  }

  /**
   * Returns how many options are drawn at once.
   */
  protected function visibleCount(): int {
    $count = count($this->optionLabels);

    return $this->scroll === 0 ? $count : min($this->scroll, $count);
  }

  /**
   * Moves the window of options so that it contains the focused one.
   *
   * The window moves only when the focused option, or a disabled one beside it,
   * is outside it. Disabled options take no focus, so those at the ends of the
   * list would otherwise stay hidden.
   */
  protected function scrollToFocus(): void {
    $focused = (int) $this->focused;
    $start = $focused;
    $end = $focused;

    while (isset($this->disabled[$start - 1])) {
      $start--;
    }

    while (isset($this->disabled[$end + 1])) {
      $end++;
    }

    $offset = $this->visibleCount() - 1;
    $this->first = max(min($this->first, $start), $end - $offset);
    // The disabled options can take more rows than the window has.
    $this->first = max(min($this->first, $focused), $focused - $offset);
  }

  /**
   * Moves the focus to another enabled option.
   *
   * The arrow keys go around the ends of the list, and the other keys stop at
   * them.
   *
   * @param string $key
   *   A key name returned by readKey(). A key that does not move the focus does
   *   nothing.
   *
   * @return bool
   *   TRUE when the focus moved to another option.
   */
  protected function moveFocus(string $key): bool {
    $step = match ($key) {
      'up', 'left' => -1,
      'down', 'right' => 1,
      default => 0,
    };

    $previous = $this->focused;
    $count = count($this->optionLabels);
    $this->focused = $this->jumpTarget($key) ?? $previous;

    do {
      $this->focused = ((int) $this->focused + $step + $count) % $count;
    } while (isset($this->disabled[$this->focused]));

    $this->scrollToFocus();

    return $this->focused !== $previous;
  }

  /**
   * Finds the option that a key jumps to.
   *
   * A page is the number of options drawn at once. A page that ends on a
   * disabled option extends to the next enabled one. Past the last enabled
   * option on that side, the jump ends there.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return int|null
   *   The index of an enabled option, or NULL when the key does not jump or
   *   the list has no enabled option.
   */
  protected function jumpTarget(string $key): ?int {
    $enabled = array_keys(array_diff_key($this->optionLabels, $this->disabled));

    if ($enabled === []) {
      return NULL;
    }

    // With no option focused, a page down starts above the first one.
    $focused = $this->focused ?? -1;
    $page = $this->visibleCount();

    return match ($key) {
      'home' => min($enabled),
      'end' => max($enabled),
      'page-up' => max(array_filter($enabled, static fn(int $index): bool => $index <= $focused - $page) ?: [min($enabled)]),
      'page-down' => min(array_filter($enabled, static fn(int $index): bool => $index >= $focused + $page) ?: [max($enabled)]),
      default => NULL,
    };
  }

  /**
   * Takes the options and their hints.
   *
   * @param array<int|string, string|array<int|string, string>> $options
   *   Map of option key to display label, or of heading to such a map.
   * @param array<int|string, string> $hints
   *   Map of option key to hint.
   *
   * @throws \InvalidArgumentException
   *   When $options or a group is empty, or a key is declared twice.
   */
  protected function setOptions(array $options, array $hints): void {
    $this->assertDeclaredOptions($options);
    $group = 0;

    foreach ($options as $key => $entry) {
      $is_group = is_array($entry);
      $heading = $is_group ? $this->text->printable((string) $key) : '';

      if ($entry === []) {
        throw new \InvalidArgumentException($this->text->printable(sprintf('Group "%s" for "%s" has no options. Provide at least one option in each group.', $key, $this->label)));
      }

      $group += (int) $is_group;

      foreach ($is_group ? $entry : [$key => $entry] as $option => $label) {
        if (isset($this->options[$option])) {
          throw new \InvalidArgumentException($this->text->printable(sprintf('Option "%s" for "%s" is declared twice. Use each option key only once, also across groups.', $option, $this->label)));
        }

        $this->options[$option] = $label;
        $this->optionLabels[] = $this->text->printable($label);
        $this->headings[] = $heading;
        $this->groups[] = $is_group ? $group : 0;
      }
    }

    $this->hints = array_map(static fn(string $key): string => $hints[$key] ?? '', $this->optionKeys());
  }

  /**
   * Returns how many options to draw at once.
   *
   * @param int|null $scroll
   *   The supplied scroll size, or NULL for the configured one.
   *
   * @return int
   *   The number of options, or 0 for every one.
   *
   * @throws \InvalidArgumentException
   *   When the size is negative.
   */
  protected function resolveScroll(?int $scroll): int {
    $scroll ??= $this->runtime->settings->current()->scroll;
    PromptyConfig::assertScroll($scroll, $this->text->printable($this->label));

    return $scroll;
  }

  /**
   * Rejects a control declared without options.
   *
   * @param array<mixed> $options
   *   The options.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty.
   */
  protected function assertDeclaredOptions(array $options): void {
    if ($options === []) {
      throw new \InvalidArgumentException($this->text->printable(sprintf('No options declared for "%s". Provide at least one option.', $this->label)));
    }
  }

  /**
   * Takes the reasons of the options that can't be chosen.
   *
   * @param array<int|string, string> $disabled
   *   Map of option key to reason.
   *
   * @throws \InvalidArgumentException
   *   When a key is not a key of the options, or no option stays enabled.
   */
  protected function setDisabled(array $disabled): void {
    $reasons = [];

    foreach ($disabled as $key => $reason) {
      $index = $this->optionIndex((string) $key);

      if ($index === NULL) {
        $this->rejectOptionKey('Disabled', (string) $key, 'not a valid option');
      }

      $reason = trim($this->text->printable($reason));
      $reasons[$index] = $reason === '' ? '' : ' (' . $reason . ')';
    }

    $this->disabled = $reasons;

    if ($this->enabledKeys() === []) {
      throw new \InvalidArgumentException($this->text->printable(sprintf('Every option for "%s" is disabled. Provide at least one enabled option.', $this->label)));
    }
  }

  /**
   * Lists the keys of the options that can be chosen.
   *
   * @return list<string>
   *   The option keys in declaration order.
   */
  protected function enabledKeys(): array {
    return array_values(array_diff_key($this->optionKeys(), $this->disabled));
  }

  /**
   * Checks whether a value is the key of an option that can be chosen.
   *
   * @param mixed $key
   *   The value.
   *
   * @return bool
   *   TRUE when it is.
   */
  protected function isEnabledKey(mixed $key): bool {
    $index = is_string($key) ? $this->optionIndex($key) : NULL;

    return $index !== NULL && !isset($this->disabled[$index]);
  }

  /**
   * Returns the index of an option.
   *
   * @param string $key
   *   The option key.
   *
   * @return int|null
   *   The index, or NULL when there is no such option.
   */
  protected function optionIndex(string $key): ?int {
    $this->indexes ??= array_flip($this->optionKeys());

    return $this->indexes[$key] ?? NULL;
  }

  /**
   * Validates a supplied value against the enabled options.
   *
   * @param string $parameter
   *   The parameter that supplied the value, capitalized, opening the error
   *   message: 'Discovered' or 'Default'.
   * @param mixed $value
   *   The supplied value.
   *
   * @return string
   *   The supplied value as a trimmed option key.
   *
   * @throws \InvalidArgumentException
   *   When the value is not the key of an enabled option.
   */
  protected function assertOptionKey(string $parameter, mixed $value): string {
    $key = is_scalar($value) ? trim((string) $value) : get_debug_type($value);
    $index = $this->optionIndex($key);

    if ($index === NULL) {
      $this->rejectOptionKey($parameter, $key, 'not a valid option');
    }

    if (isset($this->disabled[$index])) {
      $this->rejectOptionKey($parameter, $key, 'disabled' . $this->disabled[$index]);
    }

    return $key;
  }

  /**
   * Rejects a supplied option key.
   *
   * @param string $parameter
   *   The parameter that supplied the key, capitalized.
   * @param string $key
   *   The key.
   * @param string $problem
   *   What the key is, after the word 'is'.
   *
   * @throws \InvalidArgumentException
   *   Always.
   */
  protected function rejectOptionKey(string $parameter, string $key, string $problem): never {
    throw new \InvalidArgumentException($this->text->printable(sprintf('%s value "%s" for "%s" is %s. Available options: %s.', $parameter, $key, $this->label, $problem, implode(', ', $this->enabledKeys()))));
  }

  /**
   * Lists the option keys as strings.
   *
   * PHP casts a canonical decimal-integer string array key to an int, so
   * array_keys() over options such as ['10' => 'Table 10'] yields ints.
   *
   * @return list<string>
   *   The option keys in declaration order.
   */
  protected function optionKeys(): array {
    return $this->keys ??= array_map(strval(...), array_keys($this->options));
  }

  /**
   * Returns the text that shows 1 answer key.
   *
   * @param string $key
   *   The answer key.
   *
   * @return string
   *   The option label, or the key itself when a transform made it up.
   */
  protected function optionDisplay(string $key): string {
    return $this->text->printable($this->options[$key] ?? $key);
  }

}
