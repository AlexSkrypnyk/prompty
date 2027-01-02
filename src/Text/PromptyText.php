<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty;

/**
 * Makes text safe to draw, measures it and wraps it.
 *
 * @prompty-internal
 */
class PromptyText {

  /**
   * Characters a terminal draws 2 columns wide.
   *
   * Covers the East Asian wide and fullwidth ranges, emoji presentation
   * characters and the emoji variation selector.
   */
  protected const string WIDE_PATTERN = '/[\x{1100}-\x{115F}\x{231A}\x{231B}\x{2329}\x{232A}\x{23E9}-\x{23EC}\x{23F0}\x{23F3}\x{25FD}\x{25FE}\x{2614}\x{2615}\x{2630}-\x{2637}'
    . '\x{2648}-\x{2653}\x{267F}\x{268A}-\x{268F}\x{2693}\x{26A1}\x{26AA}\x{26AB}\x{26BD}\x{26BE}\x{26C4}\x{26C5}\x{26CE}\x{26D4}\x{26EA}\x{26F2}\x{26F3}\x{26F5}'
    . '\x{26FA}\x{26FD}\x{2705}\x{270A}\x{270B}\x{2728}\x{274C}\x{274E}\x{2753}-\x{2755}\x{2757}\x{2795}-\x{2797}\x{27B0}\x{27BF}\x{2B1B}\x{2B1C}'
    . '\x{2B50}\x{2B55}\x{2E80}-\x{303E}\x{3041}-\x{33FF}\x{3400}-\x{A4CF}\x{A960}-\x{A97F}\x{AC00}-\x{D7A3}'
    . '\x{F900}-\x{FAFF}\x{FE0F}\x{FE10}-\x{FE19}\x{FE30}-\x{FE6F}\x{FF00}-\x{FF60}\x{FFE0}-\x{FFE6}\x{16FE0}-\x{18DFF}\x{1AFF0}-\x{1B2FF}\x{1D300}-\x{1D376}\x{1F004}\x{1F0CF}\x{1F18E}\x{1F191}-\x{1F19A}'
    . '\x{1F1E6}-\x{1F1FF}\x{1F200}-\x{1F251}\x{1F300}-\x{1F64F}\x{1F680}-\x{1F6FF}\x{1F7E0}-\x{1F7EB}\x{1F7F0}\x{1F90C}-\x{1F9FF}\x{1FA70}-\x{1FAFF}'
    . '\x{20000}-\x{3FFFD}]/u';

  /**
   * Matches 2 regional indicators, or a pictograph and what continues it.
   *
   * A zero-width joiner joins 2 pictographs, and a skin tone colors 1.
   */
  protected const string EMOJI_PATTERN = '/^(?:[\x{1F1E6}-\x{1F1FF}]{2}|[\x{2190}-\x{2BFF}\x{1F300}-\x{1FAFF}].*(?:\x{200D}[\x{2190}-\x{2BFF}\x{1F300}-\x{1FAFF}]|[\x{1F3FB}-\x{1F3FF}]))$/su';

  /**
   * Escape sequences a terminal acts on rather than draws.
   *
   * Matches an ECMA-48 CSI sequence, and a control string (OSC, DCS, SOS, PM
   * or APC) up to BEL or ST. A control string with no terminator ends at the
   * next ESC or at the end of the text.
   */
  protected const string ESCAPE_PATTERN = '/\033(?:\[[0-?]*[ -\/]*[@-~]|[\]PX^_][^\007\033]*(?:\007|\033\\\\)?)/';

  /**
   * A character drawn in a column of its own.
   *
   * Leaves out non-spacing marks and the format characters that a terminal
   * doesn't draw. Terminals draw the soft hyphen and the Arabic number signs.
   */
  protected const string NARROW_PATTERN = '/[^\p{Mn}\p{Me}\p{Cf}]|[\x{AD}\x{600}-\x{605}\x{6DD}\x{70F}\x{890}\x{891}\x{8E2}\x{110BD}\x{110CD}]/u';

