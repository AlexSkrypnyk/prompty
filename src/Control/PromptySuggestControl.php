<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for text, and suggests the options that match it.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module suggest
 * @prompty-requires input select
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyOptionsControl<string>
 */
class PromptySuggestControl extends PromptyOptionsControl {

  /**
   * The suggestions, or a closure returning them for the typed text.
   *
   * @var array<int|string, string>|\Closure
   */
  protected array|\Closure $source;

  /**
   * Constructs a suggest control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure returning them for the typed text.
   * @param string $default
   *   The text to start from, and the answer when no input is read.
   * @param string $placeholder
   *   The text shown while the input is empty.
   * @param int|null $scroll
   *   The suggestions to draw at once, or NULL for the configured number.
   * @param mixed ...$shared
   *   The arguments after the label that PromptyControl takes, by name.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    array|\Closure $options = [],
    #[\SensitiveParameter] string $default = '',
    string $placeholder = '',
    ?int $scroll = NULL,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    /** @var PromptySharedArguments $shared */
    parent::__construct($runtime, $context, $label, ...$shared);

    if (is_array($options)) {
      $this->assertDeclaredOptions($options);
    }

    $this->source = $options;
    $this->scroll = $this->resolveScroll($scroll);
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
  protected function readAnswer(): ?string {
    // Plain mode lists the suggestions once, whatever the default is.
    if (!$this->runtime->settings->current()->isPlain) {
      $this->refreshMatches();
    }

    return parent::readAnswer();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return $this->focused === NULL ? $this->text->printable($this->typed()) : $this->optionLabels[$this->focused];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    $contents = $this->typed();
    $focused = $this->focused;
    $count = count($this->optionLabels);
    $is_typed = FALSE;

    // Focus steps through the matches and then back to none, so the typed
    // text can still be submitted as is.
    if ($key === 'down' && $count > 0) {
      $next = $focused === NULL ? 0 : $focused + 1;
      $this->focused = $next < $count ? $next : NULL;
    }
    elseif ($key === 'up' && $count > 0) {
      $next = ($focused ?? $count) - 1;
      $this->focused = $next >= 0 ? $next : NULL;
    }
    elseif ($key === 'page-down' || ($key === 'page-up' && $focused !== NULL)) {
      $this->focused = $this->jumpTarget($key);
    }
    else {
      $is_typed = (bool) $this->buffer?->edit($key);
    }

    $is_changed = $this->typed() !== $contents;

    // A typed character can replace a default with the same text, so it counts
    // as a change even when the text is the same.
    if ($is_changed || $is_typed) {
      $this->refreshMatches();
    }
    elseif ($this->focused !== NULL) {
      $this->scrollToFocus();
    }

    if ($is_changed || $this->focused !== $focused) {
      $this->error = NULL;
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function paste(#[\SensitiveParameter] string $text): bool {
    if (!parent::paste($text)) {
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
   */
  #[\Override]
  protected function choiceLines(): array {
    $matches = $this->matches('');
    $shown = $this->scroll === 0 ? $matches : array_slice($matches, 0, $this->scroll);
    $hidden = count($matches) - count($shown);

    if ($hidden > 0) {
      $shown[] = $this->style->more('scroll_down', $hidden);
    }

    return [
      ...$this->textLines((string) $this->buffer?->visiblePlaceholder()),
      ...($shown === [] ? [] : $this->textLines(ltrim($this->style->label('plain_suggestions') . ' ') . implode(', ', $shown))),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * None of the suggestions has focus.
   */
  #[\Override]
  protected function refreshMatches(): void {
    $this->optionLabels = $this->matches($this->text->printable($this->typed()));
    $this->focused = NULL;
    $this->first = 0;
  }

  /**
   * Finds the suggestions for a text.
   *
   * @param string $typed
   *   The printable text.
   *
   * @return list<string>
   *   The matching suggestions as printable text, in the order given.
   */
  protected function matches(#[\SensitiveParameter] string $typed): array {
    if ($this->source instanceof \Closure) {
      $found = ($this->source)($typed);

      return is_array($found) ? array_values(array_map(fn(string|int|float|bool $entry): string => $this->text->printable((string) $entry), array_filter($found, is_scalar(...)))) : [];
    }

    return array_values($this->matching(array_values(array_map($this->text->printable(...), $this->source)), $typed));
  }

}
