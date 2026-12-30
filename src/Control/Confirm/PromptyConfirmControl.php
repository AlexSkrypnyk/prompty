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
  protected bool $isYes;

  /**
   * Whether the answer 'no' cancels.
   */
  protected bool $shouldCancelOnNo;

  /**
   * Constructs a confirm control.
   *
   * @param \AlexSkrypnyk\Prompty\Prompty $prompty
   *   The instance to read and render through.
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param string $label
   *   The label.
   * @param bool $default
   *   The answer to focus, and the answer when no input is read.
   * @param string $description
   *   The description, or '' for none.
   * @param bool $cancel_on_no
   *   Whether the answer 'no' cancels.
   * @param string $help
   *   The help, or '' for none.
   * @param mixed $discovered
   *   The value that answers without input. NULL takes the one in $ctx.
   * @param callable|null $transform
   *   Receives the answer and returns the one to use.
   * @param bool|string $required
   *   TRUE or a message to reject an empty answer.
   * @param callable|null $validate
   *   Receives the answer and the flow results, and returns NULL or an error.
   * @param array<string, mixed>|null $ctx
   *   The flow context, or NULL outside a flow.
   */
  public function __construct(
    Prompty $prompty,
    PromptyRuntime $runtime,
    string $label,
    bool $default = TRUE,
    string $description = '',
    bool $cancel_on_no = FALSE,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ) {
    parent::__construct($prompty, $runtime, $label, $description, $help, $discovered, $transform, $required, $validate, $ctx);

    $this->isYes = (bool) $prompty->previousAnswer($this->ctx, $default, is_bool(...));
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
    return $this->style->label($answer ? 'yes' : 'no');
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
  protected function discoveredBool(mixed $value): bool {
    if (is_bool($value)) {
      return $value;
    }

    $config = $this->runtime->settings->current();
    /** @var list<string> $truthy */
    $truthy = $this->ctx['truthy'] ?? $config->truthy;
    /** @var list<string> $falsy */
    $falsy = $this->ctx['falsy'] ?? $config->falsy;
    $display = is_scalar($value) ? trim((string) $value) : get_debug_type($value);
    $normalize = static fn(string $token): string => strtolower(trim($token));

    if (in_array($normalize($display), array_map($normalize, $truthy), TRUE)) {
      return TRUE;
    }

    if (in_array($normalize($display), array_map($normalize, $falsy), TRUE)) {
      return FALSE;
    }

    $accepted = implode(', ', [...$truthy, ...$falsy]);

    throw new \InvalidArgumentException($this->text->printable(sprintf('Discovered value "%s" for "%s" is not a valid answer. Accepted values: %s.', $display, $this->label, $accepted)));
  }

}
