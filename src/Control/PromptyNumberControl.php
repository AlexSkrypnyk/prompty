<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for a whole number.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module number
 * @prompty-requires input
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<int>
 */
class PromptyNumberControl extends PromptyControl {

  /**
   * The number typed so far, which can be empty or only a minus sign.
   */
  protected PromptyInputBuffer $buffer;

  /**
   * The lowest answer, or PHP_INT_MIN for no limit.
   */
  protected int $min;

  /**
   * The highest answer, or PHP_INT_MAX for no limit.
   */
  protected int $max;

  /**
   * How much an arrow key changes the number.
   */
  protected int $step;

  /**
   * Constructs a number control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param int|null $default
   *   The number to start from, and the answer when no input is read. NULL
   *   starts empty.
   * @param int|null $min
   *   The lowest answer, or NULL for no limit.
   * @param int|null $max
   *   The highest answer, or NULL for no limit.
   * @param int $step
   *   How much an arrow key changes the number.
   * @param mixed ...$shared
   *   The arguments after the label that PromptyControl takes, by name.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    #[\SensitiveParameter] ?int $default = NULL,
    ?int $min = NULL,
    ?int $max = NULL,
    int $step = 1,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    /** @var PromptySharedArguments $shared */
    parent::__construct($runtime, $context, $label, ...$shared);

    $this->min = $min ?? PHP_INT_MIN;
    $this->max = $max ?? PHP_INT_MAX;
    $this->step = $step;

    if ($this->min > $this->max) {
      throw new \InvalidArgumentException($this->text->printable(sprintf('Minimum %d for "%s" is above the maximum of %d.', $this->min, $label, $this->max)));
    }

    if ($step < 1) {
      throw new \InvalidArgumentException($this->text->printable(sprintf('Step %d for "%s" is not valid. Use a step of 1 or more.', $step, $label)));
    }

    if ($default !== NULL) {
      $this->assertNumber('Default', (string) $default);
    }

