<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for a line of text.
 *
 * @prompty-module text
 * @prompty-requires input
 */
trait PromptyTextTrait {

  /**
   * {@inheritdoc}
   */
  public static function text(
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

      // Transform and validate before raw mode is entered, so a rejected value
      // cannot leave the terminal unrestored.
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

    $render_active = function (string $before, string $after, bool $is_default_untouched, ?string $error) use ($p, $label, $placeholder, $description, $help, $depth, $open): array {
      $display = $p->renderInput($before, $after, $is_default_untouched, $placeholder);

      $prefix = $p->bar() . ($depth > 0 ? $p->bodyPrefix($depth, $open) : '');
      $gutter = $p->bar() . $p->bodyPrefix($depth, $open);
      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$prefix]);
      $lines = array_merge($lines, $p->wrap($gutter, $display, $gutter));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('text', $depth, $open));
      $lines[] = $prefix;

      return $lines;
    };

    $before = $default;
    $after = '';
    // An answer replayed by stepping back is edited, not replaced.
    $is_default_untouched = $default !== '' && !is_string($ctx['previous'] ?? NULL);
    $error = NULL;
    $line_count = $p->printLines($render_active($before, $after, $is_default_untouched, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, $before . $after, $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $value = $p->printable($before . $after);
        $display = $p->printable($p->transformString($plain_label, $transform, $value));
        $error = $p->validateAnswer($plain_label, $required, $validate, $display, $results);

        if ($error === NULL) {
          $p->recordInput($value);
          $open = $p->settleOpen($display, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $display, $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $display;
        }

        $line_count = $p->redraw($line_count, $render_active($before, $after, $is_default_untouched, $error));

        continue;
      }

      $previous = $before . $after;
      [$before, $after] = $p->editInput($key, $before, $after, $is_default_untouched);

      if ($p->isEditKey($key)) {
        $is_default_untouched = FALSE;
      }

      if ($before . $after !== $previous) {
        $error = NULL;
      }

      $line_count = $p->redraw($line_count, $render_active($before, $after, $is_default_untouched, $error));
    }
  }

}