  /**
   * The bytes of 1 well-formed UTF-8 sequence, for a pattern without /u.
   */
  protected const string SEQUENCE = '[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';

  /**
   * Characters that change the order in which a terminal draws a row.
   *
   * Matches the bytes of U+202A-U+202E and U+2066-U+2069.
   */
  protected const string BIDI_PATTERN = '/\xE2(?:\x80[\xAA-\xAE]|\x81[\xA6-\xA9])/';

  /**
   * Bytes of open color sequences that each further row of a wrap repeats.
   */
  protected const int MAX_ACTIVE = 1024;

  /**
   * A well-formed UTF-8 sequence, captured, or a single byte 0x80-0x9F.
   *
   * Replacing each match with its capture keeps every sequence and removes
   * each byte 0x80-0x9F that no sequence holds.
   */
  protected const string LONE_C1_PATTERN = '/(' . self::SEQUENCE . ')|[\x80-\x9F]/';

  /**
   * The configuration in force.
   */
  protected PromptySettings $settings;

  /**
   * Gives the columns to wrap to.
   */
  protected PromptyTerminal $terminal;

  /**
   * Constructs the text helper.
   *
   * @param PromptySettings $settings
   *   The configuration in force.
   * @param PromptyTerminal $terminal
   *   The terminal whose width the text wraps to.
   */
  public function __construct(PromptySettings $settings, PromptyTerminal $terminal) {
    $this->settings = $settings;
    $this->terminal = $terminal;
  }

  /**
   * Neutralizes control characters that would break a rendered line.
   *
   * A newline or tab becomes a space, so text stays on the line the tree drew
   * for it. Escape sequences, the remaining control characters and the ones
   * that reorder a row are removed, since a terminal acts on them rather than
   * showing them.
   *
   * @param string $text
   *   Text supplied by the caller or discovered from the environment.
   *
   * @return string
   *   Text safe to compose into a rendered line.
   */
  public function printable(string $text): string {
    $text = $this->stripAnsi($text);
    $text = preg_replace('/[\t\n\x0b\x0c\r]+/', ' ', $text) ?? $text;
    $text = $this->withoutC1(preg_replace('/[\x00-\x1f\x7f]/', '', $text) ?? $text);

    // In text that is not valid UTF-8, a removal can join the bytes around it
    // into another match, so a space takes its place.
    return preg_replace(static::BIDI_PATTERN, preg_match('//u', $text) === 1 ? '' : ' ', $text) ?? $text;
  }

  /**
   * Removes every C1 control character.
   *
   * @param string $text
   *   The text.
   *
   * @return string
   *   The text without C1 pairs, and without single bytes 0x80-0x9F when it is
   *   not valid UTF-8.
   */
  protected function withoutC1(string $text): string {
    // C1 controls are 0xC2 followed by 0x80-0x9F. 0xC2 is never a
    // continuation byte, so the pair is matched by byte and text that is not
    // valid UTF-8 is filtered too.
    if (preg_match('/\xC2[\x80-\x9F]/', $text) === 1) {
      // A removal can join 2 bytes into a new pair, so each byte is checked
      // against the last byte kept rather than rescanning the text.
      $kept = $text;
      $length = 0;

      for ($i = 0, $count = strlen($text); $i < $count; $i++) {
        $byte = ord($text[$i]);

        if ($length > 0 && $byte >= 0x80 && $byte <= 0x9F && $kept[$length - 1] === "\xC2") {
          $length--;

          continue;
        }

        $kept[$length++] = $text[$i];
      }

      $text = substr($kept, 0, $length);
    }

    // A terminal in an 8-bit mode reads a single byte 0x80-0x9F as a C1
    // control. No 0xC2 byte precedes one here, so removing it forms no pair.
    if (preg_match('//u', $text) !== 1) {
      $text = preg_replace(static::LONE_C1_PATTERN, '$1', $text) ?? $text;
    }

    return $text;
  }

