<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks a yes or no question.
 *
 * @prompty-module confirm
 * @prompty-requires input
 */
trait PromptyConfirmTrait {

  /**
   * Renders a yes/no confirm widget, returning TRUE for yes and FALSE for no.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param bool $default
   *   The default selection (TRUE for yes, FALSE for no).
   * @param string $description
   *   Optional description rendered below the label.
   * @param bool $cancel_on_no
   *   Answer NULL instead of FALSE once the answer settles on no, after
   *   $transform and $validate. The widget draws its completed line, and a
   *   flow ends as cancelled.
   * @param string $help
   *   Optional help rendered below the answers while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. A boolean is taken as
   *   is; anything else must appear in the truthy or falsy list. A blank value
   *   is rejected: yes and no are the only answers.
   * @param callable|null $transform
   *   Optional transform. Receives the boolean answer and returns the boolean
   *   the widget answers with.
   * @param bool|string $required
   *   Accepted so every widget shares 1 signature. A boolean answer is never
   *   empty, so it has no effect.
   * @param callable|null $validate
   *   Optional validator. Receives the boolean answer and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not.
   * @param array<string, mixed>|null $ctx
   *   Flow context passed by the flow walker.
   *
   * @return bool|null
   *   TRUE for yes and FALSE for no, or NULL when the widget is cancelled or
   *   answered no with $cancel_on_no.
   *
   * @throws \InvalidArgumentException
   *   When a discovered value appears in neither the truthy nor falsy list,
   *   or the answer resolved without input fails $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a boolean, or $validate
   *   returns neither NULL nor a string.
   */
  public static function confirm(
    string $label,
    bool $default = TRUE,
    string $description = '',
    bool $cancel_on_no = FALSE,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?array $ctx = NULL,
  ): ?bool {
    $p = static::instance();

    return (new PromptyConfirmControl($p, $p->runtime, $label, $default, $description, $cancel_on_no, $help, $discovered, $transform, $required, $validate, $ctx))->ask();
  }

}
