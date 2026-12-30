<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Creates and holds what the rest of the library shares.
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
  protected PromptySettings $settings;

  /**
   * Input stream for reading keystrokes (NULL = STDIN).
   *
   * @var resource|null
   */
  protected $input;

  /**
   * Constructs a runtime.
   *
   * @param PromptyConfig|null $config
   *   The configuration to start with, or NULL for the defaults.
   */
  public function __construct(?PromptyConfig $config = NULL) {
    $this->settings = new PromptySettings($config ?? new PromptyConfig());
  }

  /**
   * Returns the settings.
   */
  public function settings(): PromptySettings {
    return $this->settings;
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
   * Reads keys from a stream instead of STDIN.
   *
   * @param resource|null $input
   *   The stream, or NULL for STDIN.
   */
  public function readFrom($input): void {
    $this->input = $input;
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
   * @param string|bool|list<string> $answer
   *   The rejected answer.
   * @param string $error
   *   The error message.
   */
  public function reportInvalid(string $label, string|bool|array $answer, string $error): void {
    if (static::$onInvalid instanceof \Closure) {
      (static::$onInvalid)($label, $answer, $error);
    }
  }

}
