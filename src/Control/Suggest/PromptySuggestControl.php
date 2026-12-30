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
   * Constructs a suggest control.
   *
   * @param \AlexSkrypnyk\Prompty\Prompty $prompty
   *   The instance to read and render through.
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param string $label
   *   The label.
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure returning them for the typed text.
   * @param string $default
   *   The text to start from, and the answer when no input is read.
   * @param string $placeholder
   *   The text shown while the input is empty.
   * @param string $description
   *   The description, or '' for none.
   * @param int|null $scroll
   *   The suggestions to draw at once, or NULL for the configured number.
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
    array|\Closure $options = [],
    string $default = '',
    string $placeholder = '',
    string $description = '',
    ?int $scroll = NULL,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ) {
    parent::__construct($prompty, $runtime, $label, $description, $help, $discovered, $transform, $required, $validate, $ctx);

    if (is_array($options)) {
      $this->assertDeclaredOptions($options);
    }

    $this->source = $options;
    $this->scroll = $this->resolveScroll($scroll);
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
  protected function readAnswer(): ?string {
    $this->refreshMatches();

    return parent::readAnswer();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return $this->focused === NULL ? $this->text->printable($this->buffer->contents()) : $this->optionLabels[$this->focused];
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
    return $this->text->printable($this->transformString($input));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    $typed = $this->text->wrap($this->gutter(), $this->buffer->rendered(), $this->gutter());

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
    $this->optionLabels = $this->matches($this->text->printable($this->buffer->contents()));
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

      return is_array($found) ? array_values(array_map(fn(string|int|float|bool $entry): string => $this->text->printable((string) $entry), array_filter($found, is_scalar(...)))) : [];
    }

    $candidates = array_values(array_map($this->text->printable(...), $this->source));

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
