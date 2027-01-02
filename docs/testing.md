# Test a script

`PromptyTestTrait` drives widgets from PHPUnit. It feeds keystrokes from a memory stream and captures the output, so tests run without a terminal. Use this page to test a flow, a whole script or a rejected answer.

Composer autoloads `PromptyTestTrait`. Without Composer, download `PromptyTestTrait.php` from the same [release](installation.md#download-from-releases) as `Prompty.php`.

## Test a flow

To assert on what a flow returns, use `promptyRun()`. With Composer, leave out the 2 `require_once` lines:

```php
use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyTestTrait;
use PHPUnit\Framework\TestCase;

require_once 'Prompty.php';
require_once 'PromptyTestTrait.php';

class MyFlowTest extends TestCase {
  use PromptyTestTrait;

  protected function tearDown(): void {
    $this->promptyTearDown();
    parent::tearDown();
  }

  public function testMyFlow(): void {
    $keystrokes = $this->promptyKeys(
      'plum compote', self::KEY_ENTER,  // type dish + submit
      self::KEY_DOWN, self::KEY_ENTER,  // select second option
    );

    $run = $this->promptyRun(fn(): mixed => Prompty::flow()
      ->text('dish', 'Dish name')
      ->select('course', 'Course', options: [
        'starter' => 'Starter',
        'main' => 'Main',
      ])
      ->run(), $keystrokes);

    $this->assertSame('plum compote', $run['result']['dish']);
    $this->assertSame('main', $run['result']['course']);
    $this->assertStringContainsString('Dish name', $run['output']);
  }
}
```

## Test a whole script

Test the script before you [embed](embedding.md) Prompty in it. The trait drives the namespaced `Prompty` class, and an embedded class has no namespace.

To test a whole script, use `promptyRunScript()`. The [kill switch](embedding.md#starter-script) of the script stops it before its real work, as long as `SHOULD_PROCEED` isn't set. Then read the answers from `Prompty::results()`:

```php
public function testMyScript(): void {
  $keystrokes = $this->promptyKeys(
    'plum compote', self::KEY_ENTER,
    self::KEY_DOWN, self::KEY_ENTER,
  );

  $this->promptyRunScript(function (): void {
    require 'my-script.php';
  }, $keystrokes);

  $results = Prompty::results();
  $this->assertSame('plum compote', $results['dish']);
  $this->assertSame('main', $results['course']);
}
```

## Results and display settings

Both helpers return an array whose `output` key holds the output with ANSI codes stripped. `promptyRun()` adds a `result` key with the callback's return value.

Under both helpers, widgets draw ASCII symbols and wrap lines at 80 columns, so the output doesn't depend on the terminal that runs the tests. To change either in `promptyRun()`, pass a configuration array such as `['unicode' => TRUE, 'width' => 120]` as its third argument. A map in that array, such as `labels`, replaces the whole default map, so include every key the widget draws.

A widget that reads past the last keystroke cancels, so with too few keystrokes the flow returns `null`.

## Test a script that configures Prompty

`promptyRun()` and `promptyRunScript()` each install a new instance, so they drop any settings passed to `Prompty::configure()` before the helper runs. To keep those settings, let the script configure Prompty first, then pass the keystrokes to `promptyInput()`:

```php
public function testTakeOrder(): void {
  // Calls Prompty::configure() with the script's own settings.
  Kitchen::bootstrap();

  $this->promptyInput($this->promptyKeys(
    'pear tart', self::KEY_ENTER,
    self::KEY_DOWN, self::KEY_ENTER,
  ));

  $order = Kitchen::takeOrder();

  $this->assertSame('pear tart', $order['dish']);
}
```

`promptyInput()` sets the keystrokes as the input of the current instance and changes no other setting. With no instance yet, it creates one that draws ASCII symbols and wraps lines at 80 columns. A later `Prompty::configure()` call changes that same instance. Calling `promptyInput()` again replaces the keystrokes.

`promptyInput()` captures no output. Widgets write to the script's `output` target, or with `echo` when the script sets none. `promptyTearDown()` closes the keystroke stream and resets the instance.

## Test a rejected answer

A widget whose [`validate`](answers.md#validation) callback rejects an answer asks again. In a test, it then reads past the last keystroke and cancels, so the test gets `null`. To assert on the message instead, call `promptyThrowOnInvalid()` first:

```php
public function testRejectsSingleWord(): void {
  $this->promptyThrowOnInvalid();

  $this->expectException(\AlexSkrypnyk\Prompty\PromptyValidationException::class);
  $this->expectExceptionMessage('Name the whole dish');

  $this->promptyRun(fn(): mixed => Prompty::text('Dish name',
    validate: fn(string $dish): ?string => str_contains($dish, ' ')
      ? NULL : 'Name the whole dish, such as "pear tart".',
  ), $this->promptyKeys('pear', self::KEY_ENTER));
}
```

The first rejected answer throws `AlexSkrypnyk\Prompty\PromptyValidationException`, which `PromptyTestTrait.php` defines. Its `label`, `value` and `reason` properties hold the widget label, the rejected answer and the callback's message. Its message reads `Value "pear" for "Dish name" is not valid.`, followed by the callback's message. For a [`password`](widgets.md#password), `value` and the message hold the mask instead of the answer. For a [`number`](widgets.md#number) input that is empty or outside the limits, `value` holds the typed text, and `reason` holds the message of the widget.

A `discovered:` value or [non-interactive](answers.md#non-interactive-mode) default throws the same class when `required`, `validate` or the `min` and `max` of a `multiselect` reject it. Without `promptyThrowOnInvalid()`, those rejections throw an `InvalidArgumentException`, the parent of this class. A value the widget can't accept, such as an unknown option key or a number outside the limits, always throws a plain `InvalidArgumentException`.

The setting lasts across `promptyRun()` calls until `promptyTearDown()` resets it. To switch it off sooner, call `promptyThrowOnInvalid(FALSE)`.

## Available key constants

Pass these constants to `promptyKeys()`:

| Constant            | Key                      |
|---------------------|--------------------------|
| `KEY_ENTER`         | <kbd>Enter</kbd>         |
| `KEY_SPACE`         | <kbd>Space</kbd>         |
| `KEY_BACKSPACE`     | <kbd>Backspace</kbd>     |
| `KEY_TAB`           | <kbd>Tab</kbd>           |
| `KEY_ESCAPE`        | <kbd>Escape</kbd>        |
| `KEY_CTRL_A`        | <kbd>Ctrl+A</kbd>        |
| `KEY_CTRL_C`        | <kbd>Ctrl+C</kbd>        |
| `KEY_CTRL_D`        | <kbd>Ctrl+D</kbd>        |
| `KEY_CTRL_E`        | <kbd>Ctrl+E</kbd>        |
| `KEY_CTRL_G`        | <kbd>Ctrl+G</kbd>        |
| `KEY_CTRL_K`        | <kbd>Ctrl+K</kbd>        |
| `KEY_CTRL_R`        | <kbd>Ctrl+R</kbd>        |
| `KEY_CTRL_U`        | <kbd>Ctrl+U</kbd>        |
| `KEY_CTRL_W`        | <kbd>Ctrl+W</kbd>        |
| `KEY_UP`            | <kbd>↑</kbd>             |
| `KEY_DOWN`          | <kbd>↓</kbd>             |
| `KEY_LEFT`          | <kbd>←</kbd>             |
| `KEY_RIGHT`         | <kbd>→</kbd>             |
| `KEY_HOME`          | <kbd>Home</kbd>          |
| `KEY_END`           | <kbd>End</kbd>           |
| `KEY_PAGE_UP`       | <kbd>Page Up</kbd>       |
| `KEY_PAGE_DOWN`     | <kbd>Page Down</kbd>     |
| `KEY_DELETE`        | <kbd>Delete</kbd>        |
| `KEY_CTRL_LEFT`     | <kbd>Ctrl+←</kbd>        |
| `KEY_CTRL_RIGHT`    | <kbd>Ctrl+→</kbd>        |
| `KEY_ALT_LEFT`      | <kbd>Alt+←</kbd>         |
| `KEY_ALT_RIGHT`     | <kbd>Alt+→</kbd>         |
| `KEY_ALT_B`         | <kbd>Alt+B</kbd>         |
| `KEY_ALT_F`         | <kbd>Alt+F</kbd>         |
| `KEY_ALT_BACKSPACE` | <kbd>Alt+Backspace</kbd> |

A terminal sends <kbd>Alt</kbd> with a key as an escape byte followed by that key. In a test, `KEY_ESCAPE` followed by another key therefore reads as an <kbd>Alt</kbd> combination, so make it the last key.

## Test plain mode

The helpers keep [plain mode](plain-mode.md) off, whatever `PLAIN_PROMPTS` holds. To test it, pass `plain` in the configuration array and end each typed line with `KEY_ENTER`:

```php
public function testChoosesCourseByNumber(): void {
  $r = $this->promptyRun(fn(): mixed => Prompty::select('Course', options: [
    'starter' => 'Starter',
    'main' => 'Main',
  ]), $this->promptyKeys('2', self::KEY_ENTER), ['plain' => TRUE]);

  $this->assertSame('main', $r['result']);
}
```

## Test a timeout

To let the time of a widget with a [`timeout`](answers.md#answer-after-a-timeout) run out, pass `KEY_TIMEOUT` in place of a key. The test doesn't wait for the seconds to pass:

```php
public function testSendsOrderWhenNobodyAnswers(): void {
  $r = $this->promptyRun(fn(): mixed => Prompty::confirm('Send order?', timeout: 30), self::KEY_TIMEOUT);

  $this->assertTrue($r['result']);
}
```

The output holds every second of the countdown. A widget reads `KEY_TIMEOUT` as a key when it has no `timeout`, or after another key stopped the countdown.
