<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Waits for a key.
 *
 * @prompty-module pause
 * @prompty-requires input
 */
trait PromptyPauseTrait {

  /**
   * Draws a message and waits for a key before continuing.
   *
   * Any key continues, unless $enter_only is set. Escape and Ctrl+C cancel.
   * In non-interactive mode the widget continues without reading input.
   *
   * @param string $label
   *   The message shown to the user, such as "Press any key to continue".
   * @param string $description
   *   Optional description rendered below the message.
   * @param string $help
   *   Optional help rendered below the description while the widget waits.
   * @param bool $enter_only
   *   Continue only on Enter and ignore every other key.
   * @param bool $erase
   *   Erase the message once a key continues, instead of replacing it with a
   *   completed line.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return bool|null
   *   TRUE once a key continues, or NULL when the widget is cancelled.
   */
  public static function pause(
    string $label,
    string $description = '',
    string $help = '',
    bool $enter_only = FALSE,
    bool $erase = FALSE,
    ?array $ctx = NULL,
  ): ?bool {
    $p = static::instance();
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    $finish = function (int $line_count) use ($p, $label, $erase, $depth, $open): bool {
      $open = $p->settleOpen(TRUE, $open);

      if ($erase) {
        $p->clearRows($line_count);

        return TRUE;
      }

      $completed = $p->renderLabel($label, 'completed', 'cyan', $depth, $open);
      $completed[] = $p->bar() . ($depth > 0 ? $p->bodyPrefix($depth, $open) : '');
      $p->redraw($line_count, $completed);

      return TRUE;
    };

    if (!$p->cfgIsInteractive) {
      return $finish(0);
    }

    if ($is_standalone) {
      $p->setupTty();
    }

    $body_prefix = $depth > 0 ? $p->bodyPrefix($depth, $open) : '';
    $gutter = $p->bar() . ($depth > 0 ? $body_prefix : $p->cfgSpacing['indent']);
    $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);

    // The description ends with a separator for an input line, which a pause
    // does not draw.
    $lines = array_merge($lines, $description !== '' ? array_slice($p->renderDescription($description, $depth, $open), 0, -1) : []);
    $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
    $lines = array_merge($lines, $p->renderLegend($enter_only ? 'pause_enter' : 'pause', $depth, $open));
    $lines[] = $p->bar() . $body_prefix;
    $line_count = $p->printLines($lines);

    try {
      while (TRUE) {
        // A pause asks nothing, so stepping back passes over it.
        $key = $p->readKey(is_asking: FALSE);

        if ($p->requestBack($key)) {
          return NULL;
        }

        if ($p->isCancelKey($key)) {
          $p->redraw($line_count, [
            ...$p->renderLabel($label, 'active', 'red', $depth, $open),
            $gutter . $p->color($p->label('cancelled'), 'red'),
            $p->bar() . $body_prefix,
          ]);

          return NULL;
        }

        if ($key === 'enter' || !$enter_only) {
          $p->readCharacterRest($key);

          return $finish($line_count);
        }
      }
    }
    finally {
      if ($is_standalone) {
        $p->teardownTty();
      }
    }
  }

}
