<?php

declare(strict_types=1);

namespace AlexSkrypnyk\Prompty\Tests\Unit\Prompty;

use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyBox;
use AlexSkrypnyk\Prompty\PromptyConfig;
use AlexSkrypnyk\Prompty\PromptyControl;
use AlexSkrypnyk\Prompty\PromptyFlowRunner;
use AlexSkrypnyk\Prompty\PromptyInputBuffer;
use AlexSkrypnyk\Prompty\PromptyKeyReader;
use AlexSkrypnyk\Prompty\PromptyOutput;
use AlexSkrypnyk\Prompty\PromptyTable;
use AlexSkrypnyk\Prompty\PromptyTask;
use AlexSkrypnyk\Prompty\PromptyValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversClassesThatExtendClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests plain mode, which prints a question once and reads a line.
 */
#[CoversClass(Prompty::class)]
#[CoversClass(PromptyBox::class)]
#[CoversClass(PromptyConfig::class)]
#[CoversClass(PromptyControl::class)]
#[CoversClass(PromptyFlowRunner::class)]
#[CoversClass(PromptyInputBuffer::class)]
#[CoversClass(PromptyKeyReader::class)]
#[CoversClass(PromptyOutput::class)]
#[CoversClass(PromptyTable::class)]
#[CoversClass(PromptyTask::class)]
#[CoversClassesThatExtendClass(PromptyControl::class)]
#[Group('unit')]
#[Group('module:input')]
final class PromptyPlainTest extends PromptyTestCase {

  protected const array COURSES = ['starter' => 'Starter', 'main' => 'Main', 'dessert' => 'Dessert'];

  protected const array DISHES = ['Mains' => ['stew' => 'Lentil Stew'], 'Desserts' => ['tart' => 'Pear Tart', 'compote' => 'Plum Compote'], 'soup' => 'Onion Soup'];

  /**
   * Tests the answer to the lines typed, and that no escape sequence is drawn.
   */
  #[DataProvider('dataProviderAnswer')]
  #[Group('module:text')]
  public function testAnswer(string $widget, array $arguments, string $lines, mixed $expected): void {
    $r = $this->runPlain($widget, $arguments, $lines);

    $this->assertSame($expected, $r['result']);
    $this->assertStringNotContainsString("\033", $r['raw']);
    $this->assertStringStartsWith("Course\n", $r['output']);
    $this->assertStringEndsWith("\n\n", $r['output']);
  }

