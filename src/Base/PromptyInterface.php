<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares the configuration, output and text helpers every build has.
 *
 * PromptyBase implements the methods and documents them in full. It cannot
 * name this interface itself: Prompty is declared before it in the assembled
 * file, and PHP declares a class early only when it implements no interface.
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 */
interface PromptyInterface {

  /**
   * Configures every widget and flow that runs afterwards.
   *
   * @param array<string, string>|null $symbols_unicode
   *   Partial unicode symbol overrides.
   * @param array<string, string>|null $symbols_ascii
   *   Partial ASCII symbol overrides.
   * @param array<string, string>|null $colors
   *   Partial ANSI color overrides.
   * @param array<string, string>|null $spacing
   *   Partial spacing overrides.
   * @param array<string, string>|null $labels
   *   Partial label overrides.
   * @param bool|null $unicode
   *   Whether to draw unicode symbols.
   * @param bool|null $ansi
   *   Whether to emit ANSI color codes.
   * @param string|null $env_prefix
   *   Environment variable prefix.
   * @param list<string>|null $truthy
   *   Values treated as TRUE.
   * @param list<string>|null $falsy
   *   Values treated as FALSE.
   * @param mixed $output
   *   A writable stream resource, or a callable that receives each chunk.
   * @param bool|string|null $interactive
   *   Whether to read input, or 'auto'.
   * @param int|null $scroll
   *   Options a widget draws at once, or 0 for every one.
   * @param int|null $width
   *   Terminal columns to wrap to, or 0 to detect them.
   * @param bool|null $legend
   *   Whether to draw the keys each widget accepts.
   * @param string|null $back_key
   *   The key that steps back in a flow, or '' for none.
   *
   * @throws \InvalidArgumentException
   *   When a value is not valid.
   *
   * @see \AlexSkrypnyk\Prompty\PromptyBase::configure()
   */
  public static function configure(
    ?array $symbols_unicode = NULL,
    ?array $symbols_ascii = NULL,
    ?array $colors = NULL,
    ?array $spacing = NULL,
    ?array $labels = NULL,
    ?bool $unicode = NULL,
    ?bool $ansi = NULL,
    ?string $env_prefix = NULL,
    ?array $truthy = NULL,
    ?array $falsy = NULL,
    mixed $output = NULL,
    bool|string|null $interactive = NULL,
    ?int $scroll = NULL,
    ?int $width = NULL,
    ?bool $legend = NULL,
    ?string $back_key = NULL,
  ): void;

  /**
   * Returns the resolved configuration.
   *
   * @return array<string, mixed>
   *   The configuration, keyed as configure() names it.
   */
  public static function config(): array;

  /**
   * Returns the answers the last flow collected.
   *
   * @return PromptyAnswers
   *   The answers, with NULL for a skipped step.
   */
  public static function results(): array;

  /**
   * Checks whether the failure behind an exception is already on screen.
   *
   * @param \Throwable $throwable
   *   The exception a widget, a task or a flow threw.
   *
   * @return bool
   *   TRUE when the failure was drawn.
   */
  public static function isDrawn(\Throwable $throwable): bool;

  /**
   * Prints an informational, success, warning or error message.
   *
   * @param string $message
   *   The message.
   * @param string $type
   *   One of 'info', 'success', 'warning' or 'error'.
   */
  public static function note(string $message, string $type = 'info'): void;

  /**
   * Prints an intro banner.
   *
   * @param string $message
   *   The message.
   */
  public static function intro(string $message): void;

  /**
   * Prints an outro banner.
   *
   * @param string $message
   *   The message.
   */
  public static function outro(string $message): void;

  /**
   * Prints lines as given.
   *
   * @param array<int, string> $lines
   *   The lines.
   *
   * @return int
   *   The number of lines printed.
   */
  public static function output(array $lines): int;

  /**
   * Styles text with configured color names.
   *
   * @param string $text
   *   The text.
   * @param string ...$styles
   *   Names from the 'colors' configuration.
   *
   * @return string
   *   The styled text.
   */
  public static function style(string $text, string ...$styles): string;

  /**
   * Removes ANSI escape sequences from text.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text without its escape sequences.
   */
  public static function strip(string $text): string;

  /**
   * Measures the columns a terminal uses to draw text.
   *
   * @param string $text
   *   The text.
   *
   * @return int
   *   The width of the widest line.
   */
  public static function width(string $text): int;

  /**
   * Returns the terminal width lines wrap to.
   *
   * @return int
   *   The number of columns.
   */
  public static function terminalWidth(): int;

}
