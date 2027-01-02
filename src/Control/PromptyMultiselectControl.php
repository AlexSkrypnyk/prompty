<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for any number of options, and orders the answer.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module multiselect
 * @prompty-requires input select
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyOptionsControl<list<string>>
 */
class PromptyMultiselectControl extends PromptyOptionsControl {

  /**
   * The keys that change every option, with the legend label of each.
   */
  protected const array BULK_KEYS = ['ctrl-a' => 'legend_all', 'ctrl-r' => 'legend_invert'];

  /**
   * The order of the answer.
   */
  protected string|\Closure $order;

  /**
   * The fewest options an answer can have.
   */
  protected int $min;

  /**
   * The most options an answer can have, or NULL for no limit.
   */
  protected ?int $max;

  /**
   * The keys checked by default, in default order.
   *
   * @var list<string>
   */
  protected array $defaultKeys;

  /**
   * The checked keys in the order they were checked, with the default first.
   *
   * @var list<string>
   */
  protected array $selection;

  /**
   * The checked keys as array keys, set for each frame.
   *
   * @var array<int|string, bool>
   */
  protected array $checked = [];

  /**
   * Constructs a multiselect control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param array<int|string, string|array<int|string, string>> $options
   *   Map of option key to display label, or of heading to such a map.
   * @param array<mixed> $default
   *   The keys to check first.
   * @param array<int|string, string> $hints
   *   Map of option key to hint.
   * @param array<int|string, string> $disabled
   *   Map of option key to the reason the option can't be chosen.
   * @param int|null $scroll
   *   The options to draw at once, or NULL for the configured number.
   * @param bool $filter
   *   Whether typing filters the options.
   * @param string|\Closure $order
   *   One of 'options', 'default' or 'selection', or a comparator closure.
   * @param int|null $min
   *   The fewest options to accept, or NULL for no limit.
   * @param int|null $max
   *   The most options to accept, or NULL for no limit.
   * @param mixed ...$shared
   *   The arguments after the label that PromptyControl takes, by name.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    array $options = [],
    #[\SensitiveParameter] array $default = [],
    array $hints = [],
    array $disabled = [],
    ?int $scroll = NULL,
    bool $filter = FALSE,
    string|\Closure $order = 'options',
    ?int $min = NULL,
    ?int $max = NULL,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    /** @var PromptySharedArguments $shared */
    parent::__construct($runtime, $context, $label, ...$shared);

    $given = $this->discovered;

    // An environment variable holds 1 string, so several answers arrive
    // comma-separated, and a scalar from either source is split the same way.
    // A list is taken as given, so it can select an option key with a comma.
    if (is_scalar($given)) {
      $given = explode(',', (string) $given);
    }

    $this->setOptions($options, $hints, $filter);
    $this->setDisabled($disabled);
    $this->defaultKeys = $this->assertOptionKeys('Default', $default);
    /** @var list<string> $selection */
    $selection = $context->previous($this->defaultKeys, fn(mixed $answer): bool => is_array($answer) && array_is_list($answer) && $answer === array_values(array_filter($answer, $this->isEnabledKey(...))));
    $this->selection = $selection;
    $given_keys = $given === NULL ? NULL : $this->assertOptionKeys('Discovered', $given);
    $this->scroll = $this->resolveScroll($scroll);
    $this->assertOrder($order);
    $this->order = $order;
    $this->min = $min ?? 0;
    $this->max = $max;
    $this->assertLimits($this->min, $max);

