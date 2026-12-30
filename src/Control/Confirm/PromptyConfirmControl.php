<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks a yes or no question.
 *
 * @prompty-module confirm
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<bool>
 */
class PromptyConfirmControl extends PromptyControl {

  /**
   * Whether 'yes' has focus.
   */
  protected bool $isYes = TRUE;

  /**
   * Whether the answer 'no' cancels.
   */
  protected bool $shouldCancelOnNo = FALSE;

  /**
   * Asks the question.
   *
   * @param bool $default
   *   The answer to focus, and the answer when no input is read.
   * @param bool $cancel_on_no
   *   Whether the answer 'no' cancels.
   *
   * @return bool|null
   *   The answer, or NULL when the user cancels or steps back.
   */
  public function ask(bool $default, bool $cancel_on_no): ?bool {
    $this->isYes = (bool) $this->prompty->previousAnswer($this->ctx, $default, is_bool(...));
    $this->shouldCancelOnNo = $cancel_on_no;

    $given = $this->discovered === NULL ? NULL : $this->discoveredBool($this->discovered);

    return $this->answer($given ?? ($this->prompty->isInteractive() ? NULL : $this->isYes));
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
  protected function transformed(mixed $input): bool {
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
  protected function isCancelling(mixed $answer): bool {
    return $this->shouldCancelOnNo && !$answer;
  }

  /**
   * {@inheritdoc}
   *
   * @param bool $answer
   *   The answer.
   */
  #[\Override]
  protected function display(mixed $answer): string {
    return $this->prompty->label($answer ? 'yes' : 'no');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    $choices = $this->choice('yes', $this->isYes) . ' ' . $this->prompty->color($this->prompty->label('separator'), 'dim') . ' ' . $this->choice('no', !$this->isYes);

    return $this->prompty->wrap($this->gutter(), $choices, $this->gutter());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendName(): string {
    return 'confirm';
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
    $text = $this->prompty->label($name);

    return $is_focused
      ? $this->prompty->color($this->prompty->symbol('radio_on'), 'green') . ' ' . $text
      : $this->prompty->color($this->prompty->symbol('radio_off'), 'dim') . ' ' . $this->prompty->color($text, 'dim');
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
  protected function discoveredBool(mixed $value): bool {
    if (is_bool($value)) {
      return $value;
    }

    /** @var array{truthy: list<string>, falsy: list<string>} $config */
    $config = array_replace($this->prompty::config(), $this->ctx);
    $display = is_scalar($value) ? trim((string) $value) : get_debug_type($value);
    $normalize = static fn(string $token): string => strtolower(trim($token));

    if (in_array($normalize($display), array_map($normalize, $config['truthy']), TRUE)) {
      return TRUE;
    }

    if (in_array($normalize($display), array_map($normalize, $config['falsy']), TRUE)) {
      return FALSE;
    }

    $accepted = implode(', ', [...$config['truthy'], ...$config['falsy']]);

    throw new \InvalidArgumentException($this->prompty->printable(sprintf('Discovered value "%s" for "%s" is not a valid answer. Accepted values: %s.', $display, $this->label, $accepted)));
  }

}
