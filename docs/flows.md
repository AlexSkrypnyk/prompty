# Flows

`Prompty::flow()` creates a step-by-step wizard. You add each step to 1 chain under its own key, and `run()` asks the steps in order. Use this page to build a flow, nest its steps, number them and let people go back to an earlier answer.

## Create a flow

Each widget method takes the step key first, then the same arguments as the [widget](widgets.md) on its own:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', placeholder: 'pear tart')
  ->select('course', 'Course', options: [
    'starter' => 'Starter',
    'main' => 'Main',
    'dessert' => 'Dessert',
  ])
  ->multiselect('extras', 'Extras', options: [
    'bread' => 'Bread',
    'olives' => 'Olives',
    'herbs' => 'Herbs',
  ])
  ->confirm('send', 'Send order?', cancel_on_no: TRUE)
  ->run(intro: 'Compose an order', outro: 'Order sent!');
```

The chain has a method for each widget: `->text()`, `->textarea()`, `->password()`, `->number()`, `->select()`, `->multiselect()`, `->suggest()`, `->path()`, `->confirm()`, `->pause()`, `->task()` and `->progress()`. `->note()` and `->section()` add a [note](output.md#notes) and a [heading](#section-headings), and take no key. Each key can appear once in the flow, so a reused key throws an `InvalidArgumentException` where you add it.

A script can mix standalone widgets and flows:

```php
$order = Prompty::flow()
  ->text('dish', 'Dish name')
  ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'])
  ->run(intro: 'Step 1: The dish');

// A standalone widget between 2 flows.
$note = Prompty::text('Kitchen note');

$sides = Prompty::flow()
  ->multiselect('extras', 'Extras', options: ['bread' => 'Bread', 'olives' => 'Olives'])
  ->run(intro: 'Step 2: Extras');
```

## Results and cancellation

`run()` returns the answers keyed by step, or `null` when any step is canceled. A No on a `->confirm()` step with `cancel_on_no: TRUE` cancels the flow too.

An input stream with nothing left to read counts as a cancellation. A flow run from a pipe, from `/dev/null` or in CI without a terminal returns `null` at the first prompt it can't read. To answer every step from its default instead, use [non-interactive mode](answers.md#non-interactive-mode). To do that only when STDIN is a pipe, a file or `/dev/null`, pass `interactive: 'auto'`.

## Flow messages

`run()` takes the flow's [options](configuration.md#available-options) as named arguments. `intro`, `outro`, `cancelled` and `failed` each take a string or a callable. A callable receives the answers collected so far and returns the message to draw:

```php
$results = Prompty::flow()
  // ...
  ->run(
    intro: 'Compose an order',
    outro: fn(array $results): string => $results['dish'] . ' is on its way.',
    cancelled: 'Order cancelled.',
    numbering: TRUE, // Renders (1), (2), nested as (1.1), (1.2), etc.
  );