  /**
   * Makes each line of text printable and keeps the newlines between them.
   *
   * @param string $text
   *   The text. A carriage return, alone or before a newline, ends a line too.
   *
   * @return string
   *   The lines as printable() returns them, joined by "\n".
   *
   * @prompty-module textarea
   */
  public function printableLines(string $text): string {
    return implode("\n", array_map($this->printable(...), explode("\n", str_replace(["\r\n", "\r"], "\n", $text))));
  }

  /**
   * Removes escape sequences, such as colors, cursor moves and window titles.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return string
   *   The text without its escape sequences.
   */
  public function stripAnsi(string $text): string {
    return preg_replace(static::ESCAPE_PATTERN, '', $text) ?? $text;
  }

  /**
   * Removes everything that can start an escape sequence.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return string
   *   The text without escape sequences, and without the escape bytes and C1
   *   controls that are left. Other control characters stay.
   */
  public function strip(string $text): string {
    // A removal can join the text around it into a new sequence.
    return $this->withoutC1(str_replace("\033", '', $this->stripAnsi($text)));
  }

  /**
   * Returns the start of a long text, cut between characters.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   * @param int $bytes
   *   The most bytes to return. At least 128.
   *
   * @return string
   *   The whole text when it fits. Otherwise its start, without an escape
   *   sequence that begins within 64 bytes of the cut.
   *
   * @prompty-module tasks
   */
  public function head(string $text, int $bytes): string {
    if (strlen($text) <= $bytes) {
      return $text;
    }

    return preg_replace('/(?:\033[^\033]{0,63}|[\xC0-\xFF][\x80-\xBF]{0,3})$/D', '', substr($text, 0, $bytes)) ?? '';
  }

  /**
   * Measures the columns a terminal uses to draw text.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return int
   *   The width in columns. Escape sequences count as 0, a wide character
   *   as 2. A byte that is not valid UTF-8 counts as 1.
   */
  public function displayWidth(string $text): int {
    return array_sum(array_map($this->clusterWidth(...), $this->clusters($this->stripAnsi($text))));
  }

  /**
   * Returns blank padding as wide as the given text.
   *
   * @param string $text
   *   Text that may hold escape sequences.
   *
   * @return string
   *   Spaces filling the columns $text draws.
   */
  public function pad(string $text): string {
    return str_repeat(' ', $this->displayWidth($text));
  }

  /**
   * Returns the first grapheme cluster of text.
   *
   * @param string $text
   *   Text without escape sequences.
   *
   * @return string
   *   The first cluster, or '' for empty text.
   *
   * @prompty-module input
   */
  public function firstCluster(string $text): string {
    return $this->clusters($text)[0] ?? '';
  }

  /**
   * Returns the last grapheme cluster of text.
   *
   * @param string $text
   *   Text without escape sequences.
   *
   * @return string
   *   The last cluster, or '' for empty text.
   *
   * @prompty-module input
   */
  public function lastCluster(string $text): string {
    $clusters = $this->clusters($text);

    return $clusters === [] ? '' : $clusters[count($clusters) - 1];
  }

  /**
   * Wraps styled content to the terminal width after a gutter.
   *
   * Content breaks at spaces, and the spaces at a break are dropped. A word
   * wider than a row breaks at the row's width. A style open at a break is
   * reset at the end of the row and reopened after the continuation gutter,
   * so the gutter keeps its own style. Of a style longer than MAX_ACTIVE bytes,
   * the last sequences are reopened.
   *
   * @param string $gutter
   *   The tree prefix drawn before the first row.
   * @param string $content
   *   The text to wrap, with any color sequences.
   * @param string $continuation
   *   The tree prefix drawn before every further row.
   *
   * @return list<string>
   *   The rows. Content that fits, or a gutter that leaves no room, gives 1
   *   row holding the gutter and the content unchanged.
   */
  public function wrap(string $gutter, string $content, string $continuation): array {
    $columns = $this->terminal->columns();

    return $this->wrapWithin($gutter, $content, $continuation, $columns - $this->displayWidth($gutter), $columns - $this->displayWidth($continuation));
  }