  public static function dataProviderAnswer(): \Iterator {
    yield 'text' => ['text', [], "pear tart\n", 'pear tart'];
    yield 'text, no newline at the end' => ['text', [], 'pear tart', 'pear tart'];
    yield 'text, windows newline' => ['text', [], "pear tart\r\n", 'pear tart'];
    yield 'text, default' => ['text', ['default' => 'soup'], "\n", 'soup'];
    yield 'text, zero' => ['text', ['default' => 'soup'], "0\n", '0'];
    yield 'text, default cleared' => ['text', ['default' => 'soup'], " \n", ''];
    yield 'text, only an arrow key' => ['text', ['default' => 'soup'], self::KEY_UP . "\n", 'soup'];
    yield 'text, escape sequence' => ['text', [], "pear\033[31m tart\n", 'pear tart'];
    yield 'text, editor key' => ['text', ['editor' => TRUE], self::KEY_CTRL_G . "soup\n", 'soup'];
    yield 'text, transformed' => ['text', ['transform' => strtoupper(...)], "soup\n", 'SOUP'];
    yield 'text, required' => ['text', ['required' => TRUE], "\n \nsoup\n", 'soup'];
    yield 'text, validated' => ['text', ['validate' => static fn(string $dish): ?string => $dish === 'soup' ? 'No soup.' : NULL], "soup\nstew\n", 'stew'];

    if (Prompty::has('textarea')) {
      yield 'textarea' => ['textarea', [], "No nuts.\n\nCream.\n.\n", "No nuts.\n\nCream."];
      yield 'textarea, end of the input' => ['textarea', [], "No nuts.\n", 'No nuts.'];
      yield 'textarea, default' => ['textarea', ['default' => "No nuts.\nCream."], ".\n", "No nuts.\nCream."];
      yield 'textarea, default cleared' => ['textarea', ['default' => 'No nuts.'], "\n.\n", ''];
      yield 'textarea, cancelled on a later line' => ['textarea', [], "No nuts.\n:cancel\n", NULL];
      yield 'textarea, nothing typed' => ['textarea', [], '', NULL];
    }

    if (Prompty::has('password')) {
      yield 'password' => ['password', [], "quince73\n", 'quince73'];
      yield 'password, cancelled with a byte' => ['password', [], 'quin' . self::KEY_CTRL_C, NULL];
    }

    if (Prompty::has('number')) {
      yield 'number' => ['number', [], "4\n", 4];
      yield 'number, spaces' => ['number', [], " -4 \n", -4];
      yield 'number, default' => ['number', ['default' => 2], "\n", 2];
      yield 'number, no default' => ['number', [], "\n4\n", 4];
      yield 'number, default after a rejected line' => ['number', ['default' => 2, 'max' => 12], "40\nsoup\n\n", 2];
    }

    if (Prompty::has('select')) {
      yield 'select' => ['select', ['options' => self::COURSES], "3\n", 'dessert'];
      yield 'select, first by default' => ['select', ['options' => self::COURSES], "\n", 'starter'];
      yield 'select, default' => ['select', ['options' => self::COURSES, 'default' => 'main'], "\n", 'main'];
      yield 'select, out of range' => ['select', ['options' => self::COURSES], "0\n4\n99999999999999999999\nMain\n2\n", 'main'];
      yield 'select, disabled' => ['select', ['options' => self::COURSES, 'disabled' => ['main' => '']], "2\n3\n", 'dessert'];
      yield 'select, headings' => ['select', ['options' => self::DISHES, 'scroll' => 1], "4\n", 'soup'];
      yield 'select, filter' => ['select', ['options' => self::COURSES, 'disabled' => ['starter' => ''], 'filter' => TRUE], "main\n1\n2\n", 'main'];
      yield 'select, numeric keys' => ['select', ['options' => ['4' => 'Table 4', '7' => 'Table 7']], "2\n", '7'];
    }

    if (Prompty::has('multiselect')) {
      $options = ['options' => self::COURSES];
      yield 'multiselect' => ['multiselect', $options, "3, 1\n", ['starter', 'dessert']];
      yield 'multiselect, spaces and a repeat' => ['multiselect', $options, "3 1 3\n", ['starter', 'dessert']];
      yield 'multiselect, order of selection' => ['multiselect', $options + ['order' => 'selection'], "3,1\n", ['dessert', 'starter']];
      yield 'multiselect, default' => ['multiselect', $options + ['default' => ['main']], "\n", ['main']];
      yield 'multiselect, none' => ['multiselect', $options + ['default' => ['main']], "0\n", []];
      yield 'multiselect, 1 wrong number' => ['multiselect', $options, "1,4\n0,1\n2\n", ['main']];
      yield 'multiselect, disabled' => ['multiselect', $options + ['disabled' => ['main' => 'Sold out']], "1,2\n1\n", ['starter']];
      yield 'multiselect, filter' => ['multiselect', $options + ['filter' => TRUE], "main\n3,2\n", ['main', 'dessert']];
      yield 'multiselect, limits' => ['multiselect', $options + ['min' => 1, 'max' => 2], "\n1,2,3\n1,2\n", ['starter', 'main']];
    }

    if (Prompty::has('suggest')) {
      yield 'suggest' => ['suggest', ['options' => self::COURSES], "Side\n", 'Side'];
      yield 'suggest, default' => ['suggest', ['options' => self::COURSES, 'default' => 'Main'], "\n", 'Main'];
      yield 'suggest, closure' => ['suggest', ['options' => static fn(string $typed): array => []], "Side\n", 'Side'];
    }

    if (Prompty::has('confirm')) {
      foreach (['yes' => TRUE, 'NO' => FALSE, 'n' => FALSE, 'Y' => TRUE, '1' => TRUE, 'false' => FALSE] as $line => $answer) {
        yield 'confirm, ' . $line => ['confirm', ['default' => !$answer], $line . "\n", $answer];
      }

      yield 'confirm, default' => ['confirm', ['default' => FALSE], "\n", FALSE];
      yield 'confirm, not an answer' => ['confirm', [], "maybe\nno\n", FALSE];
      yield 'confirm, cancels' => ['confirm', ['cancel_on_no' => TRUE], "no\n", NULL];
    }

    if (Prompty::has('pause')) {
      yield 'pause' => ['pause', [], "\n", TRUE];
      yield 'pause, text' => ['pause', ['enter_only' => TRUE], "go\n", TRUE];
    }
  }

