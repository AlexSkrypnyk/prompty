<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for a line of text.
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
   * @param string $description
   *   The description, or '' for none.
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
    string $default = '',
    string $placeholder = '',
    string $description = '',
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
  ) {
    parent::__construct($runtime, $context, $label, $description, $help, $discovered, $transform, $required, $validate);

    /** @var string $default */
    $default = $context->previous($default, is_string(...));
    $default = $this->text->printable($default);
    // An answer replayed by stepping back is edited, not replaced.
    $this->buffer = new PromptyInputBuffer($this->text, $this->style, $default, $this->text->printable($placeholder), !$context->hasPrevious(is_string(...)));
    $this->given = $this->givenText($default);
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
   *
   * @param string $input
   *   The input.
   */
  #[\Override]
  protected function transformed(mixed $input): string {
    return $this->text->printable($this->transformString($input));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    return $this->text->wrap($this->gutter(), $this->buffer->rendered(), $this->gutter());
  }

}
