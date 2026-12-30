<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for text, and suggests the options that match it.
 *
 * @prompty-module suggest
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyOptionsControl<string>
 */
class PromptySuggestControl extends PromptyOptionsControl {

  /**
   * The text typed so far.
   */
  protected PromptyInputBuffer $buffer;

  /**
   * The suggestions, or a closure returning them for the typed text.
   *
   * @var array<int|string, string>|\Closure
   */
  protected array|\Closure $source;

  /**
   * Asks the question.
   *
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure returning them for the typed text.
   * @param string $default
   *   The text to start from, and the answer when no input is read.
   * @param string $placeholder
   *   The text shown while the input is empty.
   * @param int|null $scroll
   *   The suggestions to draw at once, or NULL for the configured number.
   *
   * @return string|null
   *   The text, or NULL when the user cancels or steps back.
   */
  public function ask(array|\Closure $options, string $default, string $placeholder, ?int $scroll): ?string {
    if (is_array($options)) {
      $this->assertDeclaredOptions($options);
    }

    $this->source = $options;
    $this->scroll = $this->prompty->resolveScroll($scroll, $this->label);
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
  protected function readAnswer(): ?string {
    $this->refreshMatches();

    return parent::readAnswer();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return $this->focused === NULL ? $this->prompty->printable($this->buffer->contents()) : $this->optionLabels[$this->focused];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    $contents = $this->buffer->contents();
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
    else {
      $is_typed = $this->buffer->edit($key);
    }

    $is_changed = $this->buffer->contents() !== $contents;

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
    $typed = $this->prompty->wrap($this->gutter(), $this->buffer->rendered(), $this->gutter());

    return [...$typed, ...parent::inputLines()];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendName(): string {
    return 'suggest';
  }

  /**
   * Lists the suggestions for the typed text, with none of them focused.
   */
  protected function refreshMatches(): void {
    $this->optionLabels = $this->matches($this->prompty->printable($this->buffer->contents()));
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
  protected function matches(string $typed): array {
    if ($this->source instanceof \Closure) {
      $found = ($this->source)($typed);

      return is_array($found) ? array_values(array_map(fn(string|int|float|bool $entry): string => $this->prompty->printable((string) $entry), array_filter($found, is_scalar(...)))) : [];
    }

    $candidates = array_values(array_map($this->prompty->printable(...), $this->source));

    if ($typed === '') {
      return $candidates;
    }

    // A UTF-8 character typed 1 byte at a time leaves the buffer invalid until
    // its last byte arrives, and a /u pattern cannot be built from it.
    $pattern = preg_match('//u', $typed) === 1 ? '/' . preg_quote($typed, '/') . '/iu' : NULL;

    // Text that is not valid UTF-8 is compared byte by byte, folding ASCII
    // case only.
    return array_values(array_filter($candidates, static function (string $candidate) use ($pattern, $typed): bool {
      $matched = $pattern === NULL ? FALSE : preg_match($pattern, $candidate);

      return $matched === FALSE ? stripos($candidate, $typed) !== FALSE : $matched === 1;
    }));
  }

}
