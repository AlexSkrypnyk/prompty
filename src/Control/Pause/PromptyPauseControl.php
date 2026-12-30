<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Waits for a key.
 *
 * @prompty-module pause
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<bool>
 */
class PromptyPauseControl extends PromptyControl {

  /**
   * Whether only Enter continues.
   */
  protected bool $isEnterOnly = FALSE;

  /**
   * Whether the control is erased once the user continues.
   */
  protected bool $shouldErase = FALSE;

  /**
   * Waits for the key.
   *
   * @param bool $enter_only
   *   Whether only Enter continues.
   * @param bool $erase
   *   Whether to erase the control once the user continues.
   *
   * @return bool|null
   *   TRUE, or NULL when the user cancels or steps back.
   */
  public function ask(bool $enter_only, bool $erase): ?bool {
    $this->isEnterOnly = $enter_only;
    $this->shouldErase = $erase;

    return $this->answer($this->prompty->isInteractive() ? NULL : TRUE);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   *
   * @param bool $input
   *   The input.
   */
  #[\Override]
  protected function transformed(mixed $input): bool {
    return $input;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function isAsking(): bool {
    // A pause asks nothing, so stepping back passes over it.
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function isSubmitted(string $key): bool {
    if ($this->isEnterOnly) {
      return parent::isSubmitted($key);
    }

    $this->prompty->readCharacterRest($key);

    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * @param bool $answer
   *   The answer.
   * @param int $rows
   *   The terminal rows the control occupies.
   */
  #[\Override]
  protected function accept(mixed $answer, int $rows): ?bool {
    if (!$this->shouldErase) {
      return parent::accept($answer, $rows);
    }

    $this->prompty->settleOpen($answer, $this->open);
    $this->prompty->clearRows($rows);

    return $answer;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function descriptionLines(): array {
    // The description ends with a separator for an input line, which a pause
    // does not draw.
    return array_slice(parent::descriptionLines(), 0, -1);
  }

  /**
   * {@inheritdoc}
   *
   * @param bool $answer
   *   The answer.
   */
  #[\Override]
  protected function completedLines(mixed $answer): array {
    $lines = $this->prompty->renderLabel($this->drawnLabel, 'completed', 'cyan', $this->depth, $this->open);

    return [...$lines, $this->prefix()];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function cancelledLines(): array {
    return [
      ...$this->prompty->renderLabel($this->drawnLabel, 'active', 'red', $this->depth, $this->open),
      $this->gutter() . $this->prompty->color($this->prompty->label('cancelled'), 'red'),
      $this->prefix(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendName(): string {
    return $this->isEnterOnly ? 'pause_enter' : 'pause';
  }

}
