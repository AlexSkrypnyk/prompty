<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests widgets and flows that answer without reading input.
 *
 * Most tests make keystrokes available and assert that none is read, so a
 * widget that fell through to its interactive loop would be caught. The
 * tests that switch input back on assert that the keystrokes are read.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:base')]
final class PromptyNonInteractiveTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];

  protected const array EXTRAS = ['bread' => 'Bread', 'olives' => 'Olives', 'herbs' => 'Herbs'];

  protected const array DISHES = ['pear tart', 'onion soup', 'plum compote'];

  /**
   * Keystrokes that would change every widget's answer if they were read.
   */
  protected const string KEYSTROKES = "\x1b[B x\n";

  /**
   * Run a call with input switched off and keystrokes available.
   *
   * @param callable $call
   *   The widget or flow call under test.
   * @param bool $is_in_flow
   *   Whether to mark a flow as already running.
   *
   * @return array{result: mixed, output: string}
   *   The call's return value and its ANSI-stripped output.
   */
  protected function runNonInteractive(callable $call, bool $is_in_flow = FALSE): array {
    $stream = $this->installKeystrokes(self::KEYSTROKES, $is_in_flow);
    Prompty::configure(interactive: FALSE);

    $result = NULL;
    $output = $this->captureOutput(function () use ($call, &$result): void {
      $result = $call();
    });

    $this->assertSame(0, ftell($stream), 'A non-interactive call read input.');
    fclose($stream);

    return ['result' => $result, 'output' => $output];
  }

  #[DataProvider('dataProviderWidgetAnswersWithDefault')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testWidgetAnswersWithDefault(\Closure $widget, mixed $expected, string $expected_display): void {
    $r = $this->runNonInteractive($widget);

    $this->assertSame($expected, $r['result']);
    $this->assertStringContainsString('|  ' . $expected_display, $r['output']);
  }

  public static function dataProviderWidgetAnswersWithDefault(): \Iterator {
    yield 'text default' => [fn(): mixed => Prompty::text('Dish name', default: 'pear tart', placeholder: 'onion soup'), 'pear tart', 'pear tart'];
    yield 'text default is not trimmed' => [fn(): mixed => Prompty::text('Dish name', default: ' pear tart '), ' pear tart ', ' pear tart '];
    yield 'text empty default ignores the placeholder' => [fn(): mixed => Prompty::text('Dish name', placeholder: 'pear tart'), '', ''];
    yield 'text default is made printable' => [fn(): mixed => Prompty::text('Dish name', default: "pear\ttart"), 'pear tart', 'pear tart'];
    yield 'suggest default' => [fn(): mixed => Prompty::suggest('Dish name', options: self::DISHES, default: 'pear tart', placeholder: 'onion soup'), 'pear tart', 'pear tart'];
    yield 'suggest empty default ignores the placeholder' => [fn(): mixed => Prompty::suggest('Dish name', options: self::DISHES, placeholder: 'pear tart'), '', ''];
    yield 'select default' => [fn(): mixed => Prompty::select('Course', options: self::COURSES, default: 'dessert'), 'dessert', 'Dessert'];
    yield 'select empty default takes the first option' => [fn(): mixed => Prompty::select('Course', options: self::COURSES), 'starter', 'Starter'];
    yield 'select numeric keys are returned as strings' => [fn(): mixed => Prompty::select('Table', options: ['4' => 'Table 4', '7' => 'Table 7']), '4', 'Table 4'];
    yield 'multiselect default' => [fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: ['herbs', 'bread']), ['bread', 'herbs'], 'Bread, Herbs'];
    yield 'multiselect default deduplicated' => [fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: ['olives', 'olives']), ['olives'], 'Olives'];
    yield 'multiselect numeric default' => [fn(): mixed => Prompty::multiselect('Seats', options: ['1' => 'Seat 1', '2' => 'Seat 2'], default: [2]), ['2'], 'Seat 2'];
    yield 'multiselect empty default selects nothing' => [fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS), [], 'None'];
    yield 'confirm default yes' => [fn(): mixed => Prompty::confirm('Send order?'), TRUE, 'Yes'];
    yield 'confirm default no' => [fn(): mixed => Prompty::confirm('Send order?', default: FALSE), FALSE, 'No'];
  }

  #[DataProvider('dataProviderDiscoveredWinsOverDefault')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testDiscoveredWinsOverDefault(\Closure $widget, mixed $expected): void {
    $r = $this->runNonInteractive($widget);

    $this->assertSame($expected, $r['result']);
  }

  public static function dataProviderDiscoveredWinsOverDefault(): \Iterator {
    yield 'text' => [fn(): mixed => Prompty::text('Dish name', default: 'pear tart', discovered: 'onion soup'), 'onion soup'];
    yield 'text blank discovered takes the default' => [fn(): mixed => Prompty::text('Dish name', default: 'pear tart', placeholder: 'onion soup', discovered: '  '), 'pear tart'];
    yield 'text blank discovered ignores the placeholder' => [fn(): mixed => Prompty::text('Dish name', placeholder: 'onion soup', discovered: ''), ''];
    yield 'suggest' => [fn(): mixed => Prompty::suggest('Dish name', options: self::DISHES, default: 'pear tart', discovered: 'plum compote'), 'plum compote'];
    yield 'suggest blank discovered takes the default' => [fn(): mixed => Prompty::suggest('Dish name', options: self::DISHES, default: 'pear tart', placeholder: 'onion soup', discovered: '  '), 'pear tart'];
    yield 'select' => [fn(): mixed => Prompty::select('Course', options: self::COURSES, default: 'main', discovered: 'dessert'), 'dessert'];
    yield 'multiselect' => [fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: ['bread'], discovered: 'olives,herbs'), ['olives', 'herbs']];
    yield 'multiselect blank discovered selects nothing' => [fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: ['bread'], discovered: ''), []];
    yield 'confirm' => [fn(): mixed => Prompty::confirm('Send order?', default: TRUE, discovered: 'no'), FALSE];
  }

  #[DataProvider('dataProviderInvalidValueThrows')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testInvalidValueThrows(\Closure $widget, string $message): void {
    $stream = $this->installKeystrokes(self::KEYSTROKES, FALSE);
    Prompty::configure(interactive: FALSE);

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, $message, $widget);

    $this->assertSame('', $output);
    $this->assertSame(0, ftell($stream));
    fclose($stream);
  }

  public static function dataProviderInvalidValueThrows(): \Iterator {
    yield 'select default' => [fn(): mixed => Prompty::select('Course', options: self::COURSES, default: 'pudding'), 'Default value "pudding" for "Course" is not a valid option. Available options: starter, main, dessert.'];
    yield 'select discovered' => [fn(): mixed => Prompty::select('Course', options: self::COURSES, discovered: 'pudding'), 'Discovered value "pudding" for "Course" is not a valid option. Available options: starter, main, dessert.'];
    yield 'select without options' => [fn(): mixed => Prompty::select('Course'), 'No options declared for "Course". Provide at least one option.'];
    yield 'suggest without options' => [fn(): mixed => Prompty::suggest('Dish name'), 'No options declared for "Dish name". Provide at least one option.'];
    yield 'multiselect default' => [fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, default: ['honey']), 'Default value "honey" for "Extras" is not a valid option. Available options: bread, olives, herbs.'];
    yield 'confirm discovered' => [fn(): mixed => Prompty::confirm('Send order?', discovered: 'maybe'), 'Discovered value "maybe" for "Send order?" is not a valid answer. Accepted values: 1, true, yes, 0, false, no.'];
  }

  /**
   * Tests that exception messages hold the label without escape sequences.
   *
   * @param class-string<\Throwable> $exception
   *   The exception the widget throws.
   * @param \Closure $widget
   *   The widget call that throws.
   * @param string $message
   *   The expected exception message.
   */
  #[DataProvider('dataProviderLabelEscapesAreRemovedFromMessages')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:tasks')]
  #[Group('module:select')]
  public function testLabelEscapesAreRemovedFromMessages(string $exception, \Closure $widget, string $message): void {
    Prompty::configure(interactive: FALSE);

    $this->captureOutputThrows($exception, $message, $widget);
  }

  public static function dataProviderLabelEscapesAreRemovedFromMessages(): \Iterator {
    $label = "Pl\033[2Jat\u{009B}ing\033]0;title\x07";

    yield 'no options' => [\InvalidArgumentException::class, fn(): mixed => Prompty::select($label), 'No options declared for "Plating". Provide at least one option.'];
    yield 'negative scroll' => [\InvalidArgumentException::class, fn(): mixed => Prompty::select($label, options: self::COURSES, scroll: -1), 'Scroll size -1 for "Plating" is not valid. Use 0 to show every option, or the number of options to show at once.'];
    yield 'unknown order' => [\InvalidArgumentException::class, fn(): mixed => Prompty::multiselect($label, options: self::EXTRAS, order: 'random'), 'Order "random" for "Plating" is not valid. Use "options", "default" or "selection".'];
    yield 'order closure returns a string' => [\UnexpectedValueException::class, fn(): mixed => Prompty::multiselect($label, options: self::EXTRAS, default: ['bread', 'herbs'], order: fn(string $a, string $b): string => 'first'), 'Order for "Plating" returned string. An order closure compares 2 option keys and returns an int, as for usort().'];
    yield 'transform returns an int' => [\UnexpectedValueException::class, fn(): mixed => Prompty::text($label, default: 'pear tart', transform: fn(string $value): int => 1), 'Transform for "Plating" returned int. A transform returns a string, the type the widget answers with.'];
    yield 'validator returns a bool' => [\UnexpectedValueException::class, fn(): mixed => Prompty::text($label, default: 'pear tart', validate: fn(string $value): bool => FALSE), 'Validator for "Plating" returned bool. A validator returns NULL for a valid answer or an error message string.'];
    yield 'task success callable returns an int' => [\UnexpectedValueException::class, fn(): mixed => Prompty::task($label, action: fn(): bool => TRUE, success: fn(): int => 1), 'The success callable for task "Plating" returned int. It must return the text to draw.'];
  }

  #[DataProvider('dataProviderHelpIsNotDrawn')]
  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:suggest')]
  #[Group('module:confirm')]
  #[Group('module:select')]
  public function testHelpIsNotDrawn(\Closure $widget): void {
    $r = $this->runNonInteractive($widget);

    $this->assertStringNotContainsString('Leave blank for takeaway.', $r['output']);
  }

  public static function dataProviderHelpIsNotDrawn(): \Iterator {
    yield 'text' => [fn(): mixed => Prompty::text('Guest name', help: 'Leave blank for takeaway.')];
    yield 'select' => [fn(): mixed => Prompty::select('Course', options: self::COURSES, help: 'Leave blank for takeaway.')];
    yield 'multiselect' => [fn(): mixed => Prompty::multiselect('Extras', options: self::EXTRAS, help: 'Leave blank for takeaway.')];
    yield 'suggest' => [fn(): mixed => Prompty::suggest('Dish name', options: self::DISHES, help: 'Leave blank for takeaway.')];
    yield 'confirm' => [fn(): mixed => Prompty::confirm('Send order?', help: 'Leave blank for takeaway.')];
  }

  #[Group('module:text')]
  #[Group('module:multiselect')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  #[Group('module:select')]
  public function testFlowAnswersEveryStep(): void {
    $r = $this->runNonInteractive(fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish name', placeholder: 'pear tart')
      ->select('course', 'Course', options: self::COURSES, default: 'main')
      ->multiselect('extras', 'Extras', options: self::EXTRAS, default: ['bread'])
      ->confirm('send', 'Send order?')
      ->run(intro: 'Compose an order', outro: 'Order sent!', cancelled: 'Order cancelled.'));

    $this->assertSame(['dish' => '', 'course' => 'main', 'extras' => ['bread'], 'send' => TRUE], $r['result']);
    $this->assertStringContainsString('Compose an order', $r['output']);
    $this->assertStringContainsString('Order sent!', $r['output']);
    $this->assertStringNotContainsString('Order cancelled.', $r['output']);
  }

  #[Group('module:text')]
  #[Group('module:select')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  public function testFlowEnvironmentWinsOverDefault(): void {
    $this->setEnvVars(['dish' => 'onion soup', 'course' => 'dessert', 'send' => 'no']);

    $r = $this->runNonInteractive(fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish name', default: 'pear tart')
      ->select('course', 'Course', options: self::COURSES, default: 'main')
      ->confirm('send', 'Send order?', discovered: 'yes')
      ->run());

    $this->assertSame(['dish' => 'onion soup', 'course' => 'dessert', 'send' => TRUE], $r['result']);
  }

  #[Group('module:multiselect')]
  #[Group('module:flow')]
  #[Group('module:select')]
  #[Group('module:flow-tree')]
  public function testNestedFlowFollowsConditions(): void {
    $r = $this->runNonInteractive(fn(): mixed => Prompty::flow()
      ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'])
        ->children()
          ->select('method', 'Method', options: ['baked' => 'Baked', 'poached' => 'Poached'], default: 'poached')
            ->when(fn(array $r): bool => $r['course'] === 'main')
          ->multiselect('finishes', 'Finishes', options: ['glazed' => 'Glazed', 'dusted' => 'Dusted'])
            ->when(fn(array $r): bool => $r['course'] === 'dessert')
        ->end()
      ->run());

    $this->assertSame(['course' => 'main', 'method' => 'poached', 'finishes' => NULL], $r['result']);
    $this->assertStringContainsString('Poached', $r['output']);
    $this->assertStringNotContainsString('Finishes', $r['output']);
  }

  #[DataProvider('dataProviderFlowArgument')]
  #[Group('module:select')]
  #[Group('module:flow')]
  public function testFlowArgument(bool $is_global_interactive, bool|string|null $is_flow_interactive, string $keystrokes, ?array $expected, bool $is_global_interactive_after): void {
    $stream = $this->installKeystrokes($keystrokes, FALSE);
    Prompty::configure(interactive: $is_global_interactive);

    $result = NULL;
    $this->captureOutput(function () use ($is_flow_interactive, &$result): void {
      $result = Prompty::flow()->select('course', 'Course', options: self::COURSES)->run(interactive: $is_flow_interactive);
    });

    $this->assertSame($expected, $result);
    $this->assertSame($is_global_interactive_after, Prompty::config()['interactive']);
    fclose($stream);
  }

  public static function dataProviderFlowArgument(): \Iterator {
    yield 'flow switches input off' => [TRUE, FALSE, "\x1b[B\n", ['course' => 'starter'], TRUE];
    yield 'flow switches input back on' => [FALSE, TRUE, "\x1b[B\n", ['course' => 'main'], FALSE];
    yield 'flow keeps the global setting' => [FALSE, NULL, "\x1b[B\n", ['course' => 'starter'], FALSE];
    yield 'interactive flow cancels at the end of input' => [TRUE, NULL, '', NULL, TRUE];
    yield 'flow auto reads the injected keystrokes' => [FALSE, 'auto', "\x1b[B\n", ['course' => 'main'], FALSE];
  }

  #[Group('module:select')]
  public function testConfigureAutoReadsInjectedKeystrokes(): void {
    $stream = $this->installKeystrokes("\x1b[B\n", FALSE);
    Prompty::configure(interactive: FALSE);
    Prompty::configure(interactive: 'auto');

    $result = NULL;
    $this->captureOutput(function () use (&$result): void {
      $result = Prompty::select('Course', options: self::COURSES);
    });

    $this->assertTrue(Prompty::config()['interactive']);
    $this->assertSame('main', $result);
    fclose($stream);
  }

  #[Group('module:select')]
  #[Group('module:flow')]
  public function testFlowRejectsUnknownInteractive(): void {
    $stream = $this->installKeystrokes("\x1b[B\n", FALSE);
    Prompty::configure(interactive: FALSE);

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, 'Interactive "always" for "interactive" is not valid. Use TRUE to read input, FALSE to answer without reading it, or "auto" to read input only when STDIN is a terminal.', fn(): mixed => Prompty::flow()->select('course', 'Course', options: self::COURSES)->run(interactive: 'always'));

    $this->assertSame('', $output);
    $this->assertFalse(Prompty::config()['interactive']);
    $this->assertSame(0, ftell($stream));
    fclose($stream);
  }

  #[Group('module:text')]
  #[Group('module:confirm')]
  #[Group('module:flow')]
  public function testStandaloneWidgetsBetweenFlowsFollowTheGlobalSetting(): void {
    $r = $this->runNonInteractive(function (): array {
      $first = Prompty::flow()->text('dish', 'Dish name', default: 'pear tart')->run();
      $note = Prompty::text('Kitchen note', default: 'no nuts');
      $second = Prompty::flow()->confirm('send', 'Send order?', default: FALSE)->run();

      return [$first, $note, $second];
    });

    $this->assertSame([['dish' => 'pear tart'], 'no nuts', ['send' => FALSE]], $r['result']);
  }

}
