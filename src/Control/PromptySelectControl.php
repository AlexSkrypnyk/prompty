<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for 1 option.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module select
 * @prompty-requires input
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyOptionsControl<string>
 */
class PromptySelectControl extends PromptyOptionsControl {

  /**
   * Constructs a select control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param array<int|string, string|array<int|string, string>> $options
   *   Map of option key to display label, or of heading to such a map.
   * @param string $default
   *   The key of the option to focus, or '' for the first enabled one.
   * @param array<int|string, string> $hints
   *   Map of option key to hint.
   * @param array<int|string, string> $disabled
   *   Map of option key to the reason the option can't be chosen.
   * @param int|null $scroll
   *   The options to draw at once, or NULL for the configured number.
   * @param bool $filter
   *   Whether typing filters the options.
   * @param mixed ...$shared
   *   The arguments after the label that PromptyControl takes, by name.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    array $options = [],
    #[\SensitiveParameter] string $default = '',
    array $hints = [],
    array $disabled = [],
    ?int $scroll = NULL,
    bool $filter = FALSE,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    /** @var PromptySharedArguments $shared */
    parent::__construct($runtime, $context, $label, ...$shared);

    $this->setOptions($options, $hints, $filter);
    $this->setDisabled($disabled);
    $default_key = $default === '' ? $this->enabledKeys()[0] : $this->assertOptionKey('Default', $default);
    /** @var string $default_key */
    $default_key = $context->previous($default_key, $this->isEnabledKey(...));
    $this->given = $this->discovered === NULL ? NULL : $this->assertOptionKey('Discovered', $this->discovered);
    $this->scroll = $this->resolveScroll($scroll);
    $this->focusOption($default_key);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return (string) $this->focusedKey();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    $focused_key = $this->focusedKey();
    $this->navigate($key);

    if ($this->focusedKey() !== $focused_key) {
      $this->error = NULL;
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function paste(#[\SensitiveParameter] string $text): bool {
    $focused_key = $this->focusedKey();
    $is_pasted = parent::paste($text);

    if ($this->focusedKey() !== $focused_key) {
      $this->error = NULL;
    }

    return $is_pasted;
  }

  /**
   * {@inheritdoc}
   *
   * @param string $input
   *   The input.
   */
  #[\Override]
  protected function transformed(#[\SensitiveParameter] mixed $input): string {
    return $this->transformString($input);
  }

  /**
   * {@inheritdoc}
   *
   * @param string $answer
   *   The answer.
   */
  #[\Override]
  protected function display(#[\SensitiveParameter] mixed $answer): string {
    return $this->optionDisplay($answer);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function parseLine(#[\SensitiveParameter] string $line): ?string {
    return $this->numberedKey(trim($line));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function promptText(): string {
    return $this->style->label('plain_select');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function defaultText(): string {
    return (string) ((int) $this->focused + 1);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function marker(int $index): string {
    $is_focused = $index === $this->focused;

    return $this->style->mark($is_focused ? 'radio_on' : 'radio_off', $is_focused ? 'green' : 'dim') . ' ';
  }

}
