<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks the user for 1 answer.
 *
 * Holds what every control shares: the answer given without input, the
 * transform, the required, limit and validate checks, the key loop, and the
 * lines around the control's own input. The constructor of a control checks its
 * arguments and sets $given.
 *
 * The step context answers every question about the flow.
 *
 * @template T of string|int|bool|list<string>
 *
 * @phpstan-type PromptySharedArguments array{
 *   description?: string,
 *   help?: string,
 *   discovered?: mixed,
 *   transform?: callable|null,
 *   required?: bool|string,
 *   validate?: callable|null,
 *   timeout?: int|null,
 * }
 *
 * @prompty-module input
 * @prompty-internal
 */
abstract class PromptyControl {

  /**
   * What the control shares with the rest of the library.
   */
  protected PromptyRuntime $runtime;

  /**
   * Makes text printable, measures it and wraps it.
   */
  protected PromptyText $text;

  /**
   * Applies the configured colors, symbols and labels.
   */
  protected PromptyStyle $style;

  /**
   * Reads the keys that answer.
   */
  protected PromptyKeyReader $reader;

  /**
   * The label as given, which error messages name the control by.
   */
  protected string $label;

  /**
   * The label as drawn, printable and with the step number.
   */
  protected string $drawnLabel;

  /**
   * The description drawn below the label, or '' for none.
   */
  protected string $description;

  /**
   * The help drawn below the input, or '' for none.
   */
  protected string $help;

  /**
   * The value that answers without input, or NULL for none.
   */
  protected mixed $discovered;

  /**
   * The input that $discovered supplies, or NULL when there is none.
   *
   * @var T|null
   */
  protected string|int|bool|array|null $given = NULL;

  /**
   * Changes the answer before it is checked, or NULL.
   */
  protected ?\Closure $transform;

  /**
   * TRUE or a message to reject an empty answer, or FALSE to allow one.
   */
  protected bool|string $required;

  /**
   * Checks the answer, or NULL.
   */
  protected ?\Closure $validate;

  /**
   * Seconds to wait for the first key, or 0 to wait forever.
   */
  protected int $timeout;

  /**
   * Seconds left before the default answers, or 0 when none are counted.
   */
  protected int $secondsLeft = 0;

  /**
   * The context of the step, or a neutral one outside a flow.
   */
  protected PromptyStepContext $context;

  /**
   * The nesting depth in the flow.
   */
  protected int $depth;

  /**
   * Tracks which depth levels have continuing siblings.
   *
   * @var array<int, bool>
   */
  protected array $open;

  /**
   * Opens the input in the editor of the user, or NULL when it is off.
   */
  protected ?PromptyEditor $editor = NULL;

  /**
   * Why the last submitted answer was rejected, or NULL.
   */
  protected ?string $error = NULL;

  /**
   * Whether the answer was typed on a line, which stays on screen.
   */
  protected bool $isTyped = FALSE;

  /**
   * Constructs a control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param string $description
   *   The description, or '' for none.
   * @param string $help
   *   The help, or '' for none.
   * @param mixed $discovered
   *   The value that answers without input. NULL takes the one of the step.
   * @param callable|null $transform
   *   Receives the answer and returns the one to use.
   * @param bool|string $required
   *   TRUE or a message to reject an empty answer.
   * @param callable|null $validate
   *   Receives the answer and the flow results, and returns NULL or an error.
   * @param int|null $timeout
   *   Seconds to wait for the first key, or NULL for the configured number. 0
   *   waits forever.
   *
   * @throws \InvalidArgumentException
   *   When $timeout is negative.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    string $description = '',
    string $help = '',
    #[\SensitiveParameter] mixed $discovered = NULL,
    ?callable $transform = NULL,
    bool|string $required = FALSE,
    ?callable $validate = NULL,
    ?int $timeout = NULL,
  ) {
    $this->runtime = $runtime;
    $this->text = $runtime->text;
    $this->style = $runtime->style;
    $this->reader = new PromptyKeyReader($runtime);
    $this->context = $context;
    $this->label = $label;
    $this->drawnLabel = $context->label($label);
    $this->description = $description;
    $this->help = $help;
    $this->discovered = $discovered ?? $context->discovered();
    $this->transform = $transform === NULL ? NULL : $transform(...);
    $this->required = $required;
    $this->validate = $validate === NULL ? NULL : $validate(...);
    $this->timeout = $timeout ?? $runtime->settings->current()->timeout;
    PromptyConfig::assertTimeout($this->timeout, $this->text->printable($label));
    $this->depth = $context->depth();
    $this->open = $context->open();
  }

  /**
   * Returns the input the control holds now, before the transform.
   *
   * @return T
   *   The input.
   */
  abstract protected function input(): string|int|bool|array;

