<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Creates and holds what the rest of the library shares.
 *
 * @phpstan-import-type PromptyAnswers from Prompty
 *
 * @prompty-internal
 */
class PromptyRuntime {

  /**
   * Handler called for every answer a check rejects.
   *
   * It belongs to the class, so it applies to a runtime created later too.
   */
  protected static ?\Closure $onInvalid = NULL;

  /**
   * The configuration in force.
   */
  public readonly PromptySettings $settings;

  /**
   * Switches the terminal to raw mode and measures its width.
   */
  public readonly PromptyTerminal $terminal;

  /**
   * Makes text printable, measures it and wraps it.
   */
  public readonly PromptyText $text;

  /**
   * Applies the configured colors, symbols and labels.
   */
  public readonly PromptyStyle $style;

  /**
   * Writes to the output target.
   */
  public readonly PromptyOutput $output;

  /**
   * Renders the rows of a control or a task.
   */
  public readonly PromptyLayout $layout;

  /**
   * Renders the intro and the outro.
   */
  public readonly PromptyBanner $banner;

  /**
   * Renders notes.
   */
  public readonly PromptyNote $note;

  /**
   * The answers of the running flow, or of the last one.
   *
   * @var PromptyAnswers
   */
  public array $results = [];

  /**
   * Whether the running flow has drawn its intro, a step, a section or a note.
   */
  public bool $hasDrawn = FALSE;

  /**
   * Bytes read ahead from the input stream, which the next read returns.
   */
  public string $unread = '';

  /**
   * Input stream for reading keystrokes (NULL = STDIN).
   *
   * @var resource|null
   */
  protected $input;

  /**
   * Exceptions whose failure has been drawn before they were thrown.
   *
   * @var \WeakMap<\Throwable, true>
   */
  protected \WeakMap $drawnFailures;

  /**
   * Constructs a runtime.
   *
   * @param PromptyConfig|null $config
   *   The configuration to start with, or NULL for the defaults.
   */
  public function __construct(?PromptyConfig $config = NULL) {
    $this->settings = new PromptySettings($config ?? new PromptyConfig());
    $this->terminal = new PromptyTerminal($this->settings, $this->write(...));
    $this->text = new PromptyText($this->settings, $this->terminal);
    $this->style = new PromptyStyle($this->settings, $this->text);
    $this->output = new PromptyOutput($this->settings, $this->terminal, $this->text);
    $this->layout = new PromptyLayout($this->settings, $this->text, $this->style);
    $this->banner = new PromptyBanner($this->settings, $this->text, $this->style, $this->layout);
    $this->note = new PromptyNote($this->style, $this->layout);
    $this->drawnFailures = new \WeakMap();
  }

  /**
   * Returns the injected input stream.
   *
   * @return resource|null
   *   The stream, or NULL when keys are read from STDIN.
   */
  public function input() {
    return $this->input;
  }

  /**
   * Checks whether widgets read single keys from STDIN.
   *
   * @return bool
   *   FALSE when no input is read, when a stream is injected, or in plain mode,
   *   which reads lines.
   *
   * @prompty-module input
   */
  public function isReadingTerminal(): bool {
    $config = $this->settings->current();

    return $config->isInteractive && !$config->isPlain && $this->input === NULL;
  }

  /**
   * Reads keys from a stream instead of STDIN.
   *
   * @param resource|null $input
   *   The stream, or NULL for STDIN.
   */
  public function readFrom($input): void {
    $this->input = $input;
    $this->unread = '';
  }

  /**
   * Sets the handler called for every answer a check rejects.
   *
   * @param \Closure|null $handler
   *   Receives the label, the rejected answer and the error message, or NULL
   *   for no handler. An exception it throws replaces the re-prompt or the
   *   rejection of a discovered value.
   */
  public static function onInvalid(?\Closure $handler): void {
    static::$onInvalid = $handler;
  }

  /**
   * Reports an answer that a check rejected to the onInvalid() handler.
   *
   * @param string $label
   *   The control's label.
   * @param string|int|bool|list<string> $answer
   *   The rejected answer, or the mask that stands for it.
   * @param string $error
   *   The error message.
   */
  public function reportInvalid(string $label, #[\SensitiveParameter] string|int|bool|array $answer, string $error): void {
    if (static::$onInvalid instanceof \Closure) {
      (static::$onInvalid)($label, $answer, $error);
    }
  }

  /**
   * Throws an exception whose failure has been drawn, marking it for isDrawn().
   *
   * @param \Throwable $throwable
   *   The exception.
   *
   * @throws \Throwable
   *   Always.
   */
  public function throwDrawn(\Throwable $throwable): never {
    $this->drawnFailures[$throwable] = TRUE;

    throw $throwable;
  }

  /**
   * Checks whether throwDrawn() of this runtime threw an exception.
   *
   * An exception that wraps a drawn one is not drawn itself.
   *
   * @param \Throwable $throwable
   *   The exception.
   *
   * @return bool
   *   TRUE when its failure is on screen.
   */
  public function isDrawn(\Throwable $throwable): bool {
    return isset($this->drawnFailures[$throwable]);
  }

  /**
   * Rejects a call to a method of the public API that the build does not hold.
   *
   * @param string $class
   *   The short name of the class called.
   * @param string $method
   *   The method name.
   * @param array<string, string> $missing
   *   The module of each method the build leaves out, keyed by the lowercase
   *   method name.
   *
   * @throws \BadMethodCallException
   *   When the method is in a module the build leaves out.
   * @throws \Error
   *   When no module has the method.
   */
  public static function rejectCall(string $class, string $method, array $missing): never {
    // PHP matches method names without case.
    $module = $missing[strtolower($method)] ?? NULL;

    if ($module === NULL) {
      throw new \Error(sprintf('Call to undefined method %s::%s().', $class, $method));
    }

    throw new \BadMethodCallException(sprintf('%s::%s() is in the "%s" module, which this build leaves out. To add it, embed again with --with=%3$s and any module it needs, or use the full Prompty.php.', $class, $method, $module));
  }

  /**
   * Writes the bytes of the terminal, which exists before the output does.
   *
   * @param string $chunk
   *   The bytes to write.
   */
  protected function write(string $chunk): void {
    $this->output->write($chunk);
  }

}