```

When the callable returns `null`, the flow draws no message, so the callable can print its own output:

```php
outro: function (array $results): void {
  Prompty::note('Plate the ' . $results['dish'] . ' warm.');
  Prompty::outro('Order sent!');
},
```

Any other return value throws an `UnexpectedValueException`.

`->intro('Compose an order')` sets the intro inside the chain instead. An `intro` passed to `run()` replaces it.

## Failed flows

When a step throws, the flow closes the tree with the `failed` message in red, and then `run()` rethrows the exception. `failed` takes a string or a callable, as `outro` does. It defaults to the `failed` label. A task draws the exception message as its failure line, so your `catch` block only sets the exit code:

```php
try {
  Prompty::flow()
    ->text('dish', 'Dish name', placeholder: 'pear tart')
    ->task('grill', 'Lighting the grill', action: fn(): bool => $grill->light())
    ->run(intro: 'Kitchen order', failed: 'Kitchen order not sent.');
}
catch (\RuntimeException $e) {
  exit(1);
}
```

```text
┌  Kitchen order
│
◆  Dish name
│  pear tart
│
◇  Lighting the grill
│  ▲ The gas supply is off.
│
└  Kitchen order not sent.
```

The flow draws no `failed` message when the step throws before the flow has drawn anything.

A [`discovered:` value, `PROMPTY_*` variable](answers.md#environment-variable-discovery) or non-interactive `default` that fails `required` or `validate` also draws its message in the tree. Other exceptions, such as one from a [closure argument](#steps-built-from-earlier-answers), draw only the `failed` message. To print the message only when the tree lacks it, check `Prompty::isDrawn()`:

```php
catch (\Throwable $e) {
  if (!Prompty::isDrawn($e)) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
  }

  exit(1);
}
```

## Nested flows with conditions

`->children()` opens a scope under the step added before it, and `->end()` closes it. Prompty draws the steps in between as an indented tree under that step, joined by vertical bars. `->when()` gives the step, note or section added before it a condition, which receives the answers collected so far. When the condition returns `false`, the flow skips the step and its children.

Indent the chain the way the tree draws. Put `->children()` and `->when()` 1 level under their step, and the child steps 1 level under `->children()`:

```php
$results = Prompty::flow()
  ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'])
    ->children()
      ->select('method', 'Method', options: [
        'baked' => 'Baked',
        'poached' => 'Poached',
        'grilled' => 'Grilled',
      ])
        ->when(fn(array $r): bool => $r['course'] === 'main')
        ->children()
          ->confirm('rest', 'Rest before serving?')
        ->end()
      ->multiselect('finishes', 'Finishes', options: [
        'glazed' => 'Glazed',
        'dusted' => 'Dusted',
        'piped' => 'Piped',
      ])
        ->when(fn(array $r): bool => $r['course'] === 'dessert')
    ->end()
  ->run();
```

Scopes nest to any depth. An `->end()` with no open scope throws a `LogicException` that names the step before it. So does `run()` while a scope is still open, naming the step whose children are open.

In a completed flow, every declared step has an answer. A skipped step answers `null`, and so does every step under it, in the answers each condition receives and in the array `run()` returns. Picking Dessert and then Glazed in the example gives:

```php
['course' => 'dessert', 'method' => NULL, 'rest' => NULL, 'finishes' => ['glazed']]
```

A step the flow hasn't reached yet has no key in the answers, so `null` always means the step was skipped. A later condition can read a skipped step's key without a `??` guard.

The bar beside the children shows that another step follows. To draw it, Prompty tests the conditions of the later steps before it asks the children, with `null` as the answer of each child. A condition that raises a warning or throws in that test counts as passing, so the bar stays. When the flow reaches the step, Prompty calls the condition again, and any error surfaces there.

## Steps built from earlier answers

A widget argument can be a closure that receives the answers collected so far. The flow calls it when it reaches the step, so a step's label, options, default or description can come from an earlier answer:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', placeholder: 'pear tart')
  ->select('course', 'Course', options: [
    'main' => 'Main',
    'dessert' => 'Dessert',
  ])
  ->select('method', 'Method',
    options: fn(array $r): array => $r['course'] === 'main'
      ? ['grilled' => 'Grilled', 'poached' => 'Poached']
      : ['baked' => 'Baked', 'poached' => 'Poached'],
    description: fn(array $r): string => 'How the ' . $r['dish'] . ' is cooked.',
  )
    ->children()
      ->confirm('rest', 'Rest before serving?')
    ->end()
  ->text('note', 'Kitchen note', default: fn(array $r): string => $r['dish'] . ', ' . $r['method'])
    ->when(fn(array $r): bool => $r['course'] === 'dessert')
  ->run();
```

