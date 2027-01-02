<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks a yes or no question.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module confirm
 * @prompty-requires input
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<bool>
 */
class PromptyConfirmControl extends PromptyControl {

  /**
   * Whether 'yes' has focus.
   */
  protected bool $isYes;

  /**
   * Whether the answer 'no' cancels.
   */
  protected bool $shouldCancelOnNo;

  /**
   * Constructs a confirm control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param bool $default
   *   The answer to focus, and the answer when no input is read.
   * @param bool $cancel_on_no
   *   Whether the answer 'no' cancels.
   * @param mixed ...$shared
   *   The arguments after the label that PromptyControl takes, by name.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    #[\SensitiveParameter] bool $default = TRUE,
    bool $cancel_on_no = FALSE,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    /** @var PromptySharedArguments $shared */
    parent::__construct($runtime, $context, $label, ...$shared);

    $this->isYes = (bool) $context->previous($default, is_bool(...));
    $this->shouldCancelOnNo = $cancel_on_no;
    $this->given = $this->discovered === NULL ? NULL : $this->discoveredBool($this->discovered);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): bool {
    return $this->isYes;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    $was_yes = $this->isYes;

    $this->isYes = match ($key) {
      'left', 'right', 'up', 'down', 'tab' => !$was_yes,
      'y', 'Y' => TRUE,
      'n', 'N' => FALSE,
      default => $was_yes,
    };

    if ($this->isYes !== $was_yes) {
      $this->error = NULL;
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * @param bool $input
   *   The input.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a boolean.
   */
  #[\Override]
  protected function transformed(#[\SensitiveParameter] mixed $input): bool {
    $answer = $this->runTransform($input);

    if (!is_bool($answer)) {
      $this->rejectTransformed(get_debug_type($answer), 'a boolean');
    }

    return $answer;
  }

  /**
   * {@inheritdoc}
   *
   * @param bool $answer
   *   The answer.
   */
  #[\Override]
  protected function isCancelling(#[\SensitiveParameter] mixed $answer): bool {
    return $this->shouldCancelOnNo && !$answer;
  }

  /**
   * {@inheritdoc}
   *
   * @param bool $answer
   *   The answer.
   */
  #[\Override]
  protected function display(#[\SensitiveParameter] mixed $answer): string {
    return $this->style->label($answer ? 'yes' : 'no');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function parseLine(#[\SensitiveParameter] string $line): ?bool {
    $line = trim($line);
    $is_named = fn(string $name): bool => preg_match('/^' . preg_quote($this->style->label($name), '/') . '$/iuD', $line) === 1;
    $answer = match (TRUE) {
      $is_named('yes') => TRUE,
      $is_named('no') => FALSE,
      default => $this->coerced($line) ?? ['y' => TRUE, 'n' => FALSE][strtolower($line)] ?? NULL,
    };
    $this->error = $answer === NULL ? $this->rejectInput($line, $this->promptText() . '.') : NULL;

    return $answer;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function promptText(): string {
    return sprintf($this->style->label('plain_confirm'), $this->style->label('yes'), $this->style->label('no'));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    $choices = $this->choice('yes', $this->isYes) . ' ' . $this->style->color($this->style->label('separator'), 'dim') . ' ' . $this->choice('no', !$this->isYes);

    return $this->text->wrap($this->gutter(), $choices, $this->gutter());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendKeys(): array {
    return [$this->legendKey('toggle', 'horizontal'), $this->style->label('legend_yes_no'), ...parent::legendKeys()];
  }

  /**
   * Renders 1 of the 2 answers.
   *
   * @param string $name
   *   The label name: 'yes' or 'no'.
   * @param bool $is_focused
   *   Whether the answer has focus.
   *
   * @return string
   *   The answer after its radio symbol.
   */
  protected function choice(string $name, bool $is_focused): string {
    $text = $this->style->label($name);

    return $is_focused
      ? $this->style->mark('radio_on', 'green') . ' ' . $text
      : $this->style->mark('radio_off', 'dim') . ' ' . $this->style->color($text, 'dim');
  }

  /**
   * Coerces a discovered value to a boolean using the truthy/falsy lists.
   *
   * @param mixed $value
   *   The discovered value.
   *
   * @return bool
   *   The coerced boolean.
   *
   * @throws \InvalidArgumentException
   *   When the value appears in neither list.
   */
  protected function discoveredBool(#[\SensitiveParameter] mixed $value): bool {
    if (is_bool($value)) {
      return $value;
    }

    $config = $this->runtime->settings->current();
    $display = is_scalar($value) ? trim((string) $value) : get_debug_type($value);
    $accepted = implode(', ', [...$config->truthy, ...$config->falsy]);

    return $this->coerced($display) ?? throw new \InvalidArgumentException($this->text->printable(sprintf('Discovered value "%s" for "%s" is not a valid answer. Accepted values: %s.', $display, $this->label, $accepted)));
  }

  /**
   * Looks a text up in the truthy and falsy lists, ignoring case.
   *
   * @param string $text
   *   The text.
   *
   * @return bool|null
   *   The boolean, or NULL when the text is in neither list.
   */
  protected function coerced(#[\SensitiveParameter] string $text): ?bool {
    $config = $this->runtime->settings->current();
    $normalize = static fn(string $token): string => strtolower(trim($token));

    return match (TRUE) {
      in_array($normalize($text), array_map($normalize, $config->truthy), TRUE) => TRUE,
      in_array($normalize($text), array_map($normalize, $config->falsy), TRUE) => FALSE,
      default => NULL,
    };
  }

}
