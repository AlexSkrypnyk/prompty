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
   * Asks the question.
   *
   * @param string $default
   *   The text to start from, and the answer when no input is read.
   * @param string $placeholder
   *   The text shown while the input is empty.
   *
   * @return string|null
   *   The text, or NULL when the user cancels or steps back.
   */
  public function ask(string $default, string $placeholder): ?string {
    /** @var string $default */
    $default = $this->prompty->previousAnswer($this->ctx, $default, is_string(...));
    $default = $this->prompty->printable($default);
    // An answer replayed by stepping back is edited, not replaced.
    $this->buffer = new PromptyInputBuffer($this->prompty, $default, $this->prompty->printable($placeholder), !is_string($this->ctx['previous'] ?? NULL));

    return $this->answer($this->givenText($default));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return $this->prompty->printable($this->buffer->contents());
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
    return $this->prompty->printable($this->transformString($input));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    return $this->prompty->wrap($this->gutter(), $this->buffer->rendered(), $this->gutter());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendName(): string {
    return 'text';
  }

}
