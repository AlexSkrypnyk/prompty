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
   * {@inheritdoc}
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
      $prefix = $p->bar() . ($depth > 0 ? $p->bodyPrefix($depth, $open) : '');
      $gutter = $p->bar() . $p->bodyPrefix($depth, $open);
      $rows = [];

      foreach (array_slice($matches, $first, $visible, TRUE) as $index => $match) {
        $is_focused = $index === $focused;
        $rows = array_merge($rows, $p->wrap($prefix . $p->pointer($is_focused), $is_focused ? $match : $p->color($match, 'dim'), $prefix . $p->pad($p->pointer(FALSE))));
      }

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$prefix]);
      $lines = array_merge($lines, $p->wrap($gutter, $display, $gutter));
      $lines = array_merge($lines, $p->renderScrollWindow($rows, $first, $visible, count($matches), $depth, $open));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('suggest', $depth, $open));
      $lines[] = $prefix;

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
