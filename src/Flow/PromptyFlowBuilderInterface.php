<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Declares what a flow builder offers, whatever modules the build has.
 *
 * @prompty-module flow
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 */
interface PromptyFlowBuilderInterface {

  /**
   * Sets the message drawn before the first step.
   *
   * @param string|callable $message
   *   The intro message, or a callable that receives the answers so far and
   *   returns the message, or NULL when it draws its own output. An intro
   *   passed to run() replaces it.
   *
   * @return static
   *   The flow.
   */
  public function intro(string|callable $message): static;

  /**
   * Sets the condition of the step, section or note added last.
   *
   * @param callable $condition
   *   Receives the answers collected so far, with NULL for a skipped step,
   *   and returns FALSE to skip the step and its children.
   *
   * @return static
   *   The flow.
   *
   * @throws \LogicException
   *   When the current scope has nothing to apply the condition to.
   */
  public function when(callable $condition): static;

  /**
   * Runs the flow.
   *
   * @param string|callable|null $intro
   *   Intro message drawn before the first step. NULL keeps the one set with
   *   intro(). A callable receives the answers so far and returns the
   *   message, or NULL when it draws its own output.
   * @param string|callable|null $outro
   *   Outro message drawn after the last step, or a callable as for $intro.
   * @param string|callable|null $cancelled
   *   Message drawn when the flow is cancelled, or a callable as for $intro.
   * @param string|callable|null $failed
   *   Message drawn when a step throws after the flow has drawn anything,
   *   before the exception is rethrown, or a callable as for $intro. NULL
   *   draws the 'failed' label.
   * @param bool|string $numbering
   *   TRUE numbers steps as (1), (2) and nested (2.1). 'total' also shows the
   *   number of top-level steps due, through the 'step_total' label. FALSE
   *   draws no numbers. A step marked with unnumbered() takes no number.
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
   *   Force unicode (TRUE) or ASCII (FALSE). NULL keeps the current setting.
   * @param bool|null $ansi
   *   Force ANSI colors (TRUE) or suppress them (FALSE). NULL keeps the
   *   current setting.
   * @param string|null $env_prefix
   *   Environment variable prefix.
   * @param list<string>|null $truthy
   *   Values treated as TRUE.
   * @param list<string>|null $falsy
   *   Values treated as FALSE.
   * @param mixed $output
   *   Where rendered output is written: a writable stream resource, or a
   *   callable that receives each chunk as a string.
   * @param bool|string|null $interactive
   *   Read input (TRUE), or answer every step without reading it (FALSE).
   *   'auto' reads input only when STDIN is a terminal.
   * @param int|null $scroll
   *   Options a select or multiselect, or suggestions a suggest, draws at
   *   once. 0 draws every one.
   * @param int|null $width
   *   Terminal columns that rendered lines wrap to. 0 detects the width.
   * @param bool|null $legend
   *   Draw the keys each widget accepts under it (TRUE), or leave them out.
   * @param string|null $back_key
   *   The key that steps back to the previous step, from 'ctrl-a' to
   *   'ctrl-z'. '' turns stepping back off.
   *
   * @return PromptyAnswers|null
   *   The answers keyed by step key, with NULL for a skipped step, or NULL
   *   when the flow is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $numbering is a string other than 'total', a configuration option
   *   is one configure() rejects, the environment variable a step is looked
   *   up as cannot be exported, or a note has a string type that is not a
   *   note type.
   * @throws \LogicException
   *   When a scope opened with children() is still open.
   * @throws \UnexpectedValueException
   *   When an intro, outro, cancelled or failed callable returns anything
   *   other than a string or NULL.
   */
  public function run(
    string|callable|null $intro = NULL,
    string|callable|null $outro = NULL,
    string|callable|null $cancelled = NULL,
    string|callable|null $failed = NULL,
    bool|string $numbering = FALSE,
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
  ): ?array;

}