    // A window that opened at the top could hide every pre-checked option, so
    // it opens on the first one. A list drawn in full keeps focus at the top.
    $is_windowed = $this->visibleCount() < count($this->options);
    $this->focusOption($is_windowed && $selection !== [] ? $this->inOptionOrder($selection)[0] : $this->enabledKeys()[0]);
    $this->given = $given_keys === NULL ? NULL : $this->ordered($given_keys);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): array {
    return $this->ordered($this->selection);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    $focused_key = $this->focusedKey();
    // The keys that change every option leave the ones the filter hides alone.
    $enabled = array_filter($this->listedKeys, $this->isEnabledKey(...));

    $toggled = match ($key) {
      'space' => $focused_key === NULL ? [] : [$focused_key],
      'ctrl-a' => array_diff($enabled, $this->selection) ?: $enabled,
      'ctrl-r' => $enabled,
      default => NULL,
    };

    if ($toggled === NULL) {
      $this->navigate($key);

      return TRUE;
    }

    if ($toggled === []) {
      return TRUE;
    }

    if ($key === 'space') {
      $this->preferredKey = (string) $focused_key;
    }

    $added = array_diff($toggled, $this->selection);
    $selection = [...array_diff($this->selection, $toggled), ...$added];

    if ($added !== [] && $this->max !== NULL && count($selection) > $this->max) {
      $this->error = $this->limitLabel(0, $this->max);

      return TRUE;
    }

    $this->selection = $selection;
    $this->error = NULL;

    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * @param list<string> $input
   *   The input.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a list of strings.
   */
  #[\Override]
  protected function transformed(#[\SensitiveParameter] mixed $input): array {
    $answer = $this->runTransform($input);

    if (!is_array($answer) || !array_is_list($answer)) {
      $this->rejectTransformed(get_debug_type($answer), 'a list of strings');
    }

    $keys = [];

    foreach ($answer as $entry) {
      if (!is_string($entry)) {
        $this->rejectTransformed('a list holding ' . get_debug_type($entry), 'a list of strings');
      }

      $keys[] = $entry;
    }

    return $keys;
  }

  /**
   * {@inheritdoc}
   *
   * @param list<string> $answer
   *   The answer.
   */
  #[\Override]
  protected function display(#[\SensitiveParameter] mixed $answer): string {
    return $answer === [] ? $this->style->label('none') : implode(', ', array_map($this->optionDisplay(...), $answer));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function displayInput(): string {
    return '';
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function parseLine(#[\SensitiveParameter] string $line): ?array {
    $numbers = preg_split('/[\s,]+/', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $keys = [];

    foreach ($numbers === ['0'] ? [] : $numbers as $number) {
      $key = $this->numberedKey($number);

      if ($key === NULL) {
        return NULL;
      }

      $keys[] = $key;
    }

    return $this->ordered(array_values(array_unique($keys)));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function promptText(): string {
    return $this->style->label('plain_multiselect');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function defaultText(): string {
    return implode(',', array_map(fn(string $key): int => (int) array_search($key, $this->listedKeys, TRUE) + 1, $this->input()));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function choiceLines(): array {
    return [...parent::choiceLines(), ...$this->textLines($this->limitsText())];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    $this->checked = array_fill_keys($this->selection, TRUE);

    return [...parent::inputLines(), ...$this->runtime->layout->help($this->limitsText(), $this->depth, $this->open)];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function marker(int $index): string {
    return $this->style->mark($this->isChecked($index) ? 'check_on' : 'check_off', $this->isHighlighted($index) ? 'green' : 'dim') . ' ';
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function isHighlighted(int $index): bool {
    return $index === $this->focused || $this->isChecked($index);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendKeys(): array {
    [$type, $move, $enter] = parent::legendKeys();

    // The back key never reaches press().
    $labels = array_diff_key(static::BULK_KEYS, [$this->runtime->settings->current()->backKey => '']);
    $bulk = array_values(array_map($this->style->label(...), $labels));

    return [$type, $move, $this->style->label('legend_space'), ...$bulk, $enter];
  }

  /**
   * {@inheritdoc}
   *
   * @param list<string> $answer
   *   The answer.
   */
  #[\Override]
  protected function limitError(#[\SensitiveParameter] mixed $answer): ?string {
    $count = count($answer);

    if ($count < $this->min) {
      return $this->limitLabel($this->min, NULL);
    }

    return $this->max !== NULL && $count > $this->max ? $this->limitLabel(0, $this->max) : NULL;
  }

  /**
   * Returns the text that states the limits, or '' when there are none.
   */
  protected function limitsText(): string {
    return $this->min === 0 && $this->max === NULL ? '' : $this->limitLabel($this->min, $this->max);
  }

  /**
   * Returns the text that states 1 or both limits.
   *
   * @param int $min
   *   The minimum, or 0 to leave it out.
   * @param int|null $max
   *   The maximum, or NULL to leave it out.
   *
   * @return string
   *   The configured label with the limits.
   */
  protected function limitLabel(int $min, ?int $max): string {
    return match (TRUE) {
      $max === NULL => sprintf($this->style->label('limit_min'), $min),
      $min === 0 => sprintf($this->style->label('limit_max'), $max),
      $min === $max => sprintf($this->style->label('limit_exact'), $min),
      default => sprintf($this->style->label('limit_range'), $min, $max),
    };
  }

  /**
   * Rejects limits that no answer can meet.
   *
   * @param int $min
   *   The minimum, or 0 for none.
   * @param int|null $max
   *   The maximum, or NULL for none.
   *
   * @throws \InvalidArgumentException
   *   When a limit is negative, or the minimum is above the maximum or the
   *   number of enabled options.
   */
  protected function assertLimits(int $min, ?int $max): void {
    $enabled = count($this->enabledKeys());
    $problem = match (TRUE) {
      $min < 0 => sprintf('Minimum %d for "%s" is not valid. Use 0 or more.', $min, $this->label),
      $max !== NULL && $max < 0 => sprintf('Maximum %d for "%s" is not valid. Use 0 or more.', $max, $this->label),
      $max !== NULL && $min > $max => sprintf('Minimum %d for "%s" is above the maximum of %d.', $min, $this->label, $max),
      $min > $enabled => sprintf('Minimum %d for "%s" is above the number of enabled options, %d.', $min, $this->label, $enabled),
      default => NULL,
    };

    if ($problem !== NULL) {
      throw new \InvalidArgumentException($this->text->printable($problem));
    }
  }

  /**
   * Checks whether an option is checked.
   *
   * @param int $index
   *   The index of the option.
   *
   * @return bool
   *   TRUE when it is.
   */
  protected function isChecked(int $index): bool {
    return isset($this->checked[$this->listedKeys[$index]]);
  }

  /**
   * Validates supplied values against the declared options.
   *
   * Entries that are empty after trimming are dropped, so an empty value and a
   * trailing comma both mean "nothing selected". Surviving entries are checked
   * for membership and returned in the order given, each at its first
   * position.
   *
   * @param string $parameter
   *   The parameter that supplied the value, capitalized, opening the error
   *   message: 'Discovered' or 'Default'.
   * @param mixed $value
   *   The supplied value: a list of option keys, or a single option key.
   *
   * @return list<string>
   *   The selected option keys, deduplicated and in the order given.
   *
   * @throws \InvalidArgumentException
   *   When any entry is not a key of the options.
   */
  protected function assertOptionKeys(string $parameter, #[\SensitiveParameter] mixed $value): array {
    $entries = is_array($value) ? $value : [$value];
    $selected = [];

    foreach ($entries as $entry) {
      if (is_scalar($entry) && trim((string) $entry) === '') {
        continue;
      }

      $selected[] = $this->assertOptionKey($parameter, $entry);
    }

    return array_values(array_unique($selected));
  }

  /**
   * Rejects an answer order that is not known.
   *
   * @param string|\Closure $order
   *   The order to check. A closure is always accepted.
   *
   * @throws \InvalidArgumentException
   *   When $order is a string other than 'options', 'default' or 'selection'.
   */
  protected function assertOrder(string|\Closure $order): void {
    if (is_string($order) && !in_array($order, ['options', 'default', 'selection'], TRUE)) {
      throw new \InvalidArgumentException($this->text->printable(sprintf('Order "%s" for "%s" is not valid. Use "options", "default" or "selection".', $order, $this->label)));
    }
  }

  /**
   * Arranges selected keys in the answer order.
   *
   * @param list<string> $keys
   *   The selected option keys, in the order they were selected.
   *
   * @return list<string>
   *   The selected keys in order.
   *
   * @throws \UnexpectedValueException
   *   When a comparator returns anything other than an int.
   */
  protected function ordered(array $keys): array {
    $order = $this->order;

    if ($order instanceof \Closure) {
      // usort() is stable, so keys the comparator ranks equal keep the order
      // they were selected in.
      usort($keys, function (string $a, string $b) use ($order): int {
        $result = $order($a, $b);

        if (!is_int($result)) {
          $this->runtime->terminal->restore();

          throw new \UnexpectedValueException($this->text->printable(sprintf('Order for "%s" returned %s. An order closure compares 2 option keys and returns an int, as for usort().', $this->label, get_debug_type($result))));
        }

        return $result;
      });

      return $keys;
    }

    if ($order === 'selection') {
      return $keys;
    }

    $in_option_order = $this->inOptionOrder($keys);

    if ($order === 'options') {
      return $in_option_order;
    }

    $from_default = array_values(array_intersect($this->defaultKeys, $keys));

    return [...$from_default, ...array_values(array_diff($in_option_order, $this->defaultKeys))];
  }

  /**
   * Arranges keys in the order the options are declared.
   *
   * @param list<string> $keys
   *   The option keys.
   *
   * @return list<string>
   *   The keys in order.
   */
  protected function inOptionOrder(array $keys): array {
    return array_values(array_intersect($this->optionKeys(), $keys));
  }

}
