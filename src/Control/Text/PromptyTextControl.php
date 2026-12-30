<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for a line of text.
 *
 * @prompty-module text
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
   * @param \AlexSkrypnyk\Prompty\Prompty $prompty
   *   The instance to read and render through.
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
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
    string $default = '',
    string $placeholder = '',
    string $description = '',
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ) {
    parent::__construct($prompty, $runtime, $label, $description, $help, $discovered, $transform, $required, $validate, $ctx);

    /** @var string $default */
    $default = $prompty->previousAnswer($this->ctx, $default, is_string(...));
    $default = $this->text->printable($default);
    // An answer replayed by stepping back is edited, not replaced.
    $this->buffer = new PromptyInputBuffer($this->text, $this->style, $default, $this->text->printable($placeholder), !is_string($this->ctx['previous'] ?? NULL));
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

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendName(): string {
    return 'text';
  }

}
