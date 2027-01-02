<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for a line of text.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module text
 * @prompty-requires input
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<string>
 */
class PromptyTextControl extends PromptyControl {

  /**
   * The text typed so far.
   */
  protected PromptyInputBuffer $buffer;

  /**
   * Constructs a text control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param string $default
   *   The text to start from, and the answer when no input is read.
   * @param string $placeholder
   *   The text shown while the input is empty.
   * @param bool $editor
   *   Whether a key opens the text in the editor of the user.
   * @param mixed ...$shared
   *   The arguments after the label that PromptyControl takes, by name.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    #[\SensitiveParameter] string $default = '',
    string $placeholder = '',
    bool $editor = FALSE,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    /** @var PromptySharedArguments $shared */
    parent::__construct($runtime, $context, $label, ...$shared);

    /** @var string $default */
    $default = $context->previous($default, is_string(...));
    $default = $this->text->printable($default);
    // An answer replayed by stepping back is edited, not replaced.
    $this->buffer = new PromptyInputBuffer($this->text, $this->style, $default, $this->text->printable($placeholder), !$context->hasPrevious(is_string(...)));
    $this->given = $this->givenText($default);
    $this->editor = $editor ? new PromptyEditor($runtime) : NULL;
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
   */
  #[\Override]
  protected function replaceInput(#[\SensitiveParameter] string $text): void {
    $this->buffer->replace($this->text->printable(rtrim($text, "\r\n")));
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
   */
  #[\Override]
  protected function choiceLines(): array {
    return $this->textLines($this->buffer->visiblePlaceholder());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    return $this->text->wrap($this->gutter(), $this->buffer->rendered(), $this->gutter());
  }

}