    $is_number = fn(mixed $input): bool => is_int($input) && $this->number((string) $input) !== NULL;
    /** @var int|null $default */
    $default = $context->previous($default, $is_number);
    // An answer replayed by stepping back is edited, not replaced.
    $this->buffer = $this->createBuffer((string) $default, !$context->hasPrevious($is_number));
    $this->given = $this->discovered === NULL ? NULL : $this->discoveredNumber($this->discovered, $default);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): int {
    // A typed input was checked by inputError(), so only a missing default is
    // rejected here.
    return $this->assertNumber('Default', $this->buffer->contents());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputError(): ?string {
    $contents = $this->buffer->contents();

    return $this->number($contents) === NULL ? $this->rejectInput($contents, $this->problem($contents)) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function parseLine(#[\SensitiveParameter] string $line): ?int {
    $line = trim($line);
    $number = $this->number($line);
    $this->error = $number === NULL ? $this->rejectInput($line, $this->problem($line)) : NULL;

    return $number;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function promptText(): string {
    return rtrim($this->limitsText(), '.');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function defaultText(): string {
    return $this->buffer->contents();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    if ($key === 'up' || $key === 'down') {
      $number = (string) $this->stepped($key === 'up' ? $this->step : -$this->step);

      return $number !== $this->buffer->contents() && $this->replaceBuffer($this->createBuffer($number, FALSE));
    }

    $buffer = clone $this->buffer;
    $buffer->edit($key);

    return $this->replaceBuffer($buffer);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function paste(#[\SensitiveParameter] string $text): bool {
    $buffer = clone $this->buffer;

    return $buffer->paste(trim($text)) && $this->replaceBuffer($buffer);
  }

  /**
   * {@inheritdoc}
   *
   * @param int $input
   *   The input.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than an integer.
   */
  #[\Override]
  protected function transformed(#[\SensitiveParameter] mixed $input): int {
    $answer = $this->runTransform($input);

    if (!is_int($answer)) {
      $this->rejectTransformed(get_debug_type($answer), 'an integer');
    }

    return $answer;
  }

  /**
   * {@inheritdoc}
   *
   * @param int $answer
   *   The answer.
   */
  #[\Override]
  protected function display(#[\SensitiveParameter] mixed $answer): string {
    return (string) $answer;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function displayInput(): string {
    return $this->buffer->contents();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    return $this->text->wrap($this->gutter(), $this->buffer->rendered(), $this->gutter());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendKeys(): array {
    return [$this->legendKey('change', 'vertical'), ...parent::legendKeys()];
  }

  /**
   * Creates a buffer with the cursor at the end of its text.
   *
   * @param string $contents
   *   The text to start with.
   * @param bool $is_default
   *   Whether $contents is a default that typing replaces.
   *
   * @return PromptyInputBuffer
   *   The buffer.
   */
  protected function createBuffer(#[\SensitiveParameter] string $contents, bool $is_default): PromptyInputBuffer {
    return new PromptyInputBuffer($this->text, $this->style, $contents, '', $is_default);
  }

  /**
   * Takes an edited buffer when its text can be part of a number.
   *
   * @param PromptyInputBuffer $buffer
   *   The edited buffer.
   *
   * @return bool
   *   Whether the buffer was taken. A minus sign is not accepted when no
   *   negative number is within the limits.
   */
  protected function replaceBuffer(PromptyInputBuffer $buffer): bool {
    if (preg_match($this->min < 0 ? '/^-?\d*$/D' : '/^\d*$/D', $buffer->contents()) !== 1) {
      return FALSE;
    }

    if ($buffer->contents() !== $this->buffer->contents()) {
      $this->error = NULL;
    }

    $this->buffer = $buffer;

    return TRUE;
  }

  /**
   * Returns the number an arrow key changes the input to.
   *
   * @param int $change
   *   What to add.
   *
   * @return int
   *   The number, moved to the nearest limit when it is outside them. An input
   *   with no digits gives the number within the limits closest to 0.
   */
  protected function stepped(int $change): int {
    $contents = $this->buffer->contents();
    $number = in_array($contents, ['', '-'], TRUE) ? 0 : (int) $contents + $change;

    // A sum that overflows is a float past a limit. min() and max() return
    // their first argument on a tie, so the limit comes first.
    return max($this->min, min($this->max, $number));
  }

  /**
   * Reads a whole number within the limits from a text.
   *
   * @param string $text
   *   The text.
   *
   * @return int|null
   *   The number, or NULL when the text is anything else.
   */
  protected function number(#[\SensitiveParameter] string $text): ?int {
    // The sum is a float when the number does not fit an integer.
    $number = preg_match('/^-?\d+$/D', $text) === 1 && is_numeric($text) ? $text + 0 : NULL;

    return is_int($number) && $number >= $this->min && $number <= $this->max ? $number : NULL;
  }

  /**
   * Returns the message for a text that number() does not accept.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The message, which names the limits. For an empty text of a required
   *   control it is the message for an empty answer.
   */
  protected function problem(#[\SensitiveParameter] string $text): string {
    if ($text === '' && $this->required !== FALSE) {
      return $this->requiredError();
    }

    return $this->limitsText();
  }

  /**
   * Returns the text that asks for a number and names the limits.
   */
  protected function limitsText(): string {
    return match (TRUE) {
      $this->min === PHP_INT_MIN && $this->max === PHP_INT_MAX => $this->style->label('number'),
      $this->max === PHP_INT_MAX => sprintf($this->style->label('number_min'), $this->min),
      $this->min === PHP_INT_MIN => sprintf($this->style->label('number_max'), $this->max),
      default => sprintf($this->style->label('number_range'), $this->min, $this->max),
    };
  }

  /**
   * Reads a number that was given without input.
   *
   * @param string $parameter
   *   The parameter that supplied the text, capitalized.
   * @param string $text
   *   The text.
   *
   * @return int
   *   The number.
   *
   * @throws \InvalidArgumentException
   *   When the text is not a whole number within the limits.
   */
  protected function assertNumber(string $parameter, #[\SensitiveParameter] string $text): int {
    return $this->number($text) ?? throw new \InvalidArgumentException($this->text->printable(sprintf('%s value "%s" for "%s" is not valid. %s', $parameter, $text, $this->label, $this->problem($text))));
  }

  /**
   * Reads a discovered value.
   *
   * @param mixed $value
   *   The discovered value.
   * @param int|null $default
   *   The number that takes the place of a blank value, or NULL for none.
   *
   * @return int
   *   The number.
   *
   * @throws \InvalidArgumentException
   *   When the value is not a whole number within the limits.
   */
  protected function discoveredNumber(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] ?int $default): int {
    // A cast rounds a float to the 'precision' setting, so a fraction could
    // read as a whole number.
    if (is_float($value)) {
      $value = fmod($value, 1) === 0.0 ? sprintf('%.0F', $value) : var_export($value, TRUE);
    }

    $text = is_string($value) || is_int($value) ? trim($this->text->printable((string) $value)) : get_debug_type($value);

    return $text === '' && $default !== NULL ? $default : $this->assertNumber('Discovered', $text);
  }

}
