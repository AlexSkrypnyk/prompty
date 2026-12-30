<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for 1 option.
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
   * @param array<int|string, string> $options
   *   Map of option key to display label.
   * @param string $default
   *   The key of the option to focus, or '' for the first one.
   * @param string $description
   *   The description, or '' for none.
   * @param array<int|string, string> $hints
   *   Map of option key to hint.
   * @param int|null $scroll
   *   The options to draw at once, or NULL for the configured number.
   * @param string $help
   *   The help, or '' for none.
   * @param mixed $discovered
   *   The value that answers without input. NULL takes the one of the step.
   * @param callable|null $transform
   *   Receives the answer and returns the one to use.
   * @param bool|string $required
   *   TRUE or a message to reject an empty answer.
   * @param callable|null $validate
   *   Receives the answer and the flow results, and returns NULL or an error.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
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
  ) {
    parent::__construct($runtime, $context, $label, $description, $help, $discovered, $transform, $required, $validate);

    $this->assertDeclaredOptions($options);
    $this->options = $options;
    /** @var string $default */
    $default = $context->previous($default, static fn(mixed $answer): bool => is_string($answer) && array_key_exists($answer, $options));
    $default_key = $default === '' ? $this->optionKeys()[0] : $this->assertOptionKey('Default', $default);
    $this->given = $this->discovered === NULL ? NULL : $this->assertOptionKey('Discovered', $this->discovered);
    $this->setOptions($options, $hints, $scroll);

    // The default was checked against the same keys, so it is always found.
    $this->focused = (int) array_search($default_key, $this->optionKeys(), TRUE);
    $this->scrollToFocus();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return $this->optionKeys()[(int) $this->focused];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    if ($this->moveFocus($key)) {
      $this->error = NULL;
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * @param string $input
   *   The input.
   */
  #[\Override]
  protected function transformed(mixed $input): string {
    return $this->transformString($input);
  }

  /**
   * {@inheritdoc}
   *
   * @param string $answer
   *   The answer.
   */
  #[\Override]
  protected function display(mixed $answer): string {
    return $this->optionDisplay($answer);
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