  /**
   * Tests that every widget can be cancelled.
   */
  #[DataProvider('dataProviderCancel')]
  #[Group('module:text')]
  public function testCancel(string $widget, array $arguments, string $lines): void {
    $r = $this->runPlain($widget, $arguments, $lines);

    $this->assertNull($r['result']);
    $this->assertStringEndsWith(": \n(cancelled)\n\n", $r['output']);
  }

  public static function dataProviderCancel(): \Iterator {
    foreach (['text', 'textarea', 'password', 'number', 'select', 'multiselect', 'suggest', 'path', 'confirm', 'pause'] as $widget) {
      // A provider has to yield a row in every build.
      if ($widget === 'text' || Prompty::has($widget)) {
        $arguments = in_array($widget, ['select', 'multiselect', 'suggest'], TRUE) ? ['options' => self::COURSES] : [];

        yield $widget . ', command' => [$widget, $arguments, " :cancel \n"];
        yield $widget . ', end of the input' => [$widget, $arguments, ''];
      }
    }
  }

  #[DataProvider('dataProviderOutput')]
  #[Group('module:text')]
  public function testOutput(string $widget, array $arguments, string $lines, string $expected, array $config = []): void {
    $this->assertSame($expected, $this->runPlain($widget, $arguments, $lines, $config)['output']);
  }

