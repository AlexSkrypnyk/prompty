<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for an answer with a list of options.
 *
 * Holds the option checks, the focus, the scrolling and the filter of the list.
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
   * The most bytes of typed text to match as a pattern.
   */
  protected const int MAX_PATTERN = 1000;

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
   * The labels of the listed options as drawn, in order.
   *
   * @var list<string>
   */
  protected array $optionLabels = [];

  /**
   * The headings as drawn, by the number of their group.
   *
   * @var array<int, string>
   */
  protected array $headings = [];

  /**
   * The number of the group of each grouped option, by option key.
   *
   * @var array<int|string, int>
   */
  protected array $groups = [];

  /**
   * The keys of the listed options, in the order of $optionLabels.
   *
   * @var list<string>
   */
  protected array $listedKeys = [];

  /**
   * Map of option key to hint.
   *
   * @var array<int|string, string>
   */
  protected array $hints = [];

  /**
   * The text after the label of each disabled option, by its key.
   *
   * It is the reason in parentheses, or '' for a blank reason.
   *
   * @var array<int|string, string>
   */
  protected array $disabled = [];

  /**
   * The text typed above the list, or NULL when the list takes none.
   */
  protected ?PromptyInputBuffer $buffer = NULL;

  /**
   * The options drawn at once, or 0 for every one.
   */
  protected int $scroll = 0;

  /**
   * The index of the focused option, or NULL when none has focus.
   */
  protected ?int $focused = NULL;

  /**
   * The key of the option that has focus whenever the filter lists it.
   */
  protected string $preferredKey = '';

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
    $typed = $this->buffer instanceof PromptyInputBuffer ? $this->text->wrap($this->gutter(), $this->buffer->rendered(), $this->gutter()) : [];
    $rows = [];

    if ($count === 0 && $this->options !== []) {
      $gutter = $prefix . $this->pointer(FALSE);

      $message = $this->style->color($this->style->label('no_matches'), 'dim');

      return [...$typed, ...$this->text->wrap($gutter, $message, $gutter)];
    }

    foreach (array_slice($this->optionLabels, $this->first, $visible, TRUE) as $index => $label) {
      array_push($rows, ...$this->headingLines($index, $index === $this->first));

      $marker = $this->isDisabled($index) ? $this->style->mark('disabled', 'dim') . ' ' : $this->marker($index);
      $text = $this->isHighlighted($index) ? $label : $this->style->color($label . ($this->isDisabled($index) ? $this->disabled[$this->listedKeys[$index]] : ''), 'dim');
      $gutter = $prefix . $this->pointer($index === $this->focused) . $marker;
      $continuation = $prefix . $this->text->pad($this->pointer(FALSE) . $marker);
      array_push($rows, ...$this->text->wrap($gutter, $text, $continuation));

      $hint = $index === $this->focused ? $this->hints[$this->listedKeys[$index] ?? ''] ?? '' : '';

      if ($hint !== '') {
        array_push($rows, ...$this->runtime->layout->hint($hint, $this->depth, $this->open));
      }
    }

    if ($visible >= $count) {
      return [...$typed, ...$rows];
    }

    // Both rows are drawn while the list is windowed, blank on a side with
    // nothing hidden. Blank rows replace the headings outside the window, so
    // the control keeps its height as the window moves.
    return [
      ...$typed,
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
  protected function choiceLines(): array {
    $lines = [];

    foreach ($this->listedKeys as $index => $key) {
      $indent = $this->groupOf($index) === 0 ? '  ' : '    ';
      $gutter = $indent . ($index + 1) . '. ';
      $continuation = $this->text->pad($gutter);
      array_push($lines, ...$this->headingLines($index, FALSE), ...$this->text->wrap($gutter, $this->optionText($index), $continuation));

      foreach (($this->hints[$key] ?? '') === '' ? [] : explode("\n", $this->hints[$key]) as $hint) {
        array_push($lines, ...$this->text->wrapIndented($continuation, $this->text->printable($hint), $continuation));
      }
    }

    return $lines;
  }

  /**
   * Returns the label of an option, and whether it is disabled.
   *
   * @param int $index
   *   The index of the option.
   *
   * @return string
   *   The label. The state of a disabled option and its reason follow in
   *   parentheses.
   */
  protected function optionText(int $index): string {
    $disabled = $this->disabled[$this->listedKeys[$index]] ?? NULL;

    if ($disabled === NULL) {
      return $this->optionLabels[$index];
    }

    $reason = substr($disabled, 2, -1);

    return $this->optionLabels[$index] . ' (' . $this->style->label('plain_disabled') . ($reason === '' ? '' : ': ' . $reason) . ')';
  }

  /**
   * Returns the option that a typed number stands for, or sets the error.
   *
   * @param string $number
   *   The number as typed, from 1 for the first option.
   *
   * @return string|null
   *   The key of an enabled option, or NULL when the number has none.
   */
  protected function numberedKey(#[\SensitiveParameter] string $number): ?string {
    $index = preg_match('/^\d+$/D', $number) === 1 ? (int) $number - 1 : -1;
    $count = count($this->optionLabels);

    $this->error = match (TRUE) {
      $index < 0 || $index >= $count => $this->rejectInput($number, sprintf($this->style->label('number_range'), 1, $count)),
      $this->isDisabled($index) => $this->rejectInput($number, $this->optionText($index)),
      default => NULL,
    };

    return $this->error === NULL ? $this->listedKeys[$index] : NULL;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendKeys(): array {
    $type = $this->buffer instanceof PromptyInputBuffer ? $this->style->label('legend_type') : '';

    return [$type, $this->legendKey('move', 'vertical'), ...parent::legendKeys()];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function isSubmitted(string $key): bool {
    // A declared option always has focus, unless the filter hides every one
    // that can be chosen.
    return parent::isSubmitted($key) && ($this->focused !== NULL || $this->options === []);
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
    $group = $this->groupOf($index);

    if ($group === ($is_first ? 0 : $this->groupOf($index - 1))) {
      return [];
    }

    $prefix = $this->prefix();
    $gutter = $prefix . $this->pointer(FALSE);
    $heading = $this->headings[$group] ?? '';

    return $heading === '' ? [$prefix] : $this->text->wrap($gutter, $this->style->color($heading, 'bold'), $gutter);
  }

  /**
   * Returns the number of the group of a listed option.
   *
   * @param int $index
   *   The index of the option.
   *
   * @return int
   *   The number, or 0 for an option outside a group and an index outside the
   *   list.
   */
  protected function groupOf(int $index): int {
    return isset($this->listedKeys[$index]) ? $this->groups[$this->listedKeys[$index]] ?? 0 : 0;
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
      $tops[] = $this->groupOf($index) === 0 ? 0 : ($rows ?: $tops[$index - 1]);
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

    while ($this->isDisabled($start - 1)) {
      $start--;
    }

    while ($this->isDisabled($end + 1)) {
      $end++;
    }

    $offset = $this->visibleCount() - 1;
    $this->first = max(min($this->first, $start), $end - $offset);
    // The disabled options can take more rows than the window has.
    $this->first = max(min($this->first, $focused), $focused - $offset);
  }

  /**
   * Moves the focus, or edits the filter with a key that does not move it.
   *
   * The left and right arrows, Home and End move the cursor of a filter.
   *
   * @param string $key
   *   A key name returned by readKey().
   */
  protected function navigate(string $key): void {
    if (!$this->buffer instanceof PromptyInputBuffer || in_array($key, ['up', 'down', 'page-up', 'page-down'], TRUE)) {
      $this->moveFocus($key);

      return;
    }

    $typed = $this->typed();
    $this->buffer->edit($key);

    if ($this->typed() !== $typed) {
      $this->refreshMatches();
    }
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function paste(#[\SensitiveParameter] string $text): bool {
    if (!$this->buffer instanceof PromptyInputBuffer || !$this->buffer->paste($text)) {
      return FALSE;
    }

    $this->refreshMatches();

    return TRUE;
  }

  /**
   * Lists the options for the typed text, and focuses 1 of them.
   */
  protected function refreshMatches(): void {
    $this->listOptions();
    $this->focusOption($this->preferredKey);
  }

  /**
   * Returns the key of the focused option, or NULL when none has focus.
   */
  protected function focusedKey(): ?string {
    return $this->focused === NULL ? NULL : $this->listedKeys[$this->focused];
  }

  /**
   * Focuses an option, or the first enabled one while the filter hides it.
   *
   * No option has focus when the filter lists none that can be chosen.
   *
   * @param string $key
   *   The key of an enabled option.
   */
  protected function focusOption(string $key): void {
    $this->preferredKey = $key;
    $enabled = array_filter($this->listedKeys, $this->isEnabledKey(...));
    $index = array_search($key, $enabled, TRUE);
    $this->focused = $index === FALSE ? array_key_first($enabled) : $index;
    $this->first = 0;
    $this->scrollToFocus();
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
   */
  protected function moveFocus(string $key): void {
    $step = match ($key) {
      'up', 'left' => -1,
      'down', 'right' => 1,
      default => 0,
    };

    $target = $this->jumpTarget($key);

    if ($this->focused === NULL || ($step === 0 && $target === NULL)) {
      return;
    }

    $count = count($this->optionLabels);
    $focused = $target ?? $this->focused;

    do {
      $focused = ($focused + $step + $count) % $count;
    } while ($this->isDisabled($focused));

    $this->focused = $focused;
    $this->preferredKey = $this->listedKeys[$focused];
    $this->scrollToFocus();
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
    $enabled = array_filter(array_keys($this->optionLabels), fn(int $index): bool => !$this->isDisabled($index));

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
   * Takes the options, their hints and the filter setting.
   *
   * @param array<int|string, string|array<int|string, string>> $options
   *   Map of option key to display label, or of heading to such a map.
   * @param array<int|string, string> $hints
   *   Map of option key to hint.
   * @param bool $filter
   *   Whether typing filters the options.
   *
   * @throws \InvalidArgumentException
   *   When $options or a group is empty, or a key is declared twice.
   */
  protected function setOptions(array $options, array $hints, bool $filter): void {
    $this->assertDeclaredOptions($options);
    $group = 0;

    foreach ($options as $key => $entry) {
      $is_group = is_array($entry);

      if ($entry === []) {
        throw new \InvalidArgumentException($this->text->printable(sprintf('Group "%s" for "%s" has no options. Provide at least one option in each group.', $key, $this->label)));
      }

      if ($is_group) {
        $this->headings[++$group] = $this->text->printable((string) $key);
      }

      foreach ($is_group ? $entry : [$key => $entry] as $option => $label) {
        if (isset($this->options[$option])) {
          throw new \InvalidArgumentException($this->text->printable(sprintf('Option "%s" for "%s" is declared twice. Use each option key only once, also across groups.', $option, $this->label)));
        }

        $this->options[$option] = $label;

        if ($is_group) {
          $this->groups[$option] = $group;
        }
      }
    }

    $this->hints = $hints;
    $this->buffer = $filter ? new PromptyInputBuffer($this->text, $this->style, '', '', FALSE) : NULL;
    $this->listOptions();
  }

  /**
   * Returns the text typed above the list, or '' when the list takes none.
   */
  protected function typed(): string {
    return (string) $this->buffer?->contents();
  }

  /**
   * Lists the declared options that match the typed text.
   */
  protected function listOptions(): void {
    $labels = $this->matching(array_map($this->text->printable(...), array_values($this->options)), $this->text->printable($this->typed()));
    $this->optionLabels = array_values($labels);
    $this->listedKeys = array_values(array_intersect_key($this->optionKeys(), $labels));
  }

  /**
   * Finds the labels that contain a text, ignoring case.
   *
   * A text longer than MAX_PATTERN bytes folds ASCII case only.
   *
   * @param list<string> $labels
   *   The printable labels.
   * @param string $typed
   *   The printable text.
   *
   * @return array<int, string>
   *   The matching labels, each at its index in $labels.
   */
  protected function matching(array $labels, #[\SensitiveParameter] string $typed): array {
    if ($typed === '') {
      return $labels;
    }

    // A UTF-8 character typed 1 byte at a time leaves the buffer invalid until
    // its last byte arrives, and a /u pattern cannot be built from it. PCRE2
    // limits the size of a pattern, and PHP prints a warning above it.
    $pattern = strlen($typed) <= static::MAX_PATTERN && preg_match('//u', $typed) === 1 ? '/' . preg_quote($typed, '/') . '/iu' : NULL;

    // Text without a pattern is compared byte by byte, folding ASCII case
    // only.
    return array_filter($labels, static function (string $label) use ($pattern, $typed): bool {
      $matched = $pattern === NULL ? FALSE : preg_match($pattern, $label);

      return $matched === FALSE ? stripos($label, $typed) !== FALSE : $matched === 1;
    });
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
      if (!array_key_exists($key, $this->options)) {
        $this->rejectOptionKey('Disabled', (string) $key, 'not a valid option');
      }

      $reason = trim($this->text->printable($reason));
      $reasons[$key] = $reason === '' ? '' : ' (' . $reason . ')';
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
    return array_values(array_filter($this->optionKeys(), $this->isEnabledKey(...)));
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
    return is_string($key) && array_key_exists($key, $this->options) && !isset($this->disabled[$key]);
  }

  /**
   * Checks whether a listed option can't be chosen.
   *
   * @param int $index
   *   The index of the option. One outside the list is not disabled.
   *
   * @return bool
   *   TRUE when it can't.
   */
  protected function isDisabled(int $index): bool {
    return isset($this->listedKeys[$index], $this->disabled[$this->listedKeys[$index]]);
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
  protected function assertOptionKey(string $parameter, #[\SensitiveParameter] mixed $value): string {
    $key = is_scalar($value) ? trim((string) $value) : get_debug_type($value);

    if (!array_key_exists($key, $this->options)) {
      $this->rejectOptionKey($parameter, $key, 'not a valid option');
    }

    if (isset($this->disabled[$key])) {
      $this->rejectOptionKey($parameter, $key, 'disabled' . $this->disabled[$key]);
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
