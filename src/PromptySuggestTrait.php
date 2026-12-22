<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for text, and suggests the options that match it.
 *
 * @prompty-module suggest
 * @prompty-requires input select
 */
trait PromptySuggestTrait {

  /**
   * Renders a text input that suggests matching options as the user types.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure that receives the typed text and returns
   *   the suggestions for it. A list is filtered to the entries that contain
   *   the typed text, ignoring case; its keys are ignored. A closure's return
   *   value is drawn as given: a value that is not an array suggests nothing,
   *   and entries that are not scalar are skipped. A list must not be empty.
   * @param string $default
   *   Pre-filled value seeded into the input buffer. The first printable key
   *   replaces it, and any other key leaves it in the buffer to edit. It is
   *   the answer when it is submitted unedited or no input is read.
   * @param string $placeholder
   *   Placeholder text shown when the input is empty. It is never the answer.
   * @param string $description
   *   Optional description rendered below the label.
   * @param int|null $scroll
   *   Suggestions drawn at once; the window shifts to keep the focused one in
   *   view. 0 draws every suggestion, and NULL uses the configured value.
   * @param string $help
   *   Optional help rendered below the suggestions while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It is trimmed, and an
   *   empty result resolves to $default. It need not be one of the
   *   suggestions.
   * @param callable|null $transform
   *   Optional transform. Receives the answer string and returns the string
   *   the widget answers with.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with.
   * @param callable|null $validate
   *   Optional validator. Receives the answer string and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return string|null
   *   The focused suggestion, or the typed text when no suggestion is focused,
   *   or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is an empty list, $scroll is negative, or the answer
   *   resolved without input is blank while $required is set or fails
   *   $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   */
  public static function suggest(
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
  ): ?string {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];
    $plain_label = $label;

    // Validate before raw mode is entered, so a rejected call cannot leave
    // the terminal unrestored.
    if (is_array($options)) {
      $p->assertDeclaredOptions($label, $options);
    }

    $p->assertScroll($scroll ?? $p->cfgScroll, $label);

