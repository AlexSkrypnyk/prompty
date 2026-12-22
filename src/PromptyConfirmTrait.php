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
    $ctx ??= [
      'depth' => 0,
      'is_last' => FALSE,
      'open' => [],
    ];
    $is_standalone = !static::$isInFlow;
    $plain_label = $label;

    /** @var list<string> $truthy */
    $truthy = $ctx['truthy'] ?? $p->cfgTruthy;
    /** @var list<string> $falsy */
    $falsy = $ctx['falsy'] ?? $p->cfgFalsy;
    /** @var bool $default */
    $default = $p->previousAnswer($ctx, $default, is_bool(...));

    // Validate before raw mode is entered, so a rejected value cannot leave
    // the terminal unrestored.
    $resolved = $discovered ?? $ctx['discovered'] ?? NULL;
    $is_resolved_yes = $resolved === NULL ? NULL : $p->assertDiscoveredBool($label, $resolved, $truthy, $falsy);
    /** @var array<string, mixed> $results */
    $results = $ctx['results'] ?? [];

    if ($is_resolved_yes === NULL && !$p->cfgIsInteractive) {
      $is_resolved_yes = $default;
    }

    /** @var int $depth */
    $depth = $ctx['depth'] ?? 0;
    /** @var array<int, bool> $open */
    $open = $ctx['open'] ?? [];
    $label = $p->numberLabel($label, $ctx);

    if ($is_resolved_yes !== NULL) {
      $is_resolved_yes = $p->transformBool($plain_label, $transform, $is_resolved_yes);
      $p->assertResolvedValid($resolved !== NULL ? 'Discovered' : 'Default', $plain_label, $required, $validate, $is_resolved_yes, $results, fn(string $error): array => $p->renderFailed($label, $is_resolved_yes ? $p->label('yes') : $p->label('no'), $error, $depth, $open));
    }

    if ($is_standalone && $p->cfgIsInteractive) {
      $p->setupTty();
    }

    if ($is_resolved_yes !== NULL) {
      $is_cancelling = $cancel_on_no && !$is_resolved_yes;
      // A cancelling answer ends the flow, so later steps' conditions stay
      // unevaluated.
      $open = $is_cancelling ? $open : $p->settleOpen($is_resolved_yes, $open);
      $p->printLines($p->renderCompleted($label, $is_resolved_yes ? $p->label('yes') : $p->label('no'), $depth, $open));

      if ($is_standalone) {
        // @codeCoverageIgnoreStart
        $p->teardownTty();
        // @codeCoverageIgnoreEnd
      }

      return $is_cancelling ? NULL : $is_resolved_yes;
    }

    $render_active = function (bool $is_yes_focused, ?string $error) use ($p, $label, $description, $help, $depth, $open): array {
      $options_display = $is_yes_focused
        ? $p->color($p->cfgSymbols['radio_on'], 'green') . ' ' . $p->label('yes') . ' ' . $p->color($p->label('separator'), 'dim')
          . ' ' . $p->color($p->cfgSymbols['radio_off'], 'dim') . ' ' . $p->color($p->label('no'), 'dim')
        : $p->color($p->cfgSymbols['radio_off'], 'dim') . ' ' . $p->color($p->label('yes'), 'dim') . ' ' . $p->color($p->label('separator'), 'dim')
          . ' ' . $p->color($p->cfgSymbols['radio_on'], 'green') . ' ' . $p->label('no');

      if ($depth === 0) {
        $lines = $p->renderLabel($label, 'active', 'cyan');
        $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description) : [$p->bar()]);
        $lines = array_merge($lines, $p->wrap($p->bar() . $p->cfgSpacing['indent'], $options_display, $p->bar() . $p->cfgSpacing['indent']));
        $lines = array_merge($lines, $p->renderError($error));
        $lines = array_merge($lines, $p->renderHelp($help));
        $lines = array_merge($lines, $p->renderLegend('confirm'));
        $lines[] = $p->bar();

        return $lines;
      }

      $body_prefix = $p->bodyPrefix($depth, $open);

      $lines = $p->renderLabel($label, 'active', 'cyan', $depth, $open);
      $lines = array_merge($lines, $description !== '' ? $p->renderDescription($description, $depth, $open) : [$p->bar() . $body_prefix]);
      $lines = array_merge($lines, $p->wrap($p->bar() . $body_prefix, $options_display, $p->bar() . $body_prefix));
      $lines = array_merge($lines, $p->renderError($error, $depth, $open));
      $lines = array_merge($lines, $p->renderHelp($help, $depth, $open));
      $lines = array_merge($lines, $p->renderLegend('confirm', $depth, $open));
      $lines[] = $p->bar() . $body_prefix;

      return $lines;
    };

    $is_yes = $default;
    $error = NULL;
    $line_count = $p->printLines($render_active($is_yes, $error));

    while (TRUE) {
      $key = $p->readKey();

      if ($p->requestBack($key)) {
        return NULL;
      }

      if ($p->isCancelKey($key)) {
        $p->redraw($line_count, $p->renderCancelled($label, $is_yes ? $p->label('yes') : $p->label('no'), $depth, $open));

        if ($is_standalone) {
          // @codeCoverageIgnoreStart
          $p->teardownTty();
          // @codeCoverageIgnoreEnd
        }

        return NULL;
      }

      if ($key === 'enter') {
        $answer = $p->transformBool($plain_label, $transform, $is_yes);
        $error = $p->validateAnswer($plain_label, $required, $validate, $answer, $results);

        if ($error === NULL) {
          $p->recordInput($is_yes);
          $is_cancelling = $cancel_on_no && !$answer;
          $open = $is_cancelling ? $open : $p->settleOpen($answer, $open);
          $p->redraw($line_count, $p->renderCompleted($label, $answer ? $p->label('yes') : $p->label('no'), $depth, $open));

          if ($is_standalone) {
            // @codeCoverageIgnoreStart
            $p->teardownTty();
            // @codeCoverageIgnoreEnd
          }

          return $is_cancelling ? NULL : $answer;
        }

        $line_count = $p->redraw($line_count, $render_active($is_yes, $error));

        continue;
      }

      $was_yes = $is_yes;

      if (in_array($key, ['left', 'right', 'up', 'down', 'tab'], TRUE)) {
        $is_yes = !$is_yes;
      }
      elseif ($key === 'y' || $key === 'Y') {
        $is_yes = TRUE;
      }
      elseif ($key === 'n' || $key === 'N') {
        $is_yes = FALSE;
      }

      if ($is_yes !== $was_yes) {
        $error = NULL;
      }

      $line_count = $p->redraw($line_count, $render_active($is_yes, $error));
    }
  }

}
