<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Draws text with the configured colors, symbols and labels.
 *
 * @prompty-internal
 */
class PromptyStyle {

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Makes the drawn text printable.
   */
  protected PromptyText $text;

  /**
   * Constructs a style.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param PromptyText $text
   *   Makes the drawn text printable.
   */
  public function __construct(PromptySettings $settings, PromptyText $text) {
    $this->settings = $settings;
    $this->text = $text;
  }

  /**
   * Returns the escape sequence of a color.
   *
   * @param string $color
   *   A key of the 'colors' configuration.
   *
   * @return string
   *   The sequence, or '' with ANSI off or for an unknown color.
   *
   * @prompty-module input
   */
  public function code(string $color): string {
    return $this->settings->current()->colors[$color] ?? '';
  }

  /**
   * Wraps text in an ANSI color sequence.
   */
  public function color(string $text, string $color): string {
    $colors = $this->settings->current()->colors;

    return isset($colors[$color]) ? $colors[$color] . $text . $colors['reset'] : $text;
  }

  /**
   * Returns a configured symbol in a color.
   *
   * @param string $symbol
   *   A key of the 'symbols' configuration.
   * @param string $color
   *   A key of the 'colors' configuration.
   *
   * @return string
   *   The colored symbol.
   */
  public function mark(string $symbol, string $color): string {
    return $this->color($this->symbol($symbol), $color);
  }

  /**
   * Draws text in a base style and keeps the SGR sequences it carries.
   *
   * The text between SGR sequences is made printable. A kept sequence that
   * switches an attribute off is followed by the base style, so the base
   * resumes where the caller closed a run. With ANSI off, the SGR sequences
   * are removed as well.
   *
   * @param string $text
   *   Text supplied by the caller.
   * @param string $base
   *   The color the text is drawn in.
   *
   * @return string
   *   The text in the base style, closed with a reset.
   */
  public function styled(string $text, string $base): string {
    $config = $this->settings->current();
    $parts = preg_split('/(\033\[[0-9;:]*m)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
    $styled = '';

    foreach ($parts as $index => $part) {
      if ($index % 2 === 0) {
        $styled .= $this->text->printable($part);

        continue;
      }

      if (!$config->useAnsi) {
        continue;
      }

      $styled .= $part;

      if ($this->switchesOff($part)) {
        $styled .= $config->colors[$base] ?? '';
      }
    }

    return $this->color($styled, $base);
  }

  /**
   * Draws text in several colors at once and keeps every sequence it carries.
   *
   * Each line is wrapped in the codes and a reset of its own, and an empty
   * line stays empty. A kept sequence that switches an attribute off is
   * followed by the codes again.
   *
   * @param string $text
   *   The text. It may span several lines, and is not made printable.
   * @param array<string> $names
   *   Keys of the 'colors' configuration, apart from 'reset'.
   *
   * @return string
   *   The styled text, unchanged when no name has a code.
   *
   * @throws \InvalidArgumentException
   *   When a name is not valid.
   */
  public function layered(string $text, array $names): string {
    $colors = $this->settings->current()->colors;
    $codes = '';

    foreach ($names as $name) {
      if ($name === 'reset' || !array_key_exists($name, $colors)) {
        $available = array_diff(array_keys($colors), ['reset']);

        throw new \InvalidArgumentException(sprintf('Style "%s" is not valid. Available styles: %s.', $name, implode(', ', $available)));
      }

      $codes .= $colors[$name];
    }

    if ($codes === '') {
      return $text;
    }

    $lines = array_map(function (string $line) use ($colors, $codes): string {
      if ($line === '') {
        return '';
      }

      $line = preg_replace_callback('/\033\[[0-9;:]*m/', fn(array $match): string => $match[0] . ($this->switchesOff($match[0]) ? $codes : ''), $line) ?? $line;

      return $codes . $line . $colors['reset'];
    }, explode("\n", $text));

    return implode("\n", $lines);
  }

  /**
   * Returns a configured label as printable text.
   *
   * @param string $name
   *   The label to read.
   *
   * @return string
   *   The label, safe to compose into a rendered line.
   */
  public function label(string $name): string {
    return $this->text->printable($this->settings->current()->labels[$name] ?? '');
  }

  /**
   * Renders the count of rows that a list or a window hides on 1 side.
   *
   * @param string $symbol
   *   The name of the arrow symbol.
   * @param int $hidden
   *   The number of hidden rows.
   *
   * @return string
   *   The dimmed arrow, count and label. Plain mode has no arrow.
   */
  public function more(string $symbol, int $hidden): string {
    return $this->color(ltrim($this->symbol($symbol) . ' ') . $hidden . ' ' . $this->label('more'), 'dim');
  }

  /**
   * Returns a symbol of the active symbol set.
   *
   * @param string $name
   *   The symbol to read.
   *
   * @return string
   *   The symbol, unstyled.
   */
  public function symbol(string $name): string {
    return $this->settings->current()->symbols[$name];
  }

  /**
   * Checks whether an SGR sequence switches an attribute off.
   *
   * Parameter 0 (or none), 21-29, 39 and 49 switch an attribute off. The
   * arguments of an extended colour (38, 48 or 58 followed by ';5;n' or
   * ';2;r;g;b') are colour values, so they are skipped.
   *
   * @param string $sequence
   *   An SGR sequence, from the escape byte to the final 'm'.
   *
   * @return bool
   *   TRUE when any parameter of the sequence switches an attribute off.
   */
  protected function switchesOff(string $sequence): bool {
    $params = explode(';', substr($sequence, 2, -1));
    $count = count($params);

    for ($i = 0; $i < $count; $i++) {
      if (in_array($params[$i], ['38', '48', '58'], TRUE)) {
        $i += match ($params[$i + 1] ?? '') {
          '5' => 2,
          '2' => 4,
          default => 0,
        };

        continue;
      }

      if (preg_match('/^(?:0*|2[0-9]|39|49)$/', $params[$i]) === 1) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