  public static function dataProviderOutput(): \Iterator {
    yield 'text' => ['text', ['default' => 'soup', 'placeholder' => 'stew', 'description' => "Hot.\nOr cold.", 'help' => 'One word.'], "\n", "Course\nHot.\nOr cold.\nOne word.\nEnter text [soup]: \n\n"];
    yield 'text, placeholder' => ['text', ['placeholder' => 'stew'], "\n", "Course\nstew\nEnter text: \n\n"];
    yield 'text, rejected' => ['text', ['required' => TRUE], "\nsoup\n", "Course\nEnter text: \nError: Required.\nEnter text: \n\n"];
    yield 'text, no step to go back to' => ['text', [], ":back\nsoup\n", "Course\nEnter text: \nError: There is no earlier step.\nEnter text: \n\n"];
    yield 'text, legend' => ['text', [], "soup\n", "Course\nEnter :cancel to cancel.\nEnter text: \n\n", ['legend' => TRUE]];
    yield 'text, timeout' => ['text', ['default' => 'soup', 'timeout' => 5], self::KEY_TIMEOUT, "Course\nContinuing in 5 s.\nEnter text [soup]: \nCourse\nsoup\n\n"];
    yield 'text, answered in time' => ['text', ['default' => 'soup', 'timeout' => 5], "stew\n", "Course\nContinuing in 5 s.\nEnter text [soup]: \n\n"];
    yield 'text, discovered' => ['text', ['discovered' => 'stew'], '', "Course\nstew\n\n"];

    if (Prompty::has('textarea')) {
      yield 'textarea' => ['textarea', ['default' => "No nuts.\nCream."], ".\n", "Course\nEnter lines of text, then a line with only a period (.) [No nuts. / Cream.]: \n\n"];
    }

    if (Prompty::has('password')) {
      yield 'password' => ['password', ['required' => TRUE], "\nquince73\n", "Course\nEnter text, which stays hidden: \nError: Required.\nEnter text, which stays hidden: \n\n"];
    }

    if (Prompty::has('number')) {
      yield 'number' => ['number', ['default' => 2, 'min' => 1, 'max' => 12], "40\n4\n", "Course\nEnter a whole number from 1 to 12 [2]: \nError: Enter a whole number from 1 to 12.\nEnter a whole number from 1 to 12 [2]: \n\n"];
    }

    if (Prompty::has('select')) {
      yield 'select' => ['select', ['options' => self::DISHES, 'hints' => ['tart' => "Sweet.\nCold."], 'disabled' => ['compote' => 'Sold out', 'soup' => ''], 'default' => 'tart'], "3\n\n", "Course\n  Mains\n    1. Lentil Stew\n  Desserts\n    2. Pear Tart\n       Sweet.\n       Cold.\n    3. Plum Compote (not available: Sold out)\n\n  4. Onion Soup (not available)\nEnter a number [2]: \nError: Plum Compote (not available: Sold out)\nEnter a number [2]: \n\n"];
      yield 'select, out of range' => ['select', ['options' => ['main' => 'Main']], "2\n\n", "Course\n  1. Main\nEnter a number [1]: \nError: Enter a whole number from 1 to 1.\nEnter a number [1]: \n\n"];
    }

    if (Prompty::has('multiselect')) {
      yield 'multiselect' => ['multiselect', ['options' => self::COURSES, 'default' => ['dessert', 'starter'], 'max' => 2], "\n", "Course\n  1. Starter\n  2. Main\n  3. Dessert\nChoose at most 2.\nEnter numbers separated by commas, or 0 for none [1,3]: \n\n"];
    }

    if (Prompty::has('suggest')) {
      yield 'suggest' => ['suggest', ['options' => self::COURSES, 'default' => 'Main', 'scroll' => 2], "\n", "Course\nSuggestions: Starter, Main, 1 more\nEnter text [Main]: \n\n"];
      yield 'suggest, none' => ['suggest', ['options' => static fn(string $typed): array => [], 'placeholder' => 'stew'], "\n", "Course\nstew\nEnter text: \n\n"];
    }

    if (Prompty::has('confirm')) {
      yield 'confirm' => ['confirm', [], "aye\nя\n", "Course\nEnter Aye or Я [Aye]: \n\n", ['labels' => ['yes' => 'Aye', 'no' => 'Я']]];
      yield 'confirm, rejected' => ['confirm', ['default' => FALSE], "maybe\n\n", "Course\nEnter Yes or No [No]: \nError: Enter Yes or No.\nEnter Yes or No [No]: \n\n"];
    }

    if (Prompty::has('pause')) {
      yield 'pause' => ['pause', ['description' => 'Noon.'], "\n", "Course\nNoon.\nPress Enter to continue: \n\n"];
      yield 'pause, erased' => ['pause', ['erase' => TRUE], "\n", "Course\nPress Enter to continue: \n"];
    }
  }

  /**
   * Tests that blank labels turn the commands and the words off.
   */
  #[Group('module:text')]
  public function testBlankLabels(): void {
    $labels = ['plain_cancel' => '', 'plain_back' => '', 'plain_error' => ''];

    $r = $this->runPlain('text', ['validate' => static fn(string $dish): ?string => $dish === ':back' ? 'No.' : NULL], ":back\n:cancel\n", ['labels' => $labels, 'legend' => TRUE]);

    $this->assertSame(':cancel', $r['result']);
    $this->assertSame("Course\nEnter text: \nNo.\nEnter text: \n\n", $r['output']);
  }

  #[Group('module:text')]
  public function testBackIsTextWithoutBackKey(): void {
    $this->assertSame(':back', $this->runPlain('text', [], ":back\n", ['back_key' => ''])['result']);
  }

  /**
   * Tests that a line with no answer reaches the handler for rejected answers.
   */
  #[Group('module:number')]
  #[Group('module:confirm')]
  public function testRejectedLineIsReported(): void {
    $this->promptyThrowOnInvalid();

    foreach (['number' => 'Enter a whole number.', 'confirm' => 'Enter Yes or No.'] as $widget => $reason) {
      try {
        $this->runPlain($widget, [], "soup\n");
        $this->fail('The line was not reported.');
      }
      catch (PromptyValidationException $exception) {
        $this->assertSame(['Course', 'soup', $reason], [$exception->label, $exception->value, $exception->reason]);
      }
    }
  }