  /**
   * Wraps a line of styled text so its further rows keep its leading spaces.
   *
   * The leading spaces are dropped from the further rows when they leave no
   * room for the widest character of the content.
   *
   * @param string $gutter
   *   The tree prefix drawn before the first row.
   * @param string $content
   *   The line to wrap, with any color sequences.
   * @param string $continuation
   *   The tree prefix drawn before every further row, ahead of the spaces.
   *
   * @return list<string>
   *   The rows, as wrap() returns them.
   */
  public function wrapIndented(string $gutter, string $content, string $continuation): array {
    return $this->wrap($gutter, $content, $continuation . $this->indentOf($content, $this->terminal->columns() - $this->displayWidth($continuation)));
  }

  /**
   * Returns the leading spaces that the further rows of a wrapped line keep.
   *
   * @param string $content
   *   The line, with any color sequences.
   * @param int $columns
   *   The columns available on each further row.
   *
   * @return string
   *   The spaces, or '' when they leave no room for the widest character of
   *   the line.
   */
  public function indentOf(string $content, int $columns): string {
    $content = $this->stripAnsi($content);
    $indent = str_repeat(' ', strspn($content, ' '));
    $room = max([1, ...array_map($this->clusterWidth(...), $this->clusters($content))]);

    return $columns - strlen($indent) >= $room ? $indent : '';
  }

  /**
   * Wraps styled content to given row widths after a gutter.
   *
   * Breaks and styles follow wrap().
   *
   * @param string $gutter
   *   The prefix drawn before the first row.
   * @param string $content
   *   The text to wrap, with any color sequences.
   * @param string $continuation
   *   The prefix drawn before every further row.
   * @param int $first
   *   Columns available for content on the first row.
   * @param int $rest
   *   Columns available for content on every further row.
   *
   * @return list<string>
   *   The rows. Content that fits, or a width below 1, gives 1 row holding
   *   the gutter and the content unchanged.
   */
  public function wrapWithin(string $gutter, string $content, string $continuation, int $first, int $rest): array {
    if ($first < 1 || $rest < 1 || $this->displayWidth($content) <= $first) {
      return [$gutter . $content];
    }

    $runs = $this->wrapRuns($content);
    $row_of = $this->wrapRows($runs, $first, $rest);
    $reset = $this->settings->current()->colors['reset'];

    $rows = [];
    $row = $gutter;
    $current = 0;
    $active = [];
    $index = 0;

    foreach ($runs as $run) {
      foreach ($run['units'] as $unit) {
        $target = $row_of[$index++];

        if ($target === NULL) {
          continue;
        }

        while ($target > $current) {
          $rows[] = $active !== [] ? $row . $reset : $row;
          $row = $continuation . implode('', $active);
          $current++;
        }

        $row .= $unit['text'];

        if ($unit['kind'] === 'style') {
          $is_reset = $unit['text'] === $reset || preg_match('/^\033\[0*m$/', $unit['text']) === 1;
          $active = $is_reset ? [] : [...$active, $unit['text']];

          while (strlen(implode('', $active)) > static::MAX_ACTIVE) {
            array_shift($active);
          }
        }
      }
    }

    $rows[] = $row;

    return $rows;
  }

