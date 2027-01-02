<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlow;
use AlexSkrypnyk\Prompty\PromptyFlowRunner;
use AlexSkrypnyk\Prompty\PromptyFlowStep;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyKeyReader;
use AlexSkrypnyk\Prompty\PromptyRuntime;
use AlexSkrypnyk\Prompty\PromptyStepBack;
use AlexSkrypnyk\Prompty\PromptyStepContext;
use AlexSkrypnyk\Prompty\PromptyStepInterface;
use AlexSkrypnyk\Prompty\PromptyTask;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests stepping back to the previous step in a flow.
 *
 * Covers which step reopens, the answers it and later steps start from,
 * what the screen shows afterwards, and the 'back_key' setting.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyFlow::class)]
#[CoversClass(PromptyFlowRunner::class)]
#[CoversClass(PromptyFlowStep::class)]
#[CoversClass(PromptyTask::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyKeyReader::class)]
#[CoversClass(PromptyStepBack::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyFlowStepBackTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];

  protected const array EXTRAS = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'];

  /**
   * Run a flow over keystrokes and capture what it writes.
   *
   * @param \Closure $build
   *   Receives an empty flow and returns it with the steps added.
   * @param string $keystrokes
   *   Raw keystroke bytes to feed.
   * @param string|null $back_key
   *   The flow's 'back_key', or NULL to keep the configured one.
   *
   * @return array{result: mixed, screen: string, raw: string, unread: string}
   *   The flow's return value, the screen left after every erase, the raw
   *   bytes written and the keystrokes left unread.
   */
  protected function runFlow(\Closure $build, string $keystrokes, ?string $back_key = NULL): array {
    $stream = $this->installKeystrokes($keystrokes, FALSE);
    $raw = '';
    Prompty::configure(output: function (string $chunk) use (&$raw): void {
      $raw .= $chunk;
    });

    $result = $build(Prompty::flow())->run(intro: 'Kitchen order', unicode: FALSE, back_key: $back_key);
    $unread = (string) stream_get_contents($stream);
    fclose($stream);

    return ['result' => $result, 'screen' => $this->screen($raw), 'raw' => $raw, 'unread' => $unread];
  }

  /**
   * Replay raw output the way a terminal draws it.
   *
   * Applies every "cursor up N rows, clear below" sequence by dropping the
   * last N rows, then strips the remaining escape sequences.
   *
   * @param string $raw
   *   The bytes a flow wrote.
   *
   * @return string
   *   The rows left on screen.
   */
  protected function screen(string $raw): string {
    $rows = [];
    $parts = preg_split('/\033\[(\d+)A\r\033\[J/', $raw, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

    foreach ($parts as $index => $part) {
      if ($index % 2 === 1) {
        $rows = array_slice($rows, 0, max(0, count($rows) - (int) $part));

        continue;
      }

      $lines = explode("\n", $this->stripAnsi(str_replace(PHP_EOL, "\n", $part)));
      // Every write ends with a newline, which leaves an empty last element.
      array_pop($lines);
      $rows = array_merge($rows, $lines);
    }

    return implode("\n", $rows);
  }

  /**
   * A flow of 3 text steps.
   */
  protected static function textSteps(): \Closure {
    return static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->text('guest', 'Guest name')
      ->text('table', 'Table')
      ->text('note', 'Note for the kitchen');
  }

  #[DataProvider('dataProviderBackKeyWinsOverEditing')]
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testBackKeyWinsOverEditing(string $back_key, string $keystrokes, array $expected): void {
    $r = $this->runFlow(self::textSteps(), $keystrokes, $back_key);

    $this->assertSame($expected, $r['result']);
    $this->assertSame('', $r['unread']);
  }

  public static function dataProviderBackKeyWinsOverEditing(): \Iterator {
    $enter = self::KEY_ENTER;
    $w = self::KEY_CTRL_W;
    $expected = ['guest' => 'Anne', 'table' => '7', 'note' => 'Hot'];

    yield 'steps back' => ['ctrl-w', 'Ann' . $enter . '4' . $w . 'e' . $enter . '7' . $enter . 'Hot' . $enter, $expected];
    yield 'does nothing on the first step' => ['ctrl-w', 'Ann' . $w . 'e' . $enter . '7' . $enter . 'Hot' . $enter, $expected];
    yield 'leaves alt backspace to edit' => ['ctrl-w', 'Anne' . $enter . '4' . self::KEY_ALT_BACKSPACE . '7' . $enter . 'Hot' . $enter, $expected];
    yield 'ctrl-u edits nothing when another key steps back' => ['ctrl-a', 'Ann' . self::KEY_CTRL_U . 'e' . $enter . '7' . $enter . 'Hot' . $enter, $expected];
    yield 'no back key leaves ctrl-w to edit' => ['', 'Bob' . $w . 'Anne' . $enter . '7' . $enter . 'Hot' . $enter, $expected];
  }

  #[DataProvider('dataProviderStepBack')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:pause')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  #[Group('module:select')]
  public function testStepBack(\Closure $build, string $keystrokes, string $straight_through, ?array $expected): void {
    $r = $this->runFlow($build, $keystrokes);
    $direct = $this->runFlow($build, $straight_through);

    $this->assertSame($expected, $r['result']);
    $this->assertSame($direct['result'], $r['result']);
    $this->assertSame($direct['screen'], $r['screen']);
    $this->assertSame('', $r['unread']);
  }

  public static function dataProviderStepBack(): \Iterator {
    $u = self::KEY_CTRL_U;
    $enter = self::KEY_ENTER;

    yield 'back from the second step, then change the first' => [
      self::textSteps(),
      'Ann' . $enter . '4' . $u . 'e' . $enter . '7' . $enter . 'Hot' . $enter,
      'Anne' . $enter . '7' . $enter . 'Hot' . $enter,
      ['guest' => 'Anne', 'table' => '7', 'note' => 'Hot'],
    ];

    yield 'later answers are kept as defaults' => [
      self::textSteps(),
      'Ann' . $enter . '4' . $enter . $u . $u . $enter . $enter . 'Hot' . $enter,
      'Ann' . $enter . '4' . $enter . 'Hot' . $enter,
      ['guest' => 'Ann', 'table' => '4', 'note' => 'Hot'],
    ];

    yield 'changed answer, later default kept' => [
      self::textSteps(),
      'Ann' . $enter . '4' . $enter . $u . $u . 'e' . $enter . $enter . 'Hot' . $enter,
      'Anne' . $enter . '4' . $enter . 'Hot' . $enter,
      ['guest' => 'Anne', 'table' => '4', 'note' => 'Hot'],
    ];

    yield 'first step ignores the key' => [
      self::textSteps(),
      $u . 'Ann' . $enter . '4' . $enter . 'Hot' . $enter,
      'Ann' . $enter . '4' . $enter . 'Hot' . $enter,
      ['guest' => 'Ann', 'table' => '4', 'note' => 'Hot'],
    ];

    yield 'back twice in a row from the last step' => [
      self::textSteps(),
      'Ann' . $enter . '4' . $enter . 'Ho' . $u . $u . $u . $enter . $enter . 'Hot' . $enter,
      'Ann' . $enter . '4' . $enter . 'Hot' . $enter,
      ['guest' => 'Ann', 'table' => '4', 'note' => 'Hot'],
    ];

    yield 'discovered step is skipped' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('guest', 'Guest name')
        ->text('table', 'Table', discovered: '12')
        ->text('note', 'Note for the kitchen'),
      'Ann' . $enter . $u . 'e' . $enter . 'Hot' . $enter,
      'Anne' . $enter . 'Hot' . $enter,
      ['guest' => 'Anne', 'table' => '12', 'note' => 'Hot'],
    ];

    yield 'nothing asked before a discovered first step' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('table', 'Table', discovered: '12')
        ->text('guest', 'Guest name'),
      $u . 'Ann' . $enter,
      'Ann' . $enter,
      ['table' => '12', 'guest' => 'Ann'],
    ];

    yield 'first child reopens the parent' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->select('course', 'Course', options: self::COURSES)
          ->children()
            ->text('dish', 'Dish name')
          ->end(),
      self::KEY_DOWN . $enter . 'Stew' . $u . self::KEY_DOWN . $enter . 'Tart' . $enter,
      self::KEY_DOWN . self::KEY_DOWN . $enter . 'Tart' . $enter,
      ['course' => 'dessert', 'dish' => 'Tart'],
    ];

    yield 'sibling after children reopens the parent, not a child' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->select('course', 'Course', options: self::COURSES)
          ->children()
            ->text('dish', 'Dish name')
          ->end()
        ->text('guest', 'Guest name'),
      $enter . 'Soup' . $enter . $u . self::KEY_DOWN . $enter . $enter . 'Ann' . $enter,
      self::KEY_DOWN . $enter . 'Soup' . $enter . 'Ann' . $enter,
      ['course' => 'main', 'dish' => 'Soup', 'guest' => 'Ann'],
    ];

    yield 'second child reopens the first child' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->select('course', 'Course', options: self::COURSES)
          ->children()
            ->text('dish', 'Dish name')
            ->text('note', 'Note for the kitchen')
          ->end(),
      $enter . 'Soup' . $enter . $u . 's' . $enter . 'Hot' . $enter,
      $enter . 'Soups' . $enter . 'Hot' . $enter,
      ['course' => 'starter', 'dish' => 'Soups', 'note' => 'Hot'],
    ];

    yield 'changed answer hides a later step' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->select('course', 'Course', options: self::COURSES)
        ->multiselect('extras', 'Extras', options: self::EXTRAS)
          ->when(fn(array $r): bool => $r['course'] === 'main')
        ->confirm('send', 'Send to the kitchen?'),
      self::KEY_DOWN . $enter . self::KEY_SPACE . $enter . $u . $u . self::KEY_UP . $enter . $enter,
      $enter . $enter,
      ['course' => 'starter', 'extras' => NULL, 'send' => TRUE],
    ];

    yield 'builder with new options ignores a previous answer it lacks' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->select('course', 'Course', options: self::COURSES)
        ->select('dish', 'Dish', options: fn(array $r): array => $r['course'] === 'main' ? ['stew' => 'Stew', 'pie' => 'Pie'] : ['soup' => 'Soup', 'salad' => 'Salad'])
        ->text('guest', 'Guest name'),
      $enter . self::KEY_DOWN . $enter . $u . $u . self::KEY_DOWN . $enter . $enter . 'Ann' . $enter,
      self::KEY_DOWN . $enter . $enter . 'Ann' . $enter,
      ['course' => 'main', 'dish' => 'stew', 'guest' => 'Ann'],
    ];

    yield 'section heading stays drawn once' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('guest', 'Guest name')
        ->section('Kitchen')
        ->text('note', 'Note for the kitchen'),
      'Ann' . $enter . 'Ho' . $u . 'e' . $enter . 'Hot' . $enter,
      'Anne' . $enter . 'Hot' . $enter,
      ['guest' => 'Anne', 'note' => 'Hot'],
    ];

    yield 'section heading over the reopened step' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->section('Guest')
        ->text('guest', 'Guest name')
        ->text('note', 'Note for the kitchen'),
      'Ann' . $enter . $u . $enter . 'Hot' . $enter,
      'Ann' . $enter . 'Hot' . $enter,
      ['guest' => 'Ann', 'note' => 'Hot'],
    ];

    yield 'children of a parent that asked nothing' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->select('course', 'Course', options: self::COURSES, discovered: 'main')
          ->children()
            ->text('dish', 'Dish name')
          ->end()
        ->text('guest', 'Guest name'),
      'Stew' . $enter . 'An' . $u . 's' . $enter . 'Ann' . $enter,
      'Stews' . $enter . 'Ann' . $enter,
      ['course' => 'main', 'dish' => 'Stews', 'guest' => 'Ann'],
    ];

    yield 'streamed task output is counted once' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('guest', 'Guest name')
        ->task('ticket', 'Print the ticket', action: function (): bool {
          Prompty::output(['Printing']);
          echo "Done\n";

          return TRUE;
        }, stream: TRUE)
        ->text('note', 'Note for the kitchen'),
      'Ann' . $enter . 'Ho' . $u . 'e' . $enter . 'Hot' . $enter,
      'Anne' . $enter . 'Hot' . $enter,
      ['guest' => 'Anne', 'ticket' => TRUE, 'note' => 'Hot'],
    ];

    yield 'pause is passed over' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('guest', 'Guest name')
        ->pause('ready', 'Press any key to continue')
        ->text('note', 'Note for the kitchen'),
      'Ann' . $enter . 'xHo' . $u . 'e' . $enter . 'xHot' . $enter,
      'Anne' . $enter . 'xHot' . $enter,
      ['guest' => 'Anne', 'ready' => TRUE, 'note' => 'Hot'],
    ];

    yield 'back key at a pause steps back' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->text('guest', 'Guest name')
        ->pause('ready', 'Press any key to continue')
        ->text('note', 'Note for the kitchen'),
      'Ann' . $enter . $u . 'e' . $enter . 'xHot' . $enter,
      'Anne' . $enter . 'xHot' . $enter,
      ['guest' => 'Anne', 'ready' => TRUE, 'note' => 'Hot'],
    ];

    yield 'back key at a first-step pause continues' => [
      static fn(PromptyFlow $flow): PromptyFlow => $flow
        ->pause('ready', 'Press any key to continue')
        ->text('guest', 'Guest name'),
      $u . 'Ann' . $enter,
      'xAnn' . $enter,
      ['ready' => TRUE, 'guest' => 'Ann'],
    ];

    yield 'cancel after stepping back cancels the flow' => [
      self::textSteps(),
      'Ann' . $enter . $u . self::KEY_ESCAPE,
      'Ann' . self::KEY_ESCAPE,
      NULL,
    ];
  }

  #[DataProvider('dataProviderWidgetReopensWithItsAnswer')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:select')]
  public function testWidgetReopensWithItsAnswer(\Closure $widget, string $answer, mixed $expected): void {
    $build = static fn(PromptyFlow $flow): PromptyFlow => $widget($flow)->text('note', 'Note for the kitchen');

    $r = $this->runFlow($build, $answer . self::KEY_ENTER . self::KEY_CTRL_U . self::KEY_ENTER . 'Hot' . self::KEY_ENTER);

    $this->assertSame(['first' => $expected, 'note' => 'Hot'], $r['result']);
  }

  public static function dataProviderWidgetReopensWithItsAnswer(): \Iterator {
    yield 'text' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->text('first', 'Guest name', default: 'Bob'), self::KEY_BACKSPACE . self::KEY_BACKSPACE . self::KEY_BACKSPACE . 'Ann', 'Ann'];
    yield 'select' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->select('first', 'Course', options: self::COURSES), self::KEY_DOWN . self::KEY_DOWN, 'dessert'];
    yield 'select with numeric keys' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->select('first', 'Table', options: [4 => 'Table 4', 7 => 'Table 7', 12 => 'Table 12']), self::KEY_DOWN, '7'];
    yield 'select with an empty key' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->select('first', 'Course', options: ['main' => 'Main', '' => 'No course']), self::KEY_DOWN, ''];
    yield 'select with a key that starts with a space' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->select('first', 'Course', options: ['main' => 'Main', ' starter' => 'Starter']), self::KEY_DOWN, ' starter'];
    yield 'multiselect with an empty key' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->multiselect('first', 'Extras', options: ['' => 'No extras', 'bread' => 'Bread']), self::KEY_SPACE, ['']];
    yield 'multiselect with a key that starts with a space' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->multiselect('first', 'Extras', options: [' bread' => 'Bread', 'herbs' => 'Herbs']), self::KEY_SPACE, [' bread']];
    yield 'multiselect' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->multiselect('first', 'Extras', options: self::EXTRAS, default: ['bread']), self::KEY_SPACE . self::KEY_DOWN . self::KEY_DOWN . self::KEY_SPACE, ['herbs']];
    yield 'suggest' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->suggest('first', 'Dish', options: ['Pear tart', 'Plum compote']), 'Onion soup', 'Onion soup'];
    yield 'confirm' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->confirm('first', 'Send to the kitchen?'), self::KEY_RIGHT, FALSE];

    // A reopened step starts from the input it was accepted with, so its
    // transform runs once on the way forward.
    yield 'text with a transform' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->text('first', 'Table', transform: fn(string $value): string => 'Table ' . $value), '4', 'Table 4'];
    yield 'suggest with a transform' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->suggest('first', 'Dish', options: ['Pear tart'], transform: fn(string $value): string => 'Fresh ' . $value), 'Onion soup', 'Fresh Onion soup'];
    yield 'select with a transform' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->select('first', 'Course', options: self::COURSES, transform: strtoupper(...)), self::KEY_DOWN, 'MAIN'];
    yield 'multiselect with a transform' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->multiselect('first', 'Extras', options: self::EXTRAS, transform: fn(array $keys): array => array_map(ucfirst(...), $keys)), self::KEY_DOWN . self::KEY_DOWN . self::KEY_SPACE, ['Herbs']];
    yield 'confirm with a transform' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->confirm('first', 'Send to the kitchen?', transform: fn(bool $answer): bool => !$answer), self::KEY_RIGHT, TRUE];
  }

  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:flow')]
  public function testMultiselectKeepsItsDefaultOrder(): void {
    $build = static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->multiselect('extras', 'Extras', options: self::EXTRAS, default: ['herbs', 'bread'], order: 'default')
      ->text('note', 'Note for the kitchen');
    $toggle_herbs = self::KEY_DOWN . self::KEY_DOWN . self::KEY_SPACE . self::KEY_ENTER;

    $r = $this->runFlow($build, $toggle_herbs . self::KEY_CTRL_U . $toggle_herbs . 'Hot' . self::KEY_ENTER);

    $this->assertSame(['extras' => ['herbs', 'bread'], 'note' => 'Hot'], $r['result']);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testStepBackErasesEveryRowOfPrintedLines(): void {
    $build = static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->text('table', 'Table', validate: static function (): null {
        Prompty::output(["Ring\nthe bell"]);

        return NULL;
      })
      ->text('note', 'Note for the kitchen');

    $straight = $this->runFlow($build, '4' . self::KEY_ENTER . 'Hot' . self::KEY_ENTER);
    $back = $this->runFlow($build, '4' . self::KEY_ENTER . self::KEY_CTRL_U . self::KEY_ENTER . 'Hot' . self::KEY_ENTER);

    $this->assertSame($straight['screen'], $back['screen']);
  }

  #[DataProvider('dataProviderWidgetStepsBack')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:select')]
  public function testWidgetStepsBack(\Closure $widget, string $answer, mixed $expected): void {
    $build = static fn(PromptyFlow $flow): PromptyFlow => $widget($flow->text('guest', 'Guest name'));

    $r = $this->runFlow($build, 'Ann' . self::KEY_ENTER . self::KEY_CTRL_U . 'e' . self::KEY_ENTER . $answer . self::KEY_ENTER);

    $this->assertSame(['guest' => 'Anne', 'second' => $expected], $r['result']);
  }

  public static function dataProviderWidgetStepsBack(): \Iterator {
    yield 'text' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->text('second', 'Table'), '4', '4'];
    yield 'select' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->select('second', 'Course', options: self::COURSES), self::KEY_DOWN, 'main'];
    yield 'multiselect' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->multiselect('second', 'Extras', options: self::EXTRAS), self::KEY_SPACE, ['bread']];
    yield 'suggest' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->suggest('second', 'Dish', options: ['Pear tart', 'Plum compote']), 'Onion soup', 'Onion soup'];
    yield 'confirm' => [static fn(PromptyFlow $flow): PromptyFlow => $flow->confirm('second', 'Send to the kitchen?'), self::KEY_RIGHT, FALSE];
  }

  #[DataProvider('dataProviderPreviousAnswerThatNoLongerFits')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:select')]
  public function testPreviousAnswerThatNoLongerFits(\Closure $widget, mixed $expected): void {
    // The provider is asked for its widget each time the step is reached, so
    // the second build can change the options or the widget itself.
    $step = new class($widget) implements PromptyStepInterface {

      /**
       * The number of times the step was built.
       */
      protected int $builds = 0;

      /**
       * The widget and arguments of the latest build.
       *
       * @var array{0: string, 1: array<string, mixed>}
       */
      protected array $built = ['', []];

      public function __construct(protected \Closure $widget) {}

      public function key(): string {
        return 'first';
      }

      public function widget(): string {
        /** @var array{0: string, 1: array<string, mixed>} $built */
        $built = ($this->widget)($this->builds++);
        $this->built = $built;

        return $this->built[0];
      }

      public function arguments(array $results): array {
        return $this->built[1];
      }

      public function condition(array $results): bool {
        return TRUE;
      }

    };

    $build = static fn(PromptyFlow $flow): PromptyFlow => $flow->add($step)->text('note', 'Note for the kitchen');

    $r = $this->runFlow($build, self::KEY_ENTER . self::KEY_CTRL_U . self::KEY_ENTER . 'Hot' . self::KEY_ENTER);

    $this->assertSame(['first' => $expected, 'note' => 'Hot'], $r['result']);
  }

  public static function dataProviderPreviousAnswerThatNoLongerFits(): \Iterator {
    yield 'select whose option is gone' => [
      static fn(int $build): array => ['select', ['label' => 'Course', 'options' => $build === 0 ? ['starter' => 'Starter'] : ['main' => 'Main']]],
      'main',
    ];

    yield 'multiselect whose option is gone' => [
      static fn(int $build): array => ['multiselect', ['label' => 'Extras', 'options' => $build === 0 ? self::EXTRAS : ['olives' => 'Olives'], 'default' => $build === 0 ? ['bread'] : ['olives']]],
      ['olives'],
    ];

    yield 'select whose option is now disabled' => [
      static fn(int $build): array => ['select', ['label' => 'Course', 'options' => self::COURSES, 'disabled' => $build === 0 ? [] : ['starter' => 'Sold out']]],
      'main',
    ];

    yield 'multiselect whose option is now disabled' => [
      static fn(int $build): array => ['multiselect', ['label' => 'Extras', 'options' => self::EXTRAS, 'default' => $build === 0 ? ['bread'] : ['olives'], 'disabled' => $build === 0 ? [] : ['bread' => 'Sold out']]],
      ['olives'],
    ];

    yield 'confirm now built as a text' => [
      static fn(int $build): array => $build === 0 ? ['confirm', ['label' => 'Send to the kitchen?']] : ['text', ['label' => 'Note', 'default' => 'Hot']],
      'Hot',
    ];
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testLaterStepWithTransformKeepsItsInput(): void {
    $build = static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->text('guest', 'Guest name')
      ->text('table', 'Table', transform: fn(string $value): string => 'Table ' . $value)
      ->text('note', 'Note for the kitchen');

    $r = $this->runFlow($build, 'Ann' . self::KEY_ENTER . '4' . self::KEY_ENTER . self::KEY_CTRL_U . self::KEY_CTRL_U . 'e' . self::KEY_ENTER . self::KEY_ENTER . 'Hot' . self::KEY_ENTER);

    $this->assertSame(['guest' => 'Anne', 'table' => 'Table 4', 'note' => 'Hot'], $r['result']);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testReplayEndsAtStepWithoutPreviousAnswer(): void {
    $should_show = FALSE;
    $build = static function (PromptyFlow $flow) use (&$should_show): PromptyFlow {
      return $flow
        ->text('guest', 'Guest name')
        ->text('table', 'Table')
          ->when(function () use (&$should_show): bool {
            return $should_show;
          })
        ->text('note', 'Note for the kitchen', validate: function () use (&$should_show): ?string {
          $should_show = TRUE;

          return NULL;
        })
        ->text('extra', 'Extra');
    };

    $r = $this->runFlow($build, 'Ann' . self::KEY_ENTER . 'Hot' . self::KEY_ENTER . self::KEY_CTRL_U . '4' . self::KEY_ENTER . self::KEY_ENTER . 'Bread' . self::KEY_ENTER);

    // Answering the note shows the table step, which the first walk skipped.
    // It has no previous answer, so the replay ends there, before the note.
    $this->assertSame(['guest' => 'Ann', 'table' => '4', 'note' => 'Hot', 'extra' => 'Bread'], $r['result']);
    $this->assertSame('', $r['unread']);
  }

  #[Group('module:text')]
  #[Group('module:select')]
  #[Group('module:flow')]
  public function testSkippedStepShownAgainKeepsItsFirstAnswer(): void {
    $build = static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->select('course', 'Course', options: self::COURSES)
      ->text('dish', 'Dish name')
        ->when(fn(array $r): bool => $r['course'] === 'main')
      ->text('guest', 'Guest name');

    // Main, then Stew. Back twice to the course and pick Starter, which skips
    // the dish. Back again, pick Main and accept the dish default.
    $keystrokes = self::KEY_DOWN . self::KEY_ENTER . 'Stew' . self::KEY_ENTER
      . self::KEY_CTRL_U . self::KEY_CTRL_U . self::KEY_UP . self::KEY_ENTER
      . self::KEY_CTRL_U . self::KEY_DOWN . self::KEY_ENTER . self::KEY_ENTER . 'Ann' . self::KEY_ENTER;

    $r = $this->runFlow($build, $keystrokes);

    $this->assertSame(['course' => 'main', 'dish' => 'Stew', 'guest' => 'Ann'], $r['result']);
    $this->assertSame('', $r['unread']);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskAfterReopenedStepRunsAgain(): void {
    $runs = [];
    $build = static function (PromptyFlow $flow) use (&$runs): PromptyFlow {
      return $flow
        ->text('guest', 'Guest name')
        ->task('ticket', 'Print the ticket', action: function () use (&$runs): bool {
          $runs[] = Prompty::results()['guest'] ?? NULL;

          return TRUE;
        })
        ->text('note', 'Note for the kitchen');
    };

    $r = $this->runFlow($build, 'Ann' . self::KEY_ENTER . self::KEY_CTRL_U . 'e' . self::KEY_ENTER . 'Hot' . self::KEY_ENTER);

    // The task asks nothing, so the key skips it and reopens the guest step.
    $this->assertSame(['guest' => 'Anne', 'ticket' => TRUE, 'note' => 'Hot'], $r['result']);
    $this->assertSame(['Ann', 'Anne'], $runs);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testTaskBeforeReopenedStepIsNotRunAgain(): void {
    $runs = 0;
    $build = static function (PromptyFlow $flow) use (&$runs): PromptyFlow {
      return $flow
        ->task('ticket', 'Print the ticket', action: function () use (&$runs): bool {
          $runs++;

          return TRUE;
        })
        ->text('guest', 'Guest name')
        ->text('note', 'Note for the kitchen');
    };

    $r = $this->runFlow($build, 'Ann' . self::KEY_ENTER . self::KEY_CTRL_U . 'e' . self::KEY_ENTER . 'Hot' . self::KEY_ENTER);

    $this->assertSame(['ticket' => TRUE, 'guest' => 'Anne', 'note' => 'Hot'], $r['result']);
    $this->assertSame(1, $runs);
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testEraseMovesUpTheRowsDrawnSinceTheReopenedStep(): void {
    $r = $this->runFlow(self::textSteps(), 'Ann' . self::KEY_ENTER . self::KEY_CTRL_U . self::KEY_ENTER . '4' . self::KEY_ENTER . 'Hot' . self::KEY_ENTER);

    // The completed guest step is 3 rows and the active table step 4.
    $this->assertStringContainsString("\033[7A\r\033[J", $r['raw']);
  }

  #[DataProvider('dataProviderLegendListsTheBackKey')]
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testLegendListsTheBackKey(array $config, ?string $expected): void {
    $stream = $this->installKeystrokes('Ann' . self::KEY_ENTER . 'Hot' . self::KEY_ENTER, FALSE);
    $raw = '';
    Prompty::configure(...$config, output: function (string $chunk) use (&$raw): void {
      $raw .= $chunk;
    }, legend: TRUE);

    Prompty::flow()
      ->text('guest', 'Guest name')
      ->text('note', 'Note for the kitchen')
      ->run(unicode: FALSE);
    fclose($stream);

    $output = $this->stripAnsi($raw);
    [$guest, $note] = explode('Note for the kitchen', $output, 2);

    // The first step has nothing to step back to.
    $this->assertStringNotContainsString(' back', $guest);

    if ($expected === NULL) {
      $this->assertStringNotContainsString(' back', $note);

      return;
    }

    $this->assertStringContainsString('enter confirm - ' . $expected, $note);
  }

  public static function dataProviderLegendListsTheBackKey(): \Iterator {
    yield 'default key' => [[], 'ctrl+u back'];
    yield 'custom key' => [['back_key' => 'ctrl-b'], 'ctrl+b back'];
    yield 'custom label' => [['labels' => ['legend_back' => 'previous step']], 'ctrl+u previous step'];
    yield 'key turned off' => [['back_key' => ''], NULL];
    yield 'label blank' => [['labels' => ['legend_back' => '']], NULL];
  }

  /**
   * Tests that a widget in a callback of a step does not step the flow back.
   */
  #[DataProvider('dataProviderWidgetInCallbackIgnoresTheKey')]
  #[Group('module:text')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testWidgetInCallbackIgnoresTheKey(\Closure $build): void {
    Prompty::configure(legend: TRUE);
    $seen = [];
    $ask = static function () use (&$seen): string {
      $answer = Prompty::text('Who sits there?');
      $seen[] = $answer;

      return (string) $answer;
    };

    $r = $this->runFlow(static fn(PromptyFlow $flow): PromptyFlow => $build($flow->text('guest', 'Guest name'), $ask), 'Ann' . self::KEY_ENTER . self::KEY_CTRL_U . 'Bea' . self::KEY_ENTER . self::KEY_ENTER);

    $this->assertSame(['Bea'], $seen);
    $this->assertIsArray($r['result']);
    $this->assertSame('Ann', $r['result']['guest']);
    $this->assertStringContainsString("+  Who sits there?\n|  Bea\n", $r['screen']);
  }

  public static function dataProviderWidgetInCallbackIgnoresTheKey(): \Iterator {
    yield 'default of a step' => [static fn(PromptyFlow $flow, \Closure $ask): PromptyFlow => $flow->text('table', 'Table', default: $ask)];

    yield 'action of a task' => [static fn(PromptyFlow $flow, \Closure $ask): PromptyFlow => $flow->task('table', 'Laying the table', static fn(): bool => $ask() === 'Bea')];
  }

  /**
   * Tests that a widget in a callback does not make its step one to reopen.
   */
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testWidgetInCallbackDoesNotAskTheStep(): void {
    $this->setEnvVars(['guest' => 'Ann']);
    $ask = static fn(): string => (string) Prompty::text('Who books?');

    $r = $this->runFlow(static fn(PromptyFlow $flow): PromptyFlow => $flow
      ->text('guest', 'Guest name', default: $ask)
      ->text('table', 'Table'), 'Bea' . self::KEY_ENTER . self::KEY_CTRL_U . '4' . self::KEY_ENTER);

    // The first step took its answer from the environment, so the back key
    // has no step to reopen.
    $this->assertSame(['guest' => 'Ann', 'table' => '4'], $r['result']);
    $this->assertSame('', $r['unread']);
  }

  /**
   * Tests that a widget in a callback does not settle the connector.
   */
  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  public function testWidgetInCallbackDoesNotSettleTheConnector(): void {
    $seen = [];

    $r = $this->runFlow(static function (PromptyFlow $flow) use (&$seen): PromptyFlow {
      return $flow
        ->text('dish', 'Dish name')
          ->children()
            ->text('garnish', 'Garnish', default: static fn(): string => Prompty::confirm('Fresh herbs?') === TRUE ? 'mint' : 'none')
            ->text('note', 'Note')
              ->when(static function (array $results) use (&$seen): bool {
                $seen[] = $results['garnish'];

                return $results['garnish'] === 'mint';
              })
          ->end();
    }, 'soup' . str_repeat(self::KEY_ENTER, 4));

    $this->assertSame(['dish' => 'soup', 'garnish' => 'mint', 'note' => ''], $r['result']);
    $this->assertSame(['mint'], array_values(array_unique($seen, SORT_REGULAR)));
  }

  /**
   * Tests that a widget in a 'failed' callable is outside the failed step.
   */
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testWidgetInFailedMessage(): void {
    $this->setEnvVars(['sauce' => 'plum']);
    $stream = $this->installKeystrokes('tart' . self::KEY_ENTER . self::KEY_CTRL_U . 'Ann' . self::KEY_ENTER, FALSE);
    Prompty::configure(legend: TRUE);

    $output = $this->captureOutputThrows(\RuntimeException::class, 'The gas supply is off.', static fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish name')
        ->children()
          ->text('sauce', 'Sauce', default: static fn(): never => throw new \RuntimeException('The gas supply is off.'))
        ->end()
      ->run(failed: static fn(array $results): string => sprintf('No %s for %s', $results['dish'], Prompty::text('Who waits?')), unicode: FALSE));
    fclose($stream);

    [, $failed] = explode('Who waits?', $output, 2);
    $this->assertStringEndsWith("\r+  Who waits?\n|  Ann\n|\n#  No tart for Ann\n\n", $output);
    $this->assertStringNotContainsString(' back', $failed);
    $this->assertSame(['dish' => 'tart'], Prompty::results());
  }

  /**
   * Tests that a flow in the action of a task leaves the outer flow alone.
   */
  #[Group('module:text')]
  #[Group('module:flow')]
  #[Group('module:tasks')]
  public function testFlowInTaskAction(): void {
    $seen = [];

    $r = $this->runFlow(static function (PromptyFlow $flow) use (&$seen): PromptyFlow {
      return $flow
        ->text('guest', 'Guest name')
        ->task('order', 'Taking the order', static function () use (&$seen): bool {
          $seen[] = Prompty::flow()->text('dish', 'Dish name')->text('sauce', 'Sauce')->run(unicode: FALSE);

          return TRUE;
        })
        ->text('table', 'Table', default: static fn(array $results): string => 'Table of ' . $results['guest']);
      // The first back key reopens the dish, and the second the guest.
    }, 'Ann' . self::KEY_ENTER . 'tart' . self::KEY_ENTER . self::KEY_CTRL_U . 's' . self::KEY_ENTER . 'plum' . self::KEY_ENTER
      . self::KEY_CTRL_U . 'e' . self::KEY_ENTER . 'soup' . self::KEY_ENTER . 'mint' . self::KEY_ENTER . self::KEY_ENTER);

    $this->assertSame(['guest' => 'Anne', 'order' => TRUE, 'table' => 'Table of Anne'], $r['result']);
    $this->assertSame([['dish' => 'tarts', 'sauce' => 'plum'], ['dish' => 'soup', 'sauce' => 'mint']], $seen);
    $this->assertSame($r['result'], Prompty::results());
    $this->assertSame(1, substr_count($r['screen'], 'Guest name'));
    $this->assertStringNotContainsString('tarts', $r['screen']);
    $this->assertSame('', $r['unread']);
  }

  #[Group('module:text')]
  public function testStandaloneWidgetIgnoresTheKey(): void {
    $stream = $this->installKeystrokes(self::KEY_CTRL_U . 'Ann' . self::KEY_ENTER, FALSE);

    $value = NULL;
    $this->captureOutput(function () use (&$value): void {
      $value = Prompty::text('Guest name');
    });

    fclose($stream);

    $this->assertSame('Ann', $value);
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  public function testNoteClosureResolvedAgainAfterBack(): void {
    $calls = [];
    $message = static function (array $r) use (&$calls): string {
      $calls[] = $r['dish'];

      return 'Plate the ' . $r['dish'] . '.';
    };

    $r = $this->runFlow(static fn(PromptyFlow $flow): PromptyFlow => $flow->text('dish', 'Dish name')->note($message)->confirm('send', 'Send order?'), 'pear' . self::KEY_ENTER . self::KEY_CTRL_U . ' tart' . self::KEY_ENTER . self::KEY_ENTER);

    $this->assertSame(['dish' => 'pear tart', 'send' => TRUE], $r['result']);
    $this->assertSame(['pear', 'pear tart'], $calls);
    $this->assertStringContainsString('Plate the pear tart.', $r['screen']);
    $this->assertStringNotContainsString('Plate the pear.', $r['screen']);
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  public function testNoteClosureNotCalledWhenReplayed(): void {
    $calls = [];
    $message = static function (array $r) use (&$calls): string {
      $calls[] = $r['dish'];

      return 'Plate the ' . $r['dish'] . '.';
    };

    $r = $this->runFlow(static fn(PromptyFlow $flow): PromptyFlow => $flow->text('dish', 'Dish name')->note($message)->text('table', 'Table')->confirm('send', 'Send order?'), 'pear' . self::KEY_ENTER . '4' . self::KEY_ENTER . self::KEY_CTRL_U . self::KEY_ENTER . self::KEY_ENTER);

    $this->assertSame(['dish' => 'pear', 'table' => '4', 'send' => TRUE], $r['result']);
    $this->assertSame(['pear'], $calls);
    $this->assertSame(1, substr_count($r['screen'], 'Plate the pear.'));
  }

  #[DataProvider('dataProviderBackKeySetting')]
  #[Group('module:text')]
  #[Group('module:flow')]
  public function testBackKeySetting(?string $back_key, string $keystrokes, array $expected): void {
    $r = $this->runFlow(static fn(PromptyFlow $flow): PromptyFlow => $flow->text('guest', 'Guest name')->text('table', 'Table'), $keystrokes, $back_key);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderBackKeySetting(): \Iterator {
    $enter = self::KEY_ENTER;

    yield 'default ctrl-u' => [NULL, 'Ann' . $enter . self::KEY_CTRL_U . 'e' . $enter . '4' . $enter, ['guest' => 'Anne', 'table' => '4']];
    yield 'custom key' => ['ctrl-b', 'Ann' . $enter . "\x02" . 'e' . $enter . '4' . $enter, ['guest' => 'Anne', 'table' => '4']];
    yield 'ctrl-u does nothing under a custom key' => ['ctrl-b', 'Ann' . $enter . self::KEY_CTRL_U . '4' . $enter, ['guest' => 'Ann', 'table' => '4']];
    yield 'turned off' => ['', 'Ann' . $enter . self::KEY_CTRL_U . '4' . $enter, ['guest' => 'Ann', 'table' => '4']];
  }

  #[Group('module:text')]
  #[Group('module:flow')]
  public function testBackKeyInFlowIsScopedToThatFlow(): void {
    $during = NULL;

    $label = static function () use (&$during): string {
      $during = Prompty::config()['back_key'];

      return 'Guest name';
    };

    $this->runFlow(static fn(PromptyFlow $flow): PromptyFlow => $flow->text('guest', $label, discovered: 'Ann'), '', 'ctrl-b');

    $this->assertSame('ctrl-b', $during);
    $this->assertSame('ctrl-u', Prompty::config()['back_key']);
  }

  public function testBackKeyConfigured(): void {
    $this->createAndSetInstance();

    Prompty::configure(back_key: 'ctrl-z');
    $this->assertSame('ctrl-z', Prompty::config()['back_key']);

    Prompty::configure(back_key: '');
    $this->assertSame('', Prompty::config()['back_key']);
  }

  #[DataProvider('dataProviderBackKeyRejected')]
  public function testBackKeyRejected(string $back_key): void {
    $this->createAndSetInstance();

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage(sprintf('Back key "%s" for "back_key" is not valid. Use a Ctrl key from "ctrl-a" to "ctrl-z" other than "ctrl-c", "ctrl-h", "ctrl-i", "ctrl-j" and "ctrl-m", or "" to turn stepping back off.', $back_key));

    Prompty::configure(back_key: $back_key);
  }

  public static function dataProviderBackKeyRejected(): \Iterator {
    yield 'cancel key' => ['ctrl-c'];
    yield 'backspace' => ['ctrl-h'];
    yield 'tab' => ['ctrl-i'];
    yield 'enter as ctrl-j' => ['ctrl-j'];
    yield 'enter as ctrl-m' => ['ctrl-m'];
    yield 'plain letter' => ['u'];
    yield 'uppercase' => ['CTRL-U'];
    yield 'digit' => ['ctrl-1'];
    yield 'named key' => ['escape'];
  }

  public function testRejectedBackKeyLeavesConfigurationUnchanged(): void {
    $this->createAndSetInstance();

    try {
      Prompty::configure(width: 50, back_key: 'ctrl-c');
    }
    catch (\InvalidArgumentException) {
      // The rejection is expected; the configuration is asserted below.
    }

    $this->assertSame('ctrl-u', Prompty::config()['back_key']);
    $this->assertSame(80, Prompty::config()['width']);
  }

  #[DataProvider('dataProviderReadKeyNamesControlBytes')]
  #[Group('module:input')]
  public function testReadKeyNamesControlBytes(string $byte, string $expected): void {
    $stream = $this->installKeystrokes($byte);
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);

    $this->assertSame($expected, (new PromptyKeyReader($this->promptyRuntime($p)))->readKey());

    fclose($stream);
  }

  public static function dataProviderReadKeyNamesControlBytes(): \Iterator {
    yield 'ctrl-a' => ["\x01", 'ctrl-a'];
    yield 'ctrl-b' => ["\x02", 'ctrl-b'];
    yield 'ctrl-u' => ["\x15", 'ctrl-u'];
    yield 'ctrl-z' => ["\x1a", 'ctrl-z'];
    yield 'ctrl-c stays cancel' => ["\x03", 'ctrl-c'];
    yield 'ctrl-h stays backspace' => ["\x08", 'backspace'];
    yield 'tab' => ["\t", 'tab'];
    yield 'line feed' => ["\n", 'enter'];
    yield 'carriage return' => ["\r", 'enter'];
    yield 'nul stays a byte' => ["\x00", "\x00"];
    yield 'file separator stays a byte' => ["\x1c", "\x1c"];
    yield 'printable letter' => ['u', 'u'];
  }

  /**
   * Tests stepping back without a widget, so the module runs on its own.
   */
  #[Group('module:flow')]
  public function testStepsBackWithoutWidget(): void {
    $this->installKeystrokes('a' . self::KEY_CTRL_U . 'bc', FALSE);
    $p = $this->getStaticProperty('instance');
    $this->assertInstanceOf(Prompty::class, $p);

    $reader = new PromptyKeyReader($this->promptyRuntime($p));

    $ask = static function (PromptyRuntime $runtime, PromptyStepContext $context) use ($reader): ?string {
      $context->recordAsked();
      $key = $reader->readKey();

      if ($context->requestBack($key)) {
        return NULL;
      }

      $context->recordInput($key);

      return $key;
    };

    $flow = Prompty::flow();
    $this->callProtected($flow, 'addStep', 'dish', $ask);
    $this->callProtected($flow, 'addStep', 'course', $ask);

    $this->captureOutput(static function () use ($flow, &$results): void {
      $results = $flow->run();
    });

    $this->assertSame(['dish' => 'b', 'course' => 'c'], $results);
  }

}