  /**
   * Tests that a default is checked when the time is up.
   */
  #[Group('module:text')]
  public function testTimeoutRejectsDefault(): void {
    $this->installKeystrokes(self::KEY_TIMEOUT);
    Prompty::configure(plain: TRUE);

    $output = $this->captureOutputThrows(\InvalidArgumentException::class, 'Default value "" for "Course" is not valid. Required.', static fn(): mixed => Prompty::text('Course', required: TRUE, timeout: 5), TRUE);

    $this->assertSame("Course\nContinuing in 5 s.\nEnter text: \nCourse\nError: Required.\n\n", $output);
  }

  /**
   * Tests a flow with conditions, children, numbers and a step back.
   */
  #[Group('module:flow')]
  #[Group('module:select')]
  #[Group('module:text')]
  #[Group('module:confirm')]
  public function testFlow(): void {
    $this->clearEnvVars(['course', 'method', 'finish', 'send']);
    $flow = static fn(): ?array => Prompty::flow()
      ->section('The dish', 'Where it sits.')
      ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'])
      ->children()
        ->text('method', 'Method')->when(static fn(array $results): bool => $results['course'] === 'main')
        ->text('finish', 'Finish')->when(static fn(array $results): bool => $results['course'] === 'dessert')
      ->end()
      ->confirm('send', 'Send order?')
      ->run(intro: 'Kitchen order', outro: 'Order sent!', cancelled: 'Order cancelled.', numbering: TRUE, legend: TRUE, plain: TRUE);

    $r = $this->promptyRun($flow, "1\n:back\n2\nglazed\n:back\n\n\n1\n", ['labels' => (new PromptyConfig())->labels]);

    $this->assertSame(['course' => 'dessert', 'method' => NULL, 'finish' => 'glazed', 'send' => TRUE], $r['result']);
    $this->assertStringStartsWith("\nKitchen order\n\nThe dish\nWhere it sits.\n\nCourse (1)\n  1. Main\n  2. Dessert\nEnter :cancel to cancel.\nEnter a number [1]: \n\nMethod (1.1)\nEnter :cancel to cancel.\nEnter :back to go back.\nEnter text: \n\nCourse (1)\n", $r['output']);
    $this->assertStringContainsString("Send order? (2)\nEnter :cancel to cancel.\nEnter :back to go back.\nEnter Yes or No [Yes]: \n\nCourse (1)\n", $r['output']);
    $this->assertStringEndsWith("Enter Yes or No [Yes]: \n\nOrder sent!\n\n", $r['output']);
    $this->assertSame(1, substr_count($r['output'], 'The dish'));

    $r = $this->promptyRun($flow, "1\n:cancel\n");
    $this->assertNull($r['result']);
    $this->assertStringEndsWith("(cancelled)\n\nOrder cancelled.\n\n", $r['output']);
  }

  #[Group('module:flow')]
  #[Group('module:textarea')]
  #[Group('module:text')]
  public function testStepBackFromTextareaWithSubmitKey(): void {
    $this->clearEnvVars(['dish', 'note']);

    $r = $this->promptyRun(static fn(): ?array => Prompty::flow()->text('dish', 'Dish name')->textarea('note', 'Kitchen note')->run(back_key: 'ctrl-d', plain: TRUE), "soup\nNo nuts.\n:back\nstew\nCream.\n.\n");

    $this->assertSame(['dish' => 'stew', 'note' => 'Cream.'], $r['result']);
  }

  #[DataProvider('dataProviderTask')]
  #[Group('module:tasks')]
  public function testTask(bool $is_streamed, mixed $value, string $expected): void {
    $p = $this->createAndSetInstance(['plain' => TRUE]);
    $this->setProperty($this->runningTasks($p), 'isTerminal', TRUE);

    $output = $this->captureRaw(static function () use ($is_streamed, $value): void {
      Prompty::task('Preheating the oven', action: static function () use ($value): mixed {
        echo "Fan on\n";

        return $value;
      }, success: 'Oven ready', failure: 'Oven cold', stream: $is_streamed);
    });

    $this->assertSame($expected, str_replace(PHP_EOL, "\n", $output));
  }

  public static function dataProviderTask(): \Iterator {
    yield 'success' => [FALSE, TRUE, "Preheating the oven\nFan on\nOven ready\n\n"];
    yield 'failure' => [FALSE, FALSE, "Preheating the oven\nFan on\nError: Oven cold\n\n"];
    yield 'streamed' => [TRUE, TRUE, "Preheating the oven\nFan on\n\nOven ready\n\n"];
  }