A skipped step never calls its closures. A step built this way is numbered, drawn in the tree and filled from its [environment variable](answers.md#environment-variable-discovery) like any other step.

Any argument that takes a value can take a closure instead, including `label`, `default`, `options`, `placeholder`, `description`, `help`, `hints`, `disabled`, `scroll`, `filter`, `min`, `max`, `required`, `timeout` and `discovered`. Arguments that already take a callable keep their meaning:

- `transform` and `validate` receive the answer, as on the widget.
- A `suggest`'s `options` closure receives the typed text and returns the suggestions.
- A `multiselect`'s `order` closure compares 2 option keys.
- A task's `action` runs the work, and its `hint`, `success` and `failure` closures receive the action's return value. A [progress bar](output.md#progress-bars) takes the same 4, and its `action` runs once for each item.

A [note](output.md#notes) takes a closure for its message and its type in the same way.

## Step providers

An app that already describes its questions as objects can pass them into the chain with `->add()`. Each object implements `PromptyStepInterface`, which names the step's key, its widget and the widget's arguments, and decides whether the flow asks the step.

`PromptyStepInterface` has 4 methods:

| Method                          | Returns                                                                 |
|---------------------------------|-------------------------------------------------------------------------|
| `key(): string`                 | The step key the answer is stored under.                                |
| `widget(): string`              | `'text'`, `'textarea'`, `'password'`, `'number'`, `'select'`, `'multiselect'`, `'suggest'`, `'path'` or `'confirm'`. |
| `arguments(array $results): array` | The widget's named arguments for the answers so far, including `label`. |
| `condition(array $results): bool`  | `false` to skip the step and its children.                           |

To ask for the dessert of an order, implement the interface:

```php
use AlexSkrypnyk\Prompty\Prompty;
use AlexSkrypnyk\Prompty\PromptyStepInterface;

class DessertStep implements PromptyStepInterface {

  public function key(): string {
    return 'dessert';
  }

  public function widget(): string {
    return 'select';
  }

  public function arguments(array $results): array {
    return [
      'label' => 'Dessert after the ' . $results['dish'],
      'options' => ['tart' => 'Pear Tart', 'compote' => 'Plum Compote'],
    ];
  }

  public function condition(array $results): bool {
    return $results['course'] === 'main';
  }

}
```

Then add an instance to the chain. Providers and widget methods mix freely, and `->children()` and `->end()` work after `->add()` as after any step:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name')
  ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'])
  ->add(new DessertStep())
    ->children()
      ->confirm('sauce', 'Sauce on the side?')
    ->end()
  ->run();
```

The flow calls `key()` when you add the step, and the other 3 methods when it reaches the step. A `->when()` after `->add()` replaces the provider's `condition()`. A `widget()` outside the 9 names, or `arguments()` holding a `runtime` or `context` key or no string `label`, throws an `UnexpectedValueException` when the flow reaches the step.

## Step numbers and sections

`numbering: TRUE` adds the step number to each label: `(1)` and `(2)` at the top level, `(2.1)` for a child of step 2. To show how many top-level steps are due as well, pass `numbering: 'total'`. To group a long flow's steps under headings, add `->section()` between top-level steps.

### Step numbering

To show the total beside each step number:

```php
$results = Prompty::flow()
  // ...
  ->run(numbering: 'total');
```

```text
◆  Dish name (1/5)
│  pear tart
│
◆  Course (2/5)
│  Dessert
│
◆  Finishes (3/6)
│  Dusted
```

The total counts the completed top-level steps, the current step and each remaining top-level step whose `condition` passes against the answers so far. An answer can make a later step due or not due, so the next step shows the new total. A step keeps the total it was answered with. In the preceding output, the `Dessert` answer made `Finishes` due. Children keep the `(2.1)` form, and sections aren't counted.

Counting can test a condition before the answers it reads exist. While counting, a condition that raises a warning or throws counts as not due. When the flow reaches the step, Prompty calls the condition again, and any error surfaces there.

To change the format, set the `step_total` label. It's a `sprintf()` format that receives the step number and then the total, `(%d/%d)` by default:

```php
Prompty::flow()
  // ...
  ->run(numbering: 'total', labels: ['step_total' => '[%d of %d]']);
```

A `step_total` format that needs more than 2 values, or holds an unknown conversion, throws an `InvalidArgumentException`. So does a `numbering` string other than `'total'`.

To leave a step out of the numbering, follow it with `->unnumbered()`. The step draws no number, the next step takes the number it would have had, and `'total'` leaves it out of the count. Use it for a task that acts on the answers:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', default: 'pear tart')
  ->select('table', 'Table', options: ['4' => 'Table 4', '7' => 'Table 7'], default: '7')
  ->confirm('send', 'Send order?')
  ->task('oven', 'Preheating the oven', action: fn(): bool => $oven->preheat(180), success: 'Oven ready')
    ->unnumbered()
  ->run(numbering: 'total');
```

```text
◆  Dish name (1/3)
│  pear tart
│
◆  Table (2/3)
│  Table 7
│
◆  Send order? (3/3)
│  Yes
│
◆  Preheating the oven
│  ✓ Oven ready
```

The children of an unnumbered step draw no numbers either. `->unnumbered()` after a section or a note, or with no step before it, throws a `LogicException`.

### Section headings

Add `->section()` between top-level steps. The flow draws its title in bold, with an optional dim description under it:

```php
$results = Prompty::flow()
  ->section('The dish', description: 'Name the dish and place it in the meal.')
  ->text('dish', 'Dish name', placeholder: 'pear tart')
  ->select('course', 'Course', options: [
    'main' => 'Main',
    'dessert' => 'Dessert',
  ])
  ->section('Service')
  ->select('table', 'Table', options: [
    '4' => 'Table 4',
    '7' => 'Table 7',
    '12' => 'Table 12',
  ])
  ->multiselect('extras', 'Extras', options: fn(array $r): array => $r['course'] === 'dessert'
    ? ['honey' => 'Honey', 'almonds' => 'Almonds']
    : ['bread' => 'Bread', 'olives' => 'Olives'])
  ->run(intro: 'Compose an order');
```

The headings sit in the tree among the steps:

```text
┌  Compose an order
│
├  The dish
│  Name the dish and place it in the meal.
│
◆  Dish name
│  pear tart
│
◆  Course
│  Dessert
│
├  Service
│
◇  Table
```

A section adds nothing to the results. Every step after it still receives every earlier answer in its conditions and closures, and numbering continues across sections. A newline in the title or the description starts a new line.

A section's group is the steps and notes up to the next section. The flow draws a heading only when at least 1 of them renders. In a flow with no `intro`, the first heading opens the tree with `┌`. To hide only the heading, follow it with `->when()`. The steps under it keep their own conditions.

`->section()` throws an exception in 2 cases:

- Its title is blank. It throws an `InvalidArgumentException`.
- It sits inside a `->children()` scope. It throws a `LogicException`.

## Step back to an earlier step

In a flow, press <kbd>Ctrl+U</kbd> to go back. The widget you're on disappears, and the previous step opens again with your answer filled in, as you gave it before any `transform`. The previous step is the latest earlier step at the same depth or shallower that asked something: a previous sibling, else the parent. The children of a previous sibling don't count. When no such step asked anything, the key reopens the latest step that did, such as a child of a parent answered from an environment variable.

Answers you gave after the reopened step become those steps' defaults, so you only press <kbd>Enter</kbd> to move forward again. When an old answer no longer fits its step, such as when a [closure argument](#steps-built-from-earlier-answers) returns `options` without it, the step starts from its declared `default`.

When your new answer makes a later step's condition false, the flow skips that step, and it answers `null`. If another change shows the step again, it starts from the answer it had before it was skipped.

Steps answered from a [discovered](answers.md#environment-variable-discovery) value or an environment variable asked nothing, so the key skips them. [`task()`](output.md#tasks), [`progress()`](output.md#progress-bars) and [`pause()`](widgets.md#pause) steps ask nothing either. A task after the reopened step runs its action again when you move forward, and a task before it keeps its outcome. At a pause, the back key steps back instead of continuing. On the first asked step, and outside a flow, the key does nothing.

To use another key, pass `back_key` to [`Prompty::configure()`](configuration.md) or to the flow's `run()`, from `ctrl-a` to `ctrl-z`. `ctrl-c`, `ctrl-h`, `ctrl-i`, `ctrl-j` and `ctrl-m` already mean cancel, backspace, tab and enter, so they throw an `InvalidArgumentException`. The key you choose no longer [edits text](widgets.md#text), such as <kbd>Ctrl+W</kbd> for `ctrl-w`. In a `multiselect`, it no longer [changes every option](widgets.md#check-every-option-at-once). In a [`textarea`](widgets.md#textarea), `ctrl-d` submits instead of stepping back. To turn the key off, pass `''`:

```php
Prompty::configure(back_key: 'ctrl-b');
```

In [plain mode](plain-mode.md#cancel-or-go-back), type `:back` in place of the key.

The flow erases the rows it drew since the reopened step. Rows that scrolled off the top of the terminal stay in the scrollback, so on a very long flow the reopened step draws at the top of the screen.
