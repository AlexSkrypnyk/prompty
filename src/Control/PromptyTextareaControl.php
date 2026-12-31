<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for text with several lines.
 *
 * Enter starts a new line, so another key submits the answer.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module textarea
 * @prompty-requires input
 * @prompty-internal
 *
 * @extends \AlexSkrypnyk\Prompty\PromptyControl<string>
 */
class PromptyTextareaControl extends PromptyControl {

  /**
   * The key that submits the answer.
   */
  protected const SUBMIT_KEY = 'ctrl-d';

  /**
   * The text typed so far.
   */
  protected PromptyTextareaBuffer $buffer;

  /**
   * The rows of text drawn at once.
   */
  protected int $rows;

  /**
   * The index of the first row drawn.
   */
  protected int $first = 0;

  /**
   * The line that ends the text in plain mode.
   */
  protected const string LAST_LINE = '.';

  /**
   * Constructs a textarea control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param string $default
   *   The text to start from, and the answer when no input is read.
   * @param string $placeholder
   *   The text shown while the input is empty.
   * @param int $rows
   *   The rows of text to draw at once.
   * @param bool $editor
   *   Whether a key opens the text in the editor of the user.
   * @param mixed ...$shared
   *   The arguments after the label that PromptyControl takes, by name.
   *
   * @throws \InvalidArgumentException
   *   When $rows is below 1.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    #[\SensitiveParameter] string $default = '',
    string $placeholder = '',
    int $rows = 5,
    bool $editor = FALSE,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    /** @var PromptySharedArguments $shared */
    parent::__construct($runtime, $context, $label, ...$shared);

    if ($rows < 1) {
      throw new \InvalidArgumentException($this->text->printable(sprintf('Rows %d for "%s" is not valid. Use 1 or more rows to show at once.', $rows, $label)));
    }

    $this->rows = $rows;
    $this->editor = $editor ? new PromptyEditor($runtime) : NULL;
    /** @var string $default */
    $default = $context->previous($default, is_string(...));
    $default = $this->text->printableLines($default);
    // An answer replayed by stepping back is edited, not replaced.
    $this->buffer = new PromptyTextareaBuffer($this->text, $this->style, $default, $this->text->printable($placeholder), !$context->hasPrevious(is_string(...)));

    if ($this->discovered !== NULL) {
      /** @var int|float|string|bool $discovered */
      $discovered = $this->discovered;
      $given = $this->text->printableLines((string) $discovered);
      $this->given = trim($given) === '' ? $default : $given;
    }
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return $this->text->printableLines($this->buffer->contents());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    if ($key === 'up' || $key === 'down') {
      $this->buffer->moveRow($key === 'up' ? -1 : 1, $this->columns());

      return TRUE;
    }

    $previous = $this->buffer->contents();
    $this->buffer->edit($key);

    if ($this->buffer->contents() !== $previous) {
      $this->error = NULL;
    }

    return !$this->buffer->isCharacterPending();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function paste(#[\SensitiveParameter] string $text): bool {
    if (!$this->buffer->paste($text)) {
      return FALSE;
    }

    $this->error = NULL;

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function replaceInput(#[\SensitiveParameter] string $text): void {
    $this->buffer->replace($this->text->printableLines($text));
  }

  /**
   * {@inheritdoc}
   *
   * @param string $input
   *   The input.
   */
  #[\Override]
  protected function transformed(#[\SensitiveParameter] mixed $input): string {
    return $this->text->printableLines($this->transformString($input));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function isSubmitted(string $key): bool {
    return $key === static::SUBMIT_KEY;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function canStepBack(): bool {
    // A back key that is also the submit key submits.
    return $this->runtime->settings->current()->backKey !== static::SUBMIT_KEY && parent::canStepBack();
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function choiceLines(): array {
    return $this->textLines($this->buffer->visiblePlaceholder());
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function promptText(): string {
    return $this->style->label('plain_textarea');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function defaultText(): string {
    return str_replace("\n", ' / ', parent::defaultText());
  }

  /**
   * {@inheritdoc}
   *
   * The end of the input ends the text too, once it has a line.
   *
   * @return string|false|null
   *   The lines, or 1 of them alone when it is a command. '' when the first
   *   line ends the text.
   */
  #[\Override]
  protected function readLine(int $timeout): string|false|null {
    $line = parent::readLine($timeout);
    $lines = [];

    while (is_string($line) && trim($line) !== static::LAST_LINE) {
      if ($this->isCommand('cancel', $line) || $this->isCommand('back', $line)) {
        return $line;
      }

      $lines[] = $line;
      $line = $this->reader->readLine();

      if ($line === NULL) {
        $this->runtime->output->write(PHP_EOL);
      }
    }

    if ($lines === []) {
      return is_string($line) ? '' : $line;
    }

    // An empty string stands for the default, which 1 empty line does not.
    return $lines === [''] ? ' ' : implode("\n", $lines);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function printableLine(#[\SensitiveParameter] string $line): string {
    return $this->text->printableLines($line);
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function inputLines(): array {
    $gutter = $this->gutter();

    if ($this->buffer->contents() === '') {
      return $this->text->wrap($gutter, $this->buffer->rendered(), $gutter);
    }

    [$rows, $cursor_row] = $this->buffer->renderedRows($this->columns());
    $hidden = count($rows) - $this->rows;
    $rows = array_map(static fn(string $row): string => $gutter . $row, $rows);

    if ($hidden <= 0) {
      $this->first = 0;

      return $rows;
    }

    $this->first = min(max(min($this->first, $cursor_row), $cursor_row - $this->rows + 1), $hidden);

    // Both rows are drawn while the text scrolls, blank on a side with nothing
    // hidden, so the control keeps its height as the window moves.
    return [
      $this->hiddenLine('scroll_up', $this->first),
      ...array_slice($rows, $this->first, $this->rows),
      $this->hiddenLine('scroll_down', $hidden - $this->first),
    ];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendKeys(): array {
    return [$this->style->label('legend_newline'), $this->style->label('legend_submit')];
  }

  /**
   * {@inheritdoc}
   *
   * The submit key is drawn also when the legend is off, because it differs
   * from the one of every other control.
   */
  #[\Override]
  protected function legendLines(): array {
    if ($this->runtime->settings->current()->showLegend) {
      return parent::legendLines();
    }

    return $this->runtime->layout->help(trim($this->style->label('legend_submit')), $this->depth, $this->open);
  }

  /**
   * Returns the columns that a row of the input can take.
   */
  protected function columns(): int {
    return $this->runtime->terminal->columns() - $this->text->displayWidth($this->gutter());
  }

  /**
   * Renders the row that counts the rows hidden on 1 side.
   *
   * @param string $symbol
   *   The name of the arrow symbol.
   * @param int $hidden
   *   The number of hidden rows.
   *
   * @return string
   *   The row, blank when nothing is hidden.
   */
  protected function hiddenLine(string $symbol, int $hidden): string {
    return $hidden > 0 ? $this->gutter() . $this->style->more($symbol, $hidden) : $this->prefix();
  }

}