  #[Group('module:tasks')]
  public function testProgress(): void {
    $r = $this->promptyRun(static fn(): mixed => Prompty::progress('Plating the orders', ['stew', 'soup'], static fn(string $dish): string => $dish), '', ['plain' => TRUE]);

    $this->assertSame("Plating the orders\nDone\n\n", $r['output']);
  }

  #[DataProvider('dataProviderNote')]
  public function testNote(string $type, string $expected): void {
    $r = $this->promptyRun(static function () use ($type): void {
      Prompty::note("Low heat.\nCheck it.", $type);
    }, '', ['plain' => TRUE]);

    $this->assertSame($expected, $r['output']);
  }

  public static function dataProviderNote(): \Iterator {
    yield 'info' => ['info', "Note: Low heat.\nCheck it.\n\n"];
    yield 'success' => ['success', "Success: Low heat.\nCheck it.\n\n"];
    yield 'warning' => ['warning', "Warning: Low heat.\nCheck it.\n\n"];
    yield 'error' => ['error', "Error: Low heat.\nCheck it.\n\n"];
  }

  #[DataProvider('dataProviderTable')]
  #[Group('module:table-box')]
  public function testTable(array $rows, array $headers, string $expected): void {
    $r = $this->promptyRun(static function () use ($rows, $headers): void {
      Prompty::table($rows, $headers);
    }, '', ['plain' => TRUE]);

    $this->assertSame($expected, $r['output']);
  }

  public static function dataProviderTable(): \Iterator {
    yield 'headers and a section' => [['Service', ['Table', 12, 'Late']], ['Field', 'Answer'], "Service\nField: Table; Answer: 12; Late\n\n"];
    yield 'no headers' => [[["Pear\ntart", 'Dessert']], [], "Pear tart; Dessert\n\n"];
    yield 'only headers' => [[], ['Field', 'Answer'], "Field; Answer\n\n"];
    yield 'headers and only a section' => [['Service'], ['Field', 'Answer'], "Field; Answer\nService\n\n"];
  }

  /**
   * Tests that the colors in the text of the caller are left out too.
   */
  #[Group('module:table-box')]
  public function testStyledTextHasNoEscapeSequences(): void {
    $this->createAndSetInstance(['plain' => TRUE]);

    $output = $this->captureRaw(static function (): void {
      Prompty::table([["\033[31mPear tart\033[0m"]]);
      Prompty::box("\033[31mPlate it.\033[0m");
      Prompty::note("\033[31mLow heat.\033[0m");
    });

    $this->assertSame("Pear tart\n\nPlate it.\n\nNote: Low heat.\n\n", str_replace(PHP_EOL, "\n", $output));
  }

  #[Group('module:table-box')]
  public function testBox(): void {
    $r = $this->promptyRun(static function (): void {
      Prompty::box("Plate it.\n  Ring the bell.", 'Order ready');
      Prompty::box('Plate it.');
    }, '', ['plain' => TRUE]);

    $this->assertSame("Order ready\nPlate it.\n  Ring the bell.\n\nPlate it.\n\n", $r['output']);
  }

  /**
   * Run a widget in plain mode.
   *
   * @param string $widget
   *   The name of the widget method.
   * @param array<string, mixed> $arguments
   *   Its arguments after the label.
   * @param string $lines
   *   The lines typed.
   * @param array $config
   *   The options to configure.
   *
   * @return array{result: mixed, output: string, raw: string}
   *   The answer, the output, and the output with any escape sequences.
   */
  protected function runPlain(string $widget, array $arguments, string $lines, array $config = []): array {
    /** @var callable $call */
    $call = [Prompty::class, $widget];
    $raw = '';

    $r = $this->promptyRun(static function () use ($call, $arguments, $config, &$raw): mixed {
      Prompty::configure(...$config, output: static function (string $chunk) use (&$raw): void {
        $raw .= $chunk;
      }, plain: TRUE);

      return $call('Course', ...$arguments);
    }, $lines);

    return ['result' => $r['result'], 'output' => $this->promptyNormalizeOutput($raw), 'raw' => $raw];
  }

}