  /**
   * Cuts content to the row it starts on, ending a cut row with an ellipsis.
   *
   * @param string $gutter
   *   The prefix drawn before the content.
   * @param string $content
   *   The text to fit, with any color sequences.
   * @param string $ellipsis
   *   The styled text that ends a cut row.
   *
   * @return string
   *   The row, no wider than the terminal. A gutter that leaves no room for
   *   the content is cut with it. A terminal narrower than the ellipsis
   *   gets the cut row alone. A cut row that still overflows, such as 1 wide
   *   character on a 1 column terminal, is dropped.
   *
   * @prompty-module tasks
   */
  public function fitRow(string $gutter, string $content, string $ellipsis): string {
    $columns = $this->terminal->columns();
    $rows = $this->wrap($gutter, $content, $gutter);

    if (count($rows) === 1 && $this->displayWidth($rows[0]) <= $columns) {
      return $rows[0];
    }

    $room = $columns - $this->displayWidth($ellipsis);

    if ($room < 1) {
      $row = $this->wrapWithin('', $gutter . $content, '', $columns, $columns)[0];

      return $this->displayWidth($row) <= $columns ? $row : '';
    }

    // The content is wrapped again, narrower by the ellipsis, so the cut row
    // and the ellipsis fit together.
    $first = $room - $this->displayWidth($gutter);
    $row = $first > 0 ? $this->wrapWithin($gutter, $content, $gutter, $first, $first)[0] : $this->wrapWithin('', $gutter . $content, '', $room, $room)[0];

    // A character wider than the room is placed whole by the wrap.
    if ($this->displayWidth($row) > $room) {
      $row = '';
    }

    return $row . $ellipsis;
  }

  /**
   * Splits text into grapheme clusters.
   *
   * @param string $text
   *   Text without escape sequences.
   *
   * @return list<string>
   *   The clusters in order. A byte that is not valid UTF-8 is 1 cluster.
   */
  public function clusters(string $text): array {
    if (preg_match_all('/./su', $text, $matches) === FALSE) {
      preg_match_all('/' . static::SEQUENCE . '|./s', $text, $matches);
    }

    $clusters = [];

    foreach ($matches[0] as $char) {
      $last = array_key_last($clusters);

      if ($last !== NULL && $this->joinsCluster($clusters[$last], $char)) {
        $clusters[$last] .= $char;

        continue;
      }

      $clusters[] = $char;
    }

    return $clusters;
  }

  /**
   * Measures the columns a terminal uses to draw 1 grapheme cluster.
   *
   * Most terminals draw a spacing mark in a column of its own.
   *
   * @param string $cluster
   *   A grapheme cluster, or a single byte that is not valid UTF-8.
   *
   * @return int
   *   1 for each character that NARROW_PATTERN matches. A cluster holding a
   *   wide character is 2, and 1 more for each spacing mark.
   */
  public function clusterWidth(string $cluster): int {
    $is_wide = preg_match(static::WIDE_PATTERN, $cluster) === 1;
    $columns = preg_match_all($is_wide ? '/\p{Mc}/u' : static::NARROW_PATTERN, $cluster);

    // The match fails for a byte that is not valid UTF-8.
    return $columns === FALSE ? 1 : $columns + ($is_wide ? 2 : 0);
  }

  /**
   * Checks whether a character continues the cluster before it.
   *
   * Grapheme clusters are formed here rather than with \X, because PCRE2
   * releases before 10.43 join adjacent pictographic characters such as '◼◻'.
   *
   * @param string $cluster
   *   The cluster so far.
   * @param string $char
   *   The next character.
   *
   * @return bool
   *   TRUE for a mark, a variation selector or a zero-width joiner. TRUE for a
   *   pictograph after a pictograph and a joiner, for the skin tone of a
   *   pictograph, and for the second regional indicator of a flag.
   */
  protected function joinsCluster(string $cluster, string $char): bool {
    // A cluster never breaks, so its size has a limit. The longest emoji
    // sequence is 35 bytes, and a letter takes up to 3 spacing marks.
    return strlen($cluster) < 64
      && (preg_match('/^[\p{M}\x{200D}]$/u', $char) === 1 || preg_match(static::EMOJI_PATTERN, $cluster . $char) === 1)
      // The width of a cluster with an invalid byte can't be measured.
      && preg_match('//u', $cluster) === 1
      && $this->clusterWidth($cluster . $char) <= 4;
  }