  /**
   * Checks whether the input can be submitted, before the transform.
   *
   * @return string|null
   *   The error message, or NULL when input() returns an answer. NULL by
   *   default, since most controls only hold valid input.
   */
  protected function inputError(): ?string {
    return NULL;
  }

  /**
   * Applies a key that does not submit the answer.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   Whether the control has to be drawn again.
   */
  abstract protected function press(string $key): bool;

  /**
   * Applies pasted text, which never submits the answer.
   *
   * @param string $text
   *   The text as the terminal sent it.
   *
   * @return bool
   *   Whether the control has to be drawn again. FALSE by default, since only
   *   a control that takes text accepts a paste.
   */
  protected function paste(#[\SensitiveParameter] string $text): bool {
    return FALSE;
  }

  /**
   * Takes the text that the editor saved as the input.
   *
   * @param string $text
   *   The text as the editor saved it. Only a control that sets $editor
   *   receives one.
   *
   * @codeCoverageIgnore
   */
  protected function replaceInput(#[\SensitiveParameter] string $text): void {
  }

  /**
   * Applies the transform to an input.
   *
   * @param T $input
   *   The input.
   *
   * @return T
   *   The answer.
   */
  abstract protected function transformed(#[\SensitiveParameter] mixed $input): string|int|bool|array;

  /**
   * Returns the text that shows an answer.
   *
   * @param T $answer
   *   The answer.
   *
   * @return string
   *   The answer when it is text, or ''.
   */
  protected function display(#[\SensitiveParameter] mixed $answer): string {
    return is_string($answer) ? $answer : '';
  }

  /**
   * Returns what a rejection reports as the answer.
   *
   * @param T $answer
   *   The rejected answer.
   *
   * @return string|int|bool|list<string>
   *   The value that exception messages quote.
   */
  protected function reported(#[\SensitiveParameter] mixed $answer): string|int|bool|array {
    return $answer;
  }

  /**
   * Returns the text that shows the input when the user cancels.
   */
  protected function displayInput(): string {
    return $this->display($this->input());
  }

  /**
   * Renders the lines the user edits, between the description and the error.
   *
   * @return array<int, string>
   *   The lines.
   */
  abstract protected function inputLines(): array;

  /**
   * Returns the keys the legend lists, without the back key.
   *
   * @return list<string>
   *   What each key does, after the key. A blank entry is left out.
   */
  protected function legendKeys(): array {
    return [$this->style->label('legend_enter')];
  }

  /**
   * Returns a legend entry that starts with a symbol.
   *
   * @param string $action
   *   The label name after 'legend_'.
   * @param string $symbol
   *   The symbol name after 'legend_'.
   *
   * @return string
   *   The entry, or '' when the label is empty.
   */
  protected function legendKey(string $action, string $symbol): string {
    $label = $this->style->label('legend_' . $action);

    return $label === '' ? '' : $this->style->symbol('legend_' . $symbol) . ' ' . $label;
  }

  /**
   * Renders the keys the control accepts, drawn like help.
   *
   * An entry with a blank label is left out. The editor key follows the keys of
   * the control, and only where it opens an editor. The back key is last, and
   * only where it steps back.
   *
   * @return array<int, string>
   *   The lines, or none when the legend is off.
   */
  protected function legendLines(): array {
    $config = $this->runtime->settings->current();

    if (!$config->showLegend) {
      return [];
    }

    $keys = $this->legendKeys();

    if ($this->editor?->isAvailable()) {
      $keys[] = $this->style->label('legend_editor');
    }

    $back = $this->style->label('legend_back');

    if ($back !== '' && $this->canStepBack()) {
      $keys[] = str_replace('-', '+', $config->backKey) . ' ' . $back;
    }

    $keys = array_filter($keys, static fn(string $key): bool => trim($key) !== '');

    return $this->runtime->layout->help(implode(' ' . $this->style->symbol('legend_separator') . ' ', $keys), $this->depth, $this->open);
  }

  /**
   * Returns the text that the discovered value supplies.
   *
   * @param string $default
   *   The text that takes the place of a blank discovered value.
   *
   * @return string|null
   *   The text, or NULL when there is no discovered value.
   *
   * @throws \InvalidArgumentException
   *   When the discovered value has no text, such as an array.
   */
  protected function givenText(#[\SensitiveParameter] string $default): ?string {
    if ($this->discovered === NULL) {
      return NULL;
    }

    $text = trim($this->text->printable($this->discoveredText()));

    return $text === '' ? $default : $text;
  }

  /**
   * Casts the discovered value to text.
   *
   * @return string
   *   The text, which can hold control characters.
   *
   * @throws \InvalidArgumentException
   *   When the value has no text, such as an array.
   */
  protected function discoveredText(): string {
    if (!is_scalar($this->discovered) && !$this->discovered instanceof \Stringable) {
      throw new \InvalidArgumentException($this->text->printable(sprintf('Discovered value "%s" for "%s" is not valid. Use text.', get_debug_type($this->discovered), $this->label)));
    }

    return (string) $this->discovered;
  }

  /**
   * Answers with the discovered value, or asks the user.
   *
   * When no input is read, the default answers in place of the user.
   *
   * @return T|null
   *   The answer, or NULL when the user cancels or steps back.
   *
   * @throws \InvalidArgumentException
   *   When the discovered value or the default is not a valid answer.
   */
  public function ask(): string|int|bool|array|null {
    $input = $this->given ?? ($this->runtime->settings->current()->isInteractive ? NULL : $this->input());
    $answer = NULL;

    // Checked before raw mode is entered, so a rejected value cannot leave the
    // terminal unrestored.
    if ($input !== NULL) {
      $answer = $this->answerWith($input);
    }

    $is_owner = $this->runtime->terminal->begin($this->runtime->isReadingTerminal());

    try {
      return $answer === NULL ? $this->readAnswer() : $this->accept($answer, 0);
    }
    finally {
      if ($is_owner) {
        $this->runtime->terminal->finish();
      }
    }
  }

  /**
   * Returns the answer for an input that no key submitted.
   *
   * @param T $input
   *   The input.
   *
   * @return T
   *   The answer after the transform.
   *
   * @throws \InvalidArgumentException
   *   When the answer is not valid.
   */
  protected function answerWith(#[\SensitiveParameter] mixed $input): string|int|bool|array {
    $answer = $this->transformed($input);
    $this->assertAnswer($answer);

    return $answer;
  }

  /**
   * Draws the control and reads keys until the user submits or leaves.
   *
   * With a timeout, the seconds are counted down until the first key. When
   * none arrives, the control answers as if no input was read.
   *
   * @return T|null
   *   The answer, or NULL when the user cancels or steps back.
   *
   * @throws \InvalidArgumentException
   *   When the time is up and the default is not a valid answer.
   */
  protected function readAnswer(): string|int|bool|array|null {
    if ($this->runtime->settings->current()->isPlain) {
      return $this->readTyped();
    }

    $rows = 0;

    if ($this->timeout > 0) {
      $has_key = $this->reader->waitForKey($this->timeout, function (int $seconds) use (&$rows): void {
        $this->secondsLeft = $seconds;
        $rows = $this->runtime->output->redraw($rows, $this->activeLines());
      });
      $this->secondsLeft = 0;

      if (!$has_key) {
        if ($this->isAsking()) {
          $this->context->recordAsked();
        }

        // Erased first, so a rejected default leaves the same rows as it does
        // when no input is read.
        $this->runtime->output->clearRows($rows);

        return $this->accept($this->answerWith($this->input()), 0);
      }
    }

    $rows = $this->runtime->output->redraw($rows, $this->activeLines());

    while (TRUE) {
      if ($this->isAsking()) {
        $this->context->recordAsked();
      }

      $key = $this->reader->readKey();

      if ($this->canStepBack() && $this->context->requestBack($key)) {
        return NULL;
      }

      if (in_array($key, ['ctrl-c', 'escape', 'eof'], TRUE)) {
        $this->runtime->output->redraw($rows, $this->cancelledLines());

        return NULL;
      }

      if ($key === 'paste') {
        if (!$this->paste($this->reader->pasted())) {
          continue;
        }
      }
      elseif ($this->isSubmitted($key)) {
        try {
          $answer = $this->submitted();
        }
        catch (\Throwable $throwable) {
          try {
            $this->abandon($rows);
          }
          catch (\Throwable) {
            // The exception of the callback matters more than a failed redraw.
          }

          throw $throwable;
        }

        if ($answer !== NULL) {
          return $this->accept($answer, $rows);
        }
      }
      elseif ($key === PromptyEditor::KEY && $this->editor?->isAvailable()) {
        // The editor would run the rest of a paste as its commands.
        if ($this->reader->isKeyPending()) {
          continue;
        }

        $this->runtime->output->clearRows($rows);
        $rows = 0;
        $input = $this->displayInput();
        $text = $this->editor->open($input);

        if ($text !== NULL) {
          $this->replaceInput($text);

          if ($this->displayInput() !== $input) {
            $this->error = NULL;
          }
        }
      }
      // A back key with no step to reopen does nothing, also when the control
      // has another use for it.
      elseif ($key === $this->runtime->settings->current()->backKey || !$this->press($key)) {
        continue;
      }

      $rows = $this->runtime->output->redraw($rows, $this->activeLines());
    }
  }

  /**
   * Leaves the screen as it is when a callback throws for a typed input.
   *
   * @param int $rows
   *   The terminal rows the control occupies.
   */
  protected function abandon(int $rows): void {
  }

  /**
   * Returns the answer for an input the user submits, or sets the error.
   *
   * @param T|null $input
   *   The input, or NULL for the one the control holds.
   *
   * @return T|null
   *   The answer after the transform, or NULL when it is rejected.
   */
  protected function submitted(#[\SensitiveParameter] mixed $input = NULL): string|int|bool|array|null {
    if ($input === NULL) {
      $this->error = $this->inputError();

      if ($this->error !== NULL) {
        return NULL;
      }

      $input = $this->input();
    }

    $answer = $this->transformed($input);
    $this->error = $this->check($answer);

    if ($this->error !== NULL) {
      return NULL;
    }

    $this->context->recordInput($input);

    return $answer;
  }

  /**
   * Prints the question once and reads lines until one answers or leaves.
   *
   * An empty line answers with the default. A rejected line is followed by its
   * error and the last line of the question.
   *
   * @return T|null
   *   The answer, or NULL when the user cancels or steps back.
   *
   * @throws \InvalidArgumentException
   *   When the time is up and the default is not a valid answer.
   */
  protected function readTyped(): string|int|bool|array|null {
    $output = $this->runtime->output;
    $output->printLines($this->questionLines());
    $timeout = $this->timeout;
    // A flow that reads keys can call a widget in plain mode from a callback.
    $is_suspended = $this->runtime->terminal->suspend();

    try {
      while (TRUE) {
        if ($this->isAsking()) {
          $this->context->recordAsked();
        }

        $line = $this->readLine($timeout);
        $timeout = 0;

        if ($line === FALSE) {
          return $this->accept($this->answerWith($this->input()), 0);
        }

        // Control characters left in a line, such as those of an arrow key, are
        // not an answer.
        $line = $line === NULL ? NULL : $this->printableLine($line);

        if ($line === NULL || $this->isCommand('cancel', $line)) {
          $output->printLines([$this->style->label('cancelled'), '']);

          return NULL;
        }

        if ($this->isCommand('back', $line)) {
          if ($this->context->requestBack($this->runtime->settings->current()->backKey)) {
            $output->printLines(['']);

            return NULL;
          }

          $this->error = $this->style->label('plain_no_back');
        }
        else {
          $input = $line === '' ? NULL : $this->parseLine($line);
          $answer = $line === '' || $input !== NULL ? $this->submitted($input) : NULL;

          if ($answer !== NULL) {
            $this->isTyped = TRUE;

            return $this->accept($answer, 0);
          }
        }

        $output->printLines($this->runtime->layout->error($this->error, $this->depth, $this->open));
      }
    }
    finally {
      if ($is_suspended) {
        $this->runtime->terminal->resume();
      }
    }
  }

  /**
   * Prints the last line of the question and reads the line after it.
   *
   * @param int $timeout
   *   Seconds to wait for the line, or 0 to wait forever.
   *
   * @return string|false|null
   *   The line, NULL when the input has ended, or FALSE when the time is up.
   */
  protected function readLine(int $timeout): string|false|null {
    // The rest of a paste would answer a question that nobody has read.
    $this->discardInput();
    $default = $this->defaultText();
    $this->runtime->output->write($this->promptText() . ($default === '' ? '' : ' [' . $default . ']') . ': ');

    $has_line = $timeout === 0 || $this->reader->waitForKey($timeout, static function (): void {});
    $line = $has_line ? $this->reader->readLine() : FALSE;

    if (!$has_line) {
      $this->discardInput();
    }

    // The terminal ends the row only when it shows a typed newline.
    if (!is_string($line) || !$this->isEchoed()) {
      $this->runtime->output->write(PHP_EOL);
    }

    return $line;
  }

  /**
   * Drops the pending input of the terminal, and leaves any other input alone.
   */
  protected function discardInput(): void {
    if ($this->runtime->input() === NULL) {
      $this->runtime->terminal->discardInput();
    }
  }

  /**
   * Removes the control characters from a typed line.
   *
   * @param string $line
   *   The line as read.
   *
   * @return string
   *   The printable line.
   */
  protected function printableLine(#[\SensitiveParameter] string $line): string {
    return $this->text->printable($line);
  }

  /**
   * Checks whether the terminal shows what is typed.
   *
   * @return bool
   *   FALSE when the input is not a terminal.
   */
  protected function isEchoed(): bool {
    return stream_isatty($this->runtime->input() ?? STDIN);
  }

  /**
   * Checks whether a line is a command instead of an answer.
   *
   * @param string $name
   *   The label name after 'plain_': 'cancel' or 'back'.
   * @param string $line
   *   The line.
   *
   * @return bool
   *   TRUE when it is. A blank label turns the command off, and so does a blank
   *   back key for 'back'.
   */
  protected function isCommand(string $name, #[\SensitiveParameter] string $line): bool {
    $command = $this->style->label('plain_' . $name);

    return $command !== '' && trim($line) === $command && ($name !== 'back' || $this->runtime->settings->current()->backKey !== '');
  }

  /**
   * Reads the input from a typed line.
   *
   * @param string $line
   *   The line, printable and not empty.
   *
   * @return T|null
   *   The input, or NULL after setting the error. By default it is the line, or
   *   '' for a line of spaces, which is how a default is cleared.
   */
  protected function parseLine(#[\SensitiveParameter] string $line): string|int|bool|array|null {
    // @phpstan-ignore return.type
    return trim($line) === '' ? '' : $line;
  }

  /**
   * Returns what the last line of the question asks for in plain mode.
   */
  protected function promptText(): string {
    return $this->style->label('plain_text');
  }

  /**
   * Returns the text that shows what an empty line answers with.
   *
   * @return string
   *   The text, or '' for none.
   */
  protected function defaultText(): string {
    return $this->display($this->input());
  }

  /**
   * Renders the question of plain mode, without its last line.
   *
   * @return list<string>
   *   The lines.
   */
  protected function questionLines(): array {
    $texts = [$this->help, $this->timeout === 0 ? '' : sprintf($this->style->label('timeout'), $this->timeout)];

    if ($this->runtime->settings->current()->showLegend) {
      foreach ($this->context->canStepBack() ? ['cancel', 'back'] : ['cancel'] as $name) {
        $command = $this->style->label('plain_' . $name);
        $texts[] = $command === '' ? '' : sprintf($this->style->label('plain_' . $name . '_hint'), $command);
      }
    }

    return [
      ...$this->runtime->layout->label($this->drawnLabel, 'active', 'cyan', $this->depth, $this->open),
      ...$this->textLines($this->description),
      ...$this->choiceLines(),
      ...array_merge(...array_map($this->textLines(...), $texts)),
    ];
  }

  /**
   * Renders what can be answered in plain mode, below the description.
   *
   * @return list<string>
   *   The lines, or none by default.
   */
  protected function choiceLines(): array {
    return [];
  }

  /**
   * Renders text of the question in plain mode.
   *
   * @param string $content
   *   The text. A newline starts another line.
   *
   * @return list<string>
   *   The lines, or none for an empty text.
   */
  protected function textLines(string $content): array {
    return $content === '' ? [] : $this->runtime->layout->body($content, 'dim', $this->depth, $this->open, TRUE);
  }

  /**
   * Draws a valid answer and returns it.
   *
   * @param T $answer
   *   The answer.
   * @param int $rows
   *   The terminal rows the control occupies.
   *
   * @return T|null
   *   The answer, or NULL when it cancels.
   */
  protected function accept(#[\SensitiveParameter] mixed $answer, int $rows): string|int|bool|array|null {
    $is_cancelling = $this->isCancelling($answer);

    // A cancelling answer ends the flow, so later steps' conditions stay
    // unevaluated.
    if (!$is_cancelling) {
      $this->open = $this->context->settle($answer);
    }

    $this->runtime->output->redraw($rows, $this->isTyped ? [''] : $this->completedLines($answer));

    return $is_cancelling ? NULL : $answer;
  }

  /**
   * Checks whether keys answer a question the step can be reopened for.
   */
  protected function isAsking(): bool {
    return TRUE;
  }

  /**
   * Checks whether the back key reopens an earlier step.
   */
  protected function canStepBack(): bool {
    return $this->context->canStepBack();
  }

  /**
   * Checks whether a key submits the input.
   *
   * @param string $key
   *   A key name returned by readKey().
   *
   * @return bool
   *   TRUE for Enter.
   */
  protected function isSubmitted(string $key): bool {
    return $key === 'enter';
  }

  /**
   * Checks whether a valid answer cancels.
   *
   * @param T $answer
   *   The answer.
   *
   * @return bool
   *   FALSE, since an answer does not cancel by default.
   */
  protected function isCancelling(#[\SensitiveParameter] mixed $answer): bool {
    return FALSE;
  }

  /**
   * Returns the tree prefix of a line with no content.
   */
  protected function prefix(): string {
    return $this->runtime->layout->blank($this->depth, $this->open);
  }

  /**
   * Returns the tree prefix of a line with content.
   */
  protected function gutter(): string {
    return $this->runtime->layout->gutter($this->depth, $this->open);
  }

  /**
   * Renders the control while it waits for input.
   *
   * @return array<int, string>
   *   The lines.
   */
  protected function activeLines(): array {
    return [
      ...$this->runtime->layout->label($this->drawnLabel, 'active', 'cyan', $this->depth, $this->open),
      ...$this->descriptionLines(),
      ...$this->inputLines(),
      ...$this->runtime->layout->error($this->error, $this->depth, $this->open),
      ...$this->runtime->layout->help($this->help, $this->depth, $this->open),
      ...$this->countdownLines(),
      ...$this->legendLines(),
      $this->prefix(),
    ];
  }

  /**
   * Renders the seconds left before the default answers.
   *
   * @return array<int, string>
   *   The lines, or none when no seconds are counted or the label is empty.
   */
  protected function countdownLines(): array {
    return $this->secondsLeft === 0 ? [] : $this->runtime->layout->help(sprintf($this->style->label('timeout'), $this->secondsLeft), $this->depth, $this->open);
  }

  /**
   * Renders the description, or the line that takes its place.
   *
   * @return array<int, string>
   *   The lines.
   */
  protected function descriptionLines(): array {
    return $this->description === '' ? [$this->prefix()] : $this->runtime->layout->description($this->description, $this->depth, $this->open);
  }

  /**
   * Renders the control once it is answered.
   *
   * @param T $answer
   *   The answer.
   *
   * @return array<int, string>
   *   The lines.
   */
  protected function completedLines(#[\SensitiveParameter] mixed $answer): array {
    return $this->runtime->layout->completed($this->drawnLabel, $this->display($answer), $this->depth, $this->open);
  }

  /**
   * Renders the control once the user cancels.
   *
   * @return array<int, string>
   *   The lines.
   */
  protected function cancelledLines(): array {
    return $this->runtime->layout->cancelled($this->drawnLabel, $this->displayInput(), $this->depth, $this->open);
  }

  /**
   * Calls the transform.
   *
   * The transform is caller code that can run while the terminal is in raw
   * mode, so the terminal is restored before any exception leaves the control.
   *
   * @param T $input
   *   The input.
   *
   * @return mixed
   *   What the transform returns, or $input when there is no transform.
   */
  protected function runTransform(#[\SensitiveParameter] mixed $input): mixed {
    if (!$this->transform instanceof \Closure) {
      return $input;
    }

    try {
      return ($this->transform)($input);
    }
    catch (\Throwable $throwable) {
      $this->runtime->terminal->restore();

      throw $throwable;
    }
  }

  /**
   * Applies the transform to a string.
   *
   * @param T $input
   *   The input.
   *
   * @return string
   *   The transformed string.
   *
   * @throws \UnexpectedValueException
   *   When the transform returns anything other than a string.
   */
  protected function transformString(#[\SensitiveParameter] mixed $input): string {
    $answer = $this->runTransform($input);

    if (!is_string($answer)) {
      $this->rejectTransformed(get_debug_type($answer), 'a string');
    }

    return $answer;
  }

  /**
   * Rejects a transformed answer of the wrong type.
   *
   * @param string $actual
   *   A description of what the transform returned.
   * @param string $expected
   *   A description of the type the control answers with.
   *
   * @throws \UnexpectedValueException
   *   Always.
   */
  protected function rejectTransformed(string $actual, string $expected): never {
    $this->runtime->terminal->restore();

    throw new \UnexpectedValueException($this->text->printable(sprintf('Transform for "%s" returned %s. A transform returns %s, the type the widget answers with.', $this->label, $actual, $expected)));
  }

  /**
   * Checks how many entries an answer has.
   *
   * @param T $answer
   *   The answer.
   *
   * @return string|null
   *   The error message, or NULL when the control sets no limit or the answer
   *   is within it.
   */
  protected function limitError(#[\SensitiveParameter] mixed $answer): ?string {
    return NULL;
  }

  /**
   * Checks an answer against the required setting, limits and validator.
   *
   * The validator is caller code that can run while the terminal is in raw
   * mode, so the terminal is restored before any exception leaves the control.
   *
   * An empty answer to a required control is rejected first, then an answer
   * outside the limits. The validator only receives answers that pass both.
   *
   * @param T $answer
   *   The answer.
   *
   * @return string|null
   *   The trimmed error message, or NULL when the answer is valid. A message
   *   with no printable text counts as valid.
   *
   * @throws \UnexpectedValueException
   *   When the validator returns neither NULL nor a string.
   */
  protected function check(#[\SensitiveParameter] mixed $answer): ?string {
    $is_empty = is_array($answer) ? $answer === [] : is_string($answer) && trim($answer) === '';

    try {
      if ($this->required !== FALSE && $is_empty) {
        $error = $this->requiredError();
      }
      elseif (($error = $this->limitError($answer)) === NULL && $this->validate instanceof \Closure) {
        $error = ($this->validate)($answer, $this->context->results());

        if ($error !== NULL && !is_string($error)) {
          throw new \UnexpectedValueException($this->text->printable(sprintf('Validator for "%s" returned %s. A validator returns NULL for a valid answer or an error message string.', $this->label, get_debug_type($error))));
        }

        $error = $error === NULL || trim($this->text->printable($error)) === '' ? NULL : trim($error);
      }

      if ($error !== NULL) {
        $this->runtime->reportInvalid($this->label, $this->reported($answer), $error);
      }
    }
    catch (\Throwable $throwable) {
      $this->runtime->terminal->restore();

      throw $throwable;
    }

    return $error;
  }

  /**
   * Reports an input that has no answer to the onInvalid() handler.
   *
   * @param string $input
   *   The input as typed.
   * @param string $error
   *   The error message.
   *
   * @return string
   *   The error message.
   */
  protected function rejectInput(#[\SensitiveParameter] string $input, string $error): string {
    try {
      $this->runtime->reportInvalid($this->label, $input, $error);
    }
    catch (\Throwable $throwable) {
      $this->runtime->terminal->restore();

      throw $throwable;
    }

    return $error;
  }

  /**
   * Returns the message for an empty answer to a required control.
   */
  protected function requiredError(): string {
    // A blank message would read as no error, so it takes the label.
    return is_string($this->required) && trim($this->text->printable($this->required)) !== '' ? trim($this->required) : $this->style->label('required');
  }

  /**
   * Rejects an empty or invalid answer that was given without input.
   *
   * The rejected answer is drawn with its error message before the exception
   * is thrown.
   *
   * @param T $answer
   *   The answer.
   *
   * @throws \InvalidArgumentException
   *   When the answer is required and empty, is outside the limits, or the
   *   validator returns an error message.
   */
  protected function assertAnswer(#[\SensitiveParameter] mixed $answer): void {
    $error = $this->check($answer);

    if ($error === NULL) {
      return;
    }

    $value = $this->reported($answer);
    // A list is shown in the comma-separated form a variable supplies it in.
    $value = match (TRUE) {
      is_bool($value) => $value ? 'true' : 'false',
      is_array($value) => implode(',', $value),
      default => $value,
    };

    $this->runtime->output->printLines($this->runtime->layout->failed($this->drawnLabel, $this->display($answer), $error, $this->depth, $this->open));

    $this->runtime->throwDrawn(new \InvalidArgumentException($this->text->printable(sprintf('%s value "%s" for "%s" is not valid. %s', $this->discovered !== NULL ? 'Discovered' : 'Default', $value, $this->label, $error))));
  }

}
