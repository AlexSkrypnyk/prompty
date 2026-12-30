<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * 🧙Prompty - Zero-dependency interactive CLI prompt library.
 *
 * Copy the contents of this file directly into your script, preserving
 * this header.
 *
 * @license MIT
 * @see LICENSE file for full license text.
 *
 * Copyright (c) 2026 Alex Skrypnyk
 * https://github.com/AlexSkrypnyk/prompty
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software to deal in it without restriction, including the rights to
 * use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies, subject to the following condition:
 *
 * This notice must be included in all copies of this file, including when
 * used as a part of other files.
 *
 * @phpstan-type PromptyAnswers array<string, string|bool|list<string>|null>
 *
 * @phpstan-type PromptyFlowOptions array{
 *   intro: string|callable|null,
 *   outro: string|callable|null,
 *   cancelled: string|callable|null,
 *   failed: string|callable|null,
 *   numbering: bool|string,
 *   config: array<int, mixed>,
 * }
 */
class Prompty extends PromptyBase implements
  PromptyInterface,
  PromptyManifestInterface {

  /**
   * The modules this build holds.
   */
  public const array MODULES = [
    'base',
    'input',
    'text',
    'select',
    'multiselect',
    'suggest',
    'confirm',
    'pause',
    'flow',
    'tasks',
    'table-box',
  ];

  /**
   * Renders a text input widget, returning the user's input string.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param string $default
   *   Pre-filled value seeded into the input buffer. The first printable key
   *   replaces it, and any other key leaves it in the buffer to edit. It is
   *   the answer when it is submitted unedited or no input is read.
   * @param string $placeholder
   *   Placeholder text shown when the input is empty. It is never the answer.
   * @param string $description
   *   Optional description rendered below the label.
   * @param string $help
   *   Optional help rendered below the input while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. It is trimmed, and an
   *   empty result resolves to $default.
   * @param callable|null $transform
   *   Optional transform. Receives the answer string and returns the string
   *   the widget answers with.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with. Checked after $transform and before $validate.
   * @param callable|null $validate
   *   Optional validator. Receives the answer string and the flow results
   *   collected so far, and returns NULL when the answer is valid or an error
   *   message when it is not.
   *
   * @return string|null
   *   The entered string, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When a discovered value, or the default answered without input, is
   *   blank while $required is set, or fails $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module text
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
  ): ?string {
    $r = static::instance()->runtime;

    return (new PromptyTextControl($r, new PromptyStepContext($r->text), $label, $default, $placeholder, $description, $help, $discovered, $transform, $required, $validate))->ask();
  }

  /**
   * Renders a single-select widget, returning the chosen option key.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string> $options
   *   Map of option key to display label. Must not be empty.
   * @param string $default
   *   Option key to focus initially. An empty string focuses the first option;
   *   anything else must be a key of $options.
   * @param string $description
   *   Optional description rendered below the label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint text.
   * @param int|null $scroll
   *   Options drawn at once; the window shifts to keep the focused option in
   *   view. 0 draws every option, and NULL uses the configured value.
   * @param string $help
   *   Optional help rendered below the options while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. Must be a key of
   *   $options. A blank value is rejected: a single choice has no answer that
   *   means "nothing chosen".
   * @param callable|null $transform
   *   Optional transform. Receives the selected option key and returns the
   *   string the widget answers with. The completed line shows the option
   *   label for a key of $options, and the string itself for any other value.
   * @param bool|string $required
   *   TRUE to reject a blank answer with the 'required' label, or the message
   *   to reject it with. Checked after $transform and before $validate. A
   *   selected key is never blank, so only a transformed answer can fail.
   * @param callable|null $validate
   *   Optional validator. Receives the selected option key and the flow
   *   results collected so far, and returns NULL when the answer is valid or
   *   an error message when it is not.
   *
   * @return string|null
   *   The selected option key, or NULL when the widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty, a default or discovered value is not a key of
   *   $options, $scroll is negative, or the answer resolved without input is
   *   blank while $required is set, or fails $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a string, or $validate
   *   returns neither NULL nor a string.
   *
   * @prompty-module select
   */
  public static function select(
    string $label,
    array $options = [],
    string $default = '',
    string $description = '',
    array $hints = [],
    ?int $scroll = NULL,
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
  ): ?string {
    $r = static::instance()->runtime;

    return (new PromptySelectControl($r, new PromptyStepContext($r->text), $label, $options, $default, $description, $hints, $scroll, $help, $discovered, $transform, $required, $validate))->ask();
  }

  /**
   * Renders a multi-select widget, returning an array of chosen option keys.
   *
   * @param string $label
   *   The widget label shown to the user.
   * @param array<int|string, string> $options
   *   Map of option key to display label. Must not be empty.
   * @param list<int|string> $default
   *   Option keys pre-checked when the widget is rendered interactively, and
   *   the answer when it is not. Every entry must be a key of $options; an
   *   empty list pre-checks nothing.
   * @param string $description
   *   Optional description rendered below the label.
   * @param array<int|string, string> $hints
   *   Map of option key to hint text.
   * @param int|null $scroll
   *   Options drawn at once; the window shifts to keep the focused option in
   *   view, and opens on the first pre-checked option. 0 draws every option,
   *   and NULL uses the configured value.
   * @param string|\Closure $order
   *   The order of the answered keys. 'options' follows $options. 'default'
   *   puts the keys of $default first, in $default order, then the rest in
   *   option order. 'selection' follows the order the keys were checked, with
   *   $default checked first; a discovered value keeps the order it gives.
   *   A closure is a comparator, as for usort(): it receives 2 option keys
   *   and returns an int. Keys it ranks equal keep the 'selection' order.
   * @param string $help
   *   Optional help rendered below the options while the widget is active.
   * @param mixed $discovered
   *   Pre-filled value that bypasses interactive input. Every entry must be a
   *   key of $options. A blank value selects nothing.
   * @param callable|null $transform
   *   Optional transform. Receives the list of selected option keys and
   *   returns the list of strings the widget answers with. The completed line
   *   shows the option label for each key of $options, and the string itself
   *   for any other entry.
   * @param bool|string $required
   *   TRUE to reject an empty selection with the 'required' label, or the
   *   message to reject it with. Checked after $transform and before
   *   $validate.
   * @param callable|null $validate
   *   Optional validator. Receives the list of selected option keys and the
   *   flow results collected so far, and returns NULL when the answer is valid
   *   or an error message when it is not.
   *
   * @return list<string>|null
   *   The selected option keys, deduplicated and in $order, or NULL when the
   *   widget is cancelled.
   *
   * @throws \InvalidArgumentException
   *   When $options is empty, a default or discovered entry is not a key of
   *   $options, $scroll is negative, $order is not a known order, or the
   *   answer resolved without input is empty while $required is set, or fails
   *   $validate.
   * @throws \UnexpectedValueException
   *   When $transform returns anything other than a list of strings, an
   *   $order closure returns anything other than an int, or $validate returns
   *   neither NULL nor a string.
   *
   * @prompty-module multiselect
   */
  public static function multiselect(
    string $label,
    array $options = [],
    array $default = [],
    string $description = '',
    array $hints = [],
    ?int $scroll = NULL,
    string|\Closure $order = 'options',
    string $help = '',
    mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
  ): ?array {
    $r = static::instance()->runtime;

    return (new PromptyMultiselectControl($r, new PromptyStepContext($r->text), $label, $options, $default, $description, $hints, $scroll, $order, $help, $discovered, $transform, $required, $validate))->ask();
  }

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
   *
   * @prompty-module suggest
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
  ): ?string {
    $r = static::instance()->runtime;

    return (new PromptySuggestControl($r, new PromptyStepContext($r->text), $label, $options, $default, $placeholder, $description, $scroll, $help, $discovered, $transform, $required, $validate))->ask();
  }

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
   *
   * @prompty-module confirm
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
  ): ?bool {
    $r = static::instance()->runtime;

    return (new PromptyConfirmControl($r, new PromptyStepContext($r->text), $label, $default, $description, $cancel_on_no, $help, $discovered, $transform, $required, $validate))->ask();
  }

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
   *
   * @return bool|null
   *   TRUE once a key continues, or NULL when the widget is cancelled.
   *
   * @prompty-module pause
   */
  public static function pause(
    string $label,
    string $description = '',
    string $help = '',
    bool $enter_only = FALSE,
    bool $erase = FALSE,
  ): ?bool {
    $r = static::instance()->runtime;

    return (new PromptyPauseControl($r, new PromptyStepContext($r->text), $label, $description, $help, $enter_only, $erase))->ask();
  }

  /**
   * Runs an action and reports how it went.
   *
   * While the action runs, the label is drawn with a spinner. Once it returns,
   * the label, the hint, any detail lines and a result line replace the
   * spinner. The spinner animates when a child process can be forked to draw
   * it, and shows 1 static frame otherwise.
   *
   * Without a live terminal - non-interactive, ANSI off, or output that is not
   * a terminal - nothing is printed while the action runs. The label, with
   * its final symbol, and the rest are printed after it. A streamed task, and
   * a task inside a streamed task's action, print the label before the
   * action, since a stream prints each line as it arrives.
   *
   * An exception from the action draws the failure line, then is rethrown.
   *
   * @param string $label
   *   The task label shown to the user.
   * @param callable $action
   *   The work to run. It returns FALSE on failure, and any other value on
   *   success. A list of strings is drawn as detail lines under the label.
   * @param string|callable $hint
   *   Optional dim line under the label, or a callable that receives the
   *   action's return value and returns the line. A callable is not called
   *   when the action throws.
   * @param string|callable $success
   *   The result line on success, or a callable that receives the action's
   *   return value and returns the line. '' draws the 'done' label.
   * @param string|callable $failure
   *   The result line on failure, or a callable that receives the action's
   *   return value, or the exception it threw, and returns the line. '' draws
   *   the exception message, or the 'failed' label when there is none.
   * @param bool $stream
   *   Draw what the action writes instead of a spinner: 'echo' and 'print'
   *   output, child process output passed through PHP's output layer, such as
   *   from passthru(), and Prompty output while a stream or callable target
   *   is configured. Each line is drawn dim and indented under the label. A
   *   live terminal shows the last lines in a window that collapses into the
   *   result on success and expands into the full output on failure.
   *
   * @return mixed
   *   The action's return value.
   *
   * @throws \UnexpectedValueException
   *   When a $hint, $success or $failure callable returns anything other than
   *   a string.
   *
   * @prompty-module tasks
   */
  public static function task(
    string $label,
    callable $action,
    string|callable $hint = '',
    string|callable $success = '',
    string|callable $failure = '',
    bool $stream = FALSE,
  ): mixed {
    $r = static::instance()->runtime;

    return (new PromptyTask($r, new PromptyStepContext($r->text), $label, $action, $hint, $success, $failure, $stream))->run();
  }

  /**
   * Starts a flow, returning the builder that declares and runs its steps.
   *
   * @return \AlexSkrypnyk\Prompty\PromptyFlow
   *   An empty flow.
   *
   * @prompty-module flow
   */
  public static function flow(): PromptyFlow {
    // The instance is looked up when the flow runs, because it can be replaced
    // after the flow is built.
    return new PromptyFlow(static fn(array $steps, array $options): ?array => (new PromptyFlowRunner(static::instance()->runtime))->runSteps($steps, $options));
  }

  /**
   * Prints a table.
   *
   * Columns take the width of their widest cell. When the table is wider
   * than the terminal, the widest column shrinks and its cells wrap. A cell
   * may hold a newline to start another line.
   *
   * @param array<mixed> $rows
   *   The rows. A row is a list of cells, or a string drawn as a section row
   *   that spans every column. A cell is a string, an integer or a float.
   * @param array<mixed> $headers
   *   The header cells, or [] for no header row.
   *
   * @throws \InvalidArgumentException
   *   When a row is neither a list of cells nor a string, or a cell is not a
   *   string, an integer or a float.
   *
   * @prompty-module table-box
   */
  public static function table(array $rows, array $headers = []): void {
    $r = static::instance()->runtime;
    $lines = (new PromptyTable($r->settings, $r->terminal, $r->text, $r->style, $r->layout))->lines($rows, $headers);

    if ($lines === []) {
      return;
    }

    $r->output->printLines($lines);
  }

  /**
   * Prints content in a box, under an optional title.
   *
   * The box is as wide as its widest line, up to the terminal width. A line
   * wider than that wraps, and its further rows keep its leading spaces.
   *
   * @param string $content
   *   The text in the box. A newline starts another line.
   * @param string $title
   *   The title drawn above the content and underlined, or '' for none.
   *
   * @prompty-module table-box
   */
  public static function box(string $content, string $title = ''): void {
    $r = static::instance()->runtime;
    $r->output->printLines((new PromptyBox($r->settings, $r->terminal, $r->text, $r->style, $r->layout))->lines($content, $title));
  }

}
