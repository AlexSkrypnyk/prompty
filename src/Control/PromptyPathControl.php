<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Asks for a path, and suggests the entries of the directory typed so far.
 *
 * Lists local directories and opens no file.
 *
 * @phpstan-import-type PromptySharedArguments from PromptyControl
 *
 * @prompty-module path
 * @prompty-requires input select suggest
 * @prompty-internal
 */
class PromptyPathControl extends PromptySuggestControl {

  /**
   * The entries drawn at once when neither the call nor a setting limits them.
   */
  protected const int SCROLL = 10;

  /**
   * The most names read from 1 directory.
   */
  protected const int MAX_ENTRIES = 100000;

  /**
   * Whether the suggestions include entries that are not directories.
   */
  protected bool $showFiles;

  /**
   * The directory part of the typed text, with its last separator, or ''.
   */
  protected string $directory = '';

  /**
   * The directory that $entries belongs to, or NULL before the first listing.
   */
  protected ?string $listed = NULL;

  /**
   * The entries of the listed directory, in natural order.
   *
   * A directory is read once for all the names typed in it, so a key press in
   * a large one stays fast.
   *
   * @var list<string>
   */
  protected array $entries = [];

  /**
   * Constructs a path control.
   *
   * @param PromptyRuntime $runtime
   *   The runtime of the instance.
   * @param PromptyStepContext $context
   *   The context of the step, or a neutral one outside a flow.
   * @param string $label
   *   The label.
   * @param string $default
   *   The path to start from, and the answer when no input is read.
   * @param string $placeholder
   *   The text shown while the input is empty.
   * @param int|null $scroll
   *   The entries to draw at once, or NULL for the configured number.
   * @param bool $directories_only
   *   Whether to suggest only directories.
   * @param mixed ...$shared
   *   The arguments after the label that PromptyControl takes, by name.
   */
  public function __construct(
    PromptyRuntime $runtime,
    PromptyStepContext $context,
    string $label,
    #[\SensitiveParameter] string $default = '',
    string $placeholder = '',
    ?int $scroll = NULL,
    bool $directories_only = FALSE,
    #[\SensitiveParameter] mixed ...$shared,
  ) {
    $this->showFiles = !$directories_only;
    $scroll ??= $runtime->settings->current()->scroll ?: static::SCROLL;

    /** @var PromptySharedArguments $shared */
    parent::__construct($runtime, $context, $label, $this->suggestions(...), $default, $placeholder, $scroll, ...$shared);

    $contents = $this->typed();

    // Typing adds a name to a default directory. Any other default is replaced.
    if ($this->directoryOf($contents) === $contents) {
      $this->buffer?->replace($contents);
    }
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function input(): string {
    return $this->focused === NULL ? parent::input() : $this->directory . $this->optionLabels[$this->focused];
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function press(string $key): bool {
    if ($key !== 'tab') {
      return parent::press($key);
    }

    $entry = $this->optionLabels[$this->focused ?? 0] ?? NULL;

    if ($entry === NULL) {
      return FALSE;
    }

    $this->buffer?->replace($this->directory . $entry);
    $this->refreshMatches();
    $this->error = NULL;

    return TRUE;
  }

  /**
   * {@inheritdoc}
   *
   * @param string $input
   *   The input.
   */
  #[\Override]
  protected function transformed(#[\SensitiveParameter] mixed $input): string {
    return parent::transformed($this->withHome($input));
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function legendKeys(): array {
    $keys = parent::legendKeys();
    array_splice($keys, -1, 0, [$this->style->label('legend_complete')]);

    return $keys;
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function matches(#[\SensitiveParameter] string $typed): array {
    if (!$this->runtime->settings->current()->isPlain) {
      return parent::matches($typed);
    }

    // A line replaces the whole default, so each suggestion is a whole path.
    $entries = parent::matches($this->directoryOf($this->typed()));

    return array_map(fn(string $entry): string => $this->directory . $entry, $entries);
  }

  /**
   * Finds the entries that complete a path.
   *
   * @param string $typed
   *   The printable text.
   *
   * @return list<string>
   *   The entries of its directory that start with its last part, ignoring
   *   ASCII case. A hidden entry needs a last part that starts with a dot.
   */
  protected function suggestions(#[\SensitiveParameter] string $typed): array {
    $this->directory = $this->directoryOf($typed);
    $name = substr($typed, strlen($this->directory));

    if ($this->directory !== $this->listed) {
      $this->entries = $this->listEntries($this->directory);
      $this->listed = $this->directory;
    }

    $is_hidden_shown = str_starts_with($name, '.');

    return array_values(array_filter($this->entries, static fn(string $entry): bool => strncasecmp($entry, $name, strlen($name)) === 0 && ($is_hidden_shown || $entry[0] !== '.')));
  }

  /**
   * Lists the entries of a local directory.
   *
   * @param string $directory
   *   The directory as typed, with its last separator, or '' for the working
   *   directory.
   *
   * @return list<string>
   *   The names in natural order, with a separator after a directory. None for
   *   a directory that can't be read. The names after the first MAX_ENTRIES
   *   that the system returns are left out.
   */
  protected function listEntries(#[\SensitiveParameter] string $directory): array {
    $separators = $this->separators();
    $path = $this->withHome($directory);

    $is_windows = strlen($separators) > 1;

    // Windows can send a network request for '\\host\share' or '\??\UNC\host'.
    // No file name there holds '?'.
    if ($is_windows && strspn($path, $separators . '?') > 1) {
      return [];
    }

    // PHP reads a path such as 'ftp://host/' through a stream wrapper, unless
    // './' comes first.
    if (strspn($path, $separators) === 0 && preg_match('/^[a-z]:/i', $path) !== 1) {
      $path = './' . $path;
    }

    $separator = $directory === '' ? DIRECTORY_SEPARATOR : substr($directory, -1);
    $entries = [];
    $handle = FALSE;

    // An application's handler can turn a warning into an exception, also for a
    // call with the @ operator.
    set_error_handler(static fn(): bool => TRUE);

    try {
      $handle = is_dir($path) ? opendir($path) : FALSE;

      for ($i = 0; $handle !== FALSE && $i < static::MAX_ENTRIES && ($name = readdir($handle)) !== FALSE; $i++) {
        // The printable form of any other name is the path of another file, and
        // '~' alone would stand for the home directory.
        if (in_array($name, ['.', '..'], TRUE) || $this->text->printable($name) !== $name || $directory . $name === '~') {
          continue;
        }

        // On Windows, following a link can send a network request.
        if ((!$is_windows || !is_link($path . $name)) && is_dir($path . $name)) {
          $entries[] = $name . $separator;
        }
        elseif ($this->showFiles) {
          $entries[] = $name;
        }
      }
    }
    finally {
      if ($handle !== FALSE) {
        closedir($handle);
      }

      restore_error_handler();
    }

    sort($entries, SORT_NATURAL | SORT_FLAG_CASE);

    return $entries;
  }

  /**
   * Replaces '~' at the start of a path with the home directory.
   *
   * @param string $path
   *   The path.
   *
   * @return string
   *   The path, unchanged when it starts with anything other than '~' and a
   *   separator, or the environment names no home directory.
   */
  protected function withHome(#[\SensitiveParameter] string $path): string {
    $separators = $this->separators();
    $home = (string) (getenv('HOME') ?: getenv('USERPROFILE'));

    if ($home === '' || ($path !== '~' && (!str_starts_with($path, '~') || strspn($path, $separators, 1) === 0))) {
      return $path;
    }

    return $path === '~' ? $home : rtrim($home, $separators) . substr($path, 1);
  }

  /**
   * Returns the directory part of a path, with its last separator, or ''.
   */
  protected function directoryOf(#[\SensitiveParameter] string $path): string {
    return substr($path, 0, strlen($path) - strcspn(strrev($path), $this->separators()));
  }

  /**
   * Returns the characters that separate the parts of a path.
   */
  protected function separators(): string {
    return DIRECTORY_SEPARATOR === '/' ? '/' : '/\\';
  }

}
