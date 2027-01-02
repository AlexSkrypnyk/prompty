<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for a line of text and never draws it.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module password
 * @prompty-requires input
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<string>
 */
class PromptyPasswordControl extends PromptyControl {

  /**
   * Mask symbols that stand for an answer of any length.
   */
  protected const int MASK_LENGTH = 8;

  /**
   * The text typed so far.
   */
  protected PromptyMaskedBuffer $buffer;

  /**
   * The terminal settings to restore after a hidden line, or '' for none.
   */
  protected string $shownSettings = '';

  /**
   * Constructs a password control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param mixed $discovered
   *   The value that answers without input. NULL takes the one of the step.
   * @param mixed ...$shared
   *   The other arguments that PromptyControl takes, by name.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    #[\SensitiveParameter] mixed $discovered = NULL,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    /** @var PromptySharedArguments $shared */
    $shared['discovered'] = $discovered;
    parent::__construct($runtime, $context, $label, ...$shared);

    // The input of an earlier visit is not restored, because its mask would
    // show how long it is.
    $this->buffer = new PromptyMaskedBuffer($this->text, $this->style, '', '', FALSE);
    $this->given = $this->givenText('');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return $this->text->printable($this->buffer->contents());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    $previous = $this->buffer->contents();
    $this->buffer->edit($key);

    if ($this->buffer->contents() !== $previous) {
      $this->error = NULL;
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function paste(#[\SensitiveParameter] string $text): bool {
    if (!$this->buffer->paste($text)) {
      return FALSE;
    }

    $this->error = NULL;

    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * @param string $input
   *   The input.
   */
  #[\Override]
  protected function transformed(#[\SensitiveParameter] mixed $input): string {
    return $this->text->printable($this->transformString($input));
  }

  /**
   * {@inheritdoc}
   *
   * @param string $answer
   *   The answer.
   *
   * @return string
   *   A mask of a fixed length, or '' for an empty answer.
   */
  #[\Override]
  protected function display(#[\SensitiveParameter] mixed $answer): string {
    return $answer === '' ? '' : str_repeat($this->style->symbol('mask'), static::MASK_LENGTH);
  }

  /**
   * {@inheritdoc}
   *
   * @param string $answer
   *   The answer.
   */
  #[\Override]
  protected function reported(#[\SensitiveParameter] mixed $answer): string {
    return $this->display($answer);
  }

  /**
   * Replaces the typed mask, which shows the length of the input.
   *
   * @param int $rows
   *   The terminal rows the control occupies.
   */
  #[\Override]
  protected function abandon(int $rows): void {
    $gutter = $this->gutter();

    $this->runtime->output->redraw($rows, [
      ...$this->runtime->layout->label($this->drawnLabel, 'active', 'red', $this->depth, $this->open),
      ...$this->text->wrap($gutter, $this->style->color($this->displayInput(), 'dim'), $gutter),
      $this->prefix(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function readLine(int $timeout): string|false|null {
    $this->shownSettings = $this->runtime->input() === NULL ? $this->runtime->terminal->hideInput() : '';

    try {
      return parent::readLine($timeout);
    }
    finally {
      $this->runtime->terminal->showInput($this->shownSettings);
    }
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function isEchoed(): bool {
    return $this->shownSettings === '' && parent::isEchoed();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function promptText(): string {
    return $this->style->label($this->isEchoed() ? 'plain_password_shown' : 'plain_password');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    return $this->text->wrap($this->gutter(), $this->buffer->rendered(), $this->gutter());
  }

}
