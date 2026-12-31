<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Waits for a key.
 *
 * @prompty-module pause
 * @prompty-requires input
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<bool>
 */
class PromptyPauseControl extends PromptyControl {

  /**
   * Whether only Enter continues.
   */
  protected bool $isEnterOnly;

  /**
   * Whether the control is erased once the user continues.
   */
  protected bool $shouldErase;

  /**
   * Constructs a pause control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param string $description
   *   The description, or '' for none.
   * @param string $help
   *   The help, or '' for none.
   * @param bool $enter_only
   *   Whether only Enter continues.
   * @param bool $erase
   *   Whether to erase the control once the user continues.
   * @param int|null $timeout
   *   Seconds to wait for a key, or NULL for the configured number.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    string $description = '',
    string $help = '',
    bool $enter_only = FALSE,
    bool $erase = FALSE,
    ?int $timeout = NULL,
  ) {
    parent::__construct($runtime, $context, $label, $description, $help, timeout: $timeout);

    $this->isEnterOnly = $enter_only;
    $this->shouldErase = $erase;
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

    $this->reader->readCharacterRest($key);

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

    $this->context->settle($answer);
    $this->runtime->output->clearRows($rows);

    return $answer;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function parseLine(#[\SensitiveParameter] string $line): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function promptText(): string {
    return $this->style->label('plain_pause');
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
    $lines = $this->runtime->layout->label($this->drawnLabel, 'completed', 'cyan', $this->depth, $this->open);

    return [...$lines, $this->prefix()];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function cancelledLines(): array {
    return [
      ...$this->runtime->layout->label($this->drawnLabel, 'active', 'red', $this->depth, $this->open),
      $this->gutter() . $this->style->color($this->style->label('cancelled'), 'red'),
      $this->prefix(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendKeys(): array {
    return [$this->style->label($this->isEnterOnly ? 'legend_continue' : 'legend_any_key')];
  }

}