    /** @var string $default */
    $default = $p->previousAnswer($ctx, $default, is_string(...));
    $default = $p->printable($default);
    $placeholder = $p->printable($placeholder);
    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;
    $resolved_display = NULL;
    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($resolved !== NULL || !$p->cfgIsInteractive) {
      /** @var int|float|string|bool|null $resolved */
      $resolved_display = trim($p->printable((string) $resolved));

      if ($resolved_display === '') {
        $resolved_display = $default;
      }

      $resolved_display = $p->printable($p->transformString($plain_label, $transform, $resolved_display));
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $resolved_display, $results, fn(string $error): array => $p->renderFailed($label, $resolved_display, $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    if ($resolved_display !== NULL) {
      $open = $p->settleOpen($resolved_display, $open);
      $p->printLines($p->renderCompleted($label, $resolved_display, $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $resolved_display;
    }

    $render_active = function (string $before, string $after, bool $is_default_untouched, array $matches, ?int $focused, int $first, int $visible, ?string $error) use ($p, $label, $placeholder, $description, $help, $depth, $open): array {
      $display = $p->renderInput($before, $after, $is_default_untouched, $placeholder);
      $body_prefix = $depth > 0 ? $p->bodyPrefix($depth, $open) : '';
      $rows = [];

      foreach (array_slice($matches, $first, $visible, TRUE) as $index => $match) {
        $is_focused = $index === $focused;
        $gutter = $p->bar() . $body_prefix . $p->pointer($is_focused);
        $rows = array_merge($rows, $p->wrap($gutter, $is_focused ? $match : $p->color($match, 'dim'), $p->bar() . $body_prefix . $p->pad($p->pointer(FALSE))));
      }

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);
        $lines = array_merge($lines, $p->wrap($p->bar() . $p->cfgSpacing['indent'], $display, $p->bar() . $p->cfgSpacing['indent']));
        $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($matches)));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('suggest'));
        $lines[] = $p->bar();

        return $lines;
      }

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);
      $lines = array_merge($lines, $p->wrap($p->bar() . $body_prefix, $display, $p->bar() . $body_prefix));
      $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($matches), $depth, $open));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('suggest', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $before = $default;
    $after = '';
    // An answer replayed by stepping back is edited, not replaced.
    $is_default_untouched = $default !== '' && !is_string($ctx['previous'] ?? NULL);
    $matches = $p->suggestMatches($options, $before);
    $visible = $p->visibleOptions($label, $scroll, count($matches));
    $focused = NULL;
    $first = 0;
    $error = NULL;
    $line_count = $p->printLines($render_active($before, $after, $is_default_untouched, $matches, $focused, $first, $visible, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, $focused !== NULL ? $matches[$focused] : $before . $after, $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $value = $p->printable($before . $after);
        $display = $focused !== NULL ? $matches[$focused] : $value;
        $display = $p->printable($p->transformString($plain_label, $transform, $display));
        $error = $p->validateAnswer($plain_label, $required, $validate, $display, $results);

        if ($error === NULL) {
          $p->recordInput($focused !== NULL ? $matches[$focused] : $value);
          $open = $p->settleOpen($display, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $display, $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $display;
        }

        $line_count = $p->redraw($line_count, $render_active($before, $after, $is_default_untouched, $matches, $focused, $first, $visible, $error));

        continue;
      }

      $typed = $before . $after;
      $previous_focus = $focused;

      // Focus steps through the matches and then back to none, so the typed
      // text can still be submitted as is.
      if ($key === 'down' && $matches !== []) {
        $focused = $focused === NULL ? 0 : ($focused + 1 < count($matches) ? $focused + 1 : NULL);
      }
      elseif ($key === 'up' && $matches !== []) {
        $focused = $focused === NULL ? count($matches) - 1 : ($focused > 0 ? $focused - 1 : NULL);
      }
      else {
        [$before, $after] = $p->editInput($key, $before, $after, $is_default_untouched);
      }

      if ($p->isEditKey($key)) {
        $is_default_untouched = FALSE;
      }

      $value = $before . $after;

      // A typed character can replace a default with the same text, so it
      // counts as a change even when $value is unchanged.
      if ($value !== $typed || $p->typedCharacter($key) !== NULL) {
        $matches = $p->suggestMatches($options, $value);
        $visible = $p->visibleOptions($label, $scroll, count($matches));
        $focused = NULL;
        $first = 0;
      }
      elseif ($focused !== NULL) {
        $first = $p->scrollWindow($first, $focused, $visible);
      }

      if ($value !== $typed || $focused !== $previous_focus) {
        $error = NULL;
      }

      $line_count = $p->redraw($line_count, $render_active($before, $after, $is_default_untouched, $matches, $focused, $first, $visible, $error));
    }
  }

  /**
   * Lists the suggestions for the typed text.
   *
   * @param array<int|string, string>|\Closure $options
   *   The suggestions, or a closure returning them for the typed text.
   * @param string $typed
   *   The text in the input buffer.
   *
   * @return list<string>
   *   The matching suggestions as printable text, in the order given.
   */
  protected function suggestMatches(array|\Closure $options, string $typed): array {
    $typed = $this->printable($typed);

    if ($options instanceof \Closure) {
      $found = $options($typed);

      return is_array($found) ? array_values(array_map(fn(string|int|float|bool $entry): string => $this->printable((string) $entry), array_filter($found, is_scalar(...)))) : [];
    }

    $candidates = array_values(array_map($this->printable(...), $options));

    if ($typed === '') {
      return $candidates;
    }

    // A UTF-8 character typed 1 byte at a time leaves the buffer invalid until
    // its last byte arrives, and a /u pattern cannot be built from it.
    $pattern = preg_match('//u', $typed) === 1 ? '/' . preg_quote($typed, '/') . '/iu' : NULL;

    // Text that is not valid UTF-8 is compared byte by byte, folding ASCII
    // case only.
    return array_values(array_filter($candidates, function (string $candidate) use ($pattern, $typed): bool {
      $matched = $pattern === NULL ? FALSE : preg_match($pattern, $candidate);

      return $matched === FALSE ? stripos($candidate, (string) $typed) !== FALSE : $matched === 1;
    }));
  }

}
