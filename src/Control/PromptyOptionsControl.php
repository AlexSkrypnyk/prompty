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
   * The option labels as drawn, in order.
   *
   * @var list<string>
   */
  protected array $optionLabels = [];

  /**
   * The hint of each option, or '' for none, in order.
   *
   * @var list<string>
   */
  protected array $hints = [];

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
      $marker = $this->marker($index);
      $text = $this->isHighlighted($index) ? $label : $this->style->color($label, 'dim');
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
    // nothing hidden, so the control keeps its height as the window moves.
    return [
      $this->hiddenLine('scroll_up', $this->first),
      ...$rows,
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
    return $this->prefix() . ($hidden > 0 ? $this->pointer(FALSE) . $this->style->color($this->style->symbol($symbol) . ' ' . $hidden . ' ' . $this->style->label('more'), 'dim') : '');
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
   * The window moves only when the focused option is outside it.
   */
  protected function scrollToFocus(): void {
    $focused = (int) $this->focused;
    $this->first = max(min($this->first, $focused), $focused - $this->visibleCount() + 1);
  }

  /**
   * Moves the focus to the next or the previous option, around the ends.
   *
   * @param string $key
   *   A key name returned by readKey(). A key that is not an arrow does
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
    $this->focused = ((int) $previous + $step + $count) % $count;
    $this->scrollToFocus();

    return $this->focused !== $previous;
  }

  /**
   * Takes the options, their hints and the scroll size.
   *
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint.
   * @param int|null $scroll
   *   The options to draw at once, or NULL for the configured number.
   */
  protected function setOptions(array $options, array $hints, ?int $scroll): void {
    $this->options = $options;
    $this->optionLabels = array_map($this->text->printable(...), array_values($options));
    $this->hints = array_map(static fn(string $key): string => $hints[$key] ?? '', $this->optionKeys());
    $this->scroll = $this->resolveScroll($scroll);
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
   * @param array<int|string, string> $options
   *   Map of option key to display label.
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
   * Validates a supplied value against the declared options.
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
   *   When the value is not a key of the options.
   */
  protected function assertOptionKey(string $parameter, mixed $value): string {
    $key = is_scalar($value) ? trim((string) $value) : get_debug_type($value);

    if (!array_key_exists($key, $this->options)) {
      throw new \InvalidArgumentException($this->text->printable(sprintf('%s value "%s" for "%s" is not a valid option. Available options: %s.', $parameter, $key, $this->label, implode(', ', $this->optionKeys()))));
    }

    return $key;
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
    return $this->options[$key] ?? $key;
  }

}