  /**
   * Splits styled content into alternating runs of spaces and words.
   *
   * A color sequence belongs to the run it sits in and has no width. The
   * first character of a grapheme cluster holds the width of the cluster, also
   * when a color sequence splits it, so a row never ends inside a cluster.
   *
   * @param string $content
   *   The text to split, with any color sequences.
   *
   * @return list<array{space: bool, width: int, units: list<array{text: string, kind: string, width: int}>}>
   *   The runs in order. A unit is a color sequence ('style'), a space
   *   ('space') or another character ('char').
   */
  protected function wrapRuns(string $content): array {
    // Text that is not valid UTF-8 fails the /u match. Its well-formed
    // sequences stay whole, because a terminal can act on a single byte of 1.
    if (preg_match_all('/\033\[[0-9;:]*m| |./su', $content, $matches) === FALSE) {
      preg_match_all('/\033\[[0-9;:]*m| |' . static::SEQUENCE . '|./s', $content, $matches);
    }

    // The first character of a cluster holds its text, and the others an empty
    // string. A color sequence has no entry.
    $clusters = [];
    $start = 0;

    foreach ($matches[0] as $index => $text) {
      if (preg_match('/^\033\[[0-9;:]*m$/', $text) === 1) {
        continue;
      }

      if (isset($clusters[$start]) && $this->joinsCluster($clusters[$start], $text)) {
        $clusters[$start] .= $text;
        $clusters[$index] = '';

        continue;
      }

      $start = $index;
      $clusters[$start] = $text;
    }

    $runs = [];

    foreach ($matches[0] as $index => $text) {
      $cluster = $clusters[$index] ?? NULL;
      $kind = match ($cluster) {
        NULL => 'style',
        ' ' => 'space',
        default => 'char',
      };
      $unit = ['text' => $text, 'kind' => $kind, 'width' => $this->clusterWidth((string) $cluster)];
      $last = array_key_last($runs);

      if ($last === NULL || ($unit['kind'] !== 'style' && $runs[$last]['space'] !== ($unit['kind'] === 'space'))) {
        $runs[] = ['space' => $unit['kind'] === 'space', 'width' => 0, 'units' => []];
        $last = array_key_last($runs);
      }

      $runs[$last]['units'][] = $unit;
      $runs[$last]['width'] += $unit['width'];
    }

    return $runs;
  }

  /**
   * Assigns each unit of the wrapped runs to a row.
   *
   * @param list<array{space: bool, width: int, units: list<array{text: string, kind: string, width: int}>}> $runs
   *   Runs from wrapRuns().
   * @param int $first
   *   Columns available on the first row.
   * @param int $rest
   *   Columns available on every further row.
   *
   * @return list<int|null>
   *   The row of each unit in order, or NULL for a space dropped at a break.
   */
  protected function wrapRows(array $runs, int $first, int $rest): array {
    $row_of = [];
    $row = 0;
    $used = 0;
    $available = $first;
    $is_break_due = FALSE;

    foreach ($runs as $index => $run) {
      // Spaces before the first word are content, so they wrap like a word.
      if ($run['space'] && ($row > 0 || $used > 0)) {
        $is_kept = $used + $run['width'] + ($runs[$index + 1]['width'] ?? 0) <= $available;

        foreach ($run['units'] as $unit) {
          $row_of[] = $is_kept || $unit['kind'] === 'style' ? $row : NULL;
        }

        $used += $is_kept ? $run['width'] : 0;
        $is_break_due = !$is_kept;

        continue;
      }

      if ($is_break_due || $used + $run['width'] > $available) {
        if ($used > 0) {
          $row++;
          $used = 0;
          $available = $rest;
        }

        $is_break_due = FALSE;
      }

      foreach ($run['units'] as $unit) {
        if ($used > 0 && $unit['width'] > 0 && $used + $unit['width'] > $available) {
          $row++;
          $used = 0;
          $available = $rest;
        }

        $row_of[] = $row;
        $used += $unit['width'];
      }
    }

    return $row_of;
  }

}
