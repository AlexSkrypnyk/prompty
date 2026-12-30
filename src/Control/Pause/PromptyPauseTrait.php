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

    return (new PromptyPauseControl($p, $p->runtime, $label, $description, $help, ctx: $ctx))->ask($enter_only, $erase);
  }

}
