# Output

Use the methods on this page to print messages between your questions and to run work with a visible result. Between questions, Prompty prints notes, tables, boxes and lines you style yourself. It also runs tasks and progress bars that report their result. All of them draw in the same tree as the [widgets](widgets.md), joined by the vertical bar on the left.

## Notes

<img src="../scripts/assets/widget-note.svg" alt="Notes: Unicode + ANSI">

`note()` prints a message between your questions: an informational note, a success, a warning or an error. The type's symbol takes the place of the bar, and the message is drawn in the type's color.

To print a note of each type:

```php
Prompty::note('The kitchen opens at 5pm.');
Prompty::note('Order sent to the kitchen.', type: 'success');
Prompty::note('The pear tart is running low.', type: 'warning');
Prompty::note("The oven did not reach temperature.\nCheck the fan and try again.", type: 'error');
```

```text
●  The kitchen opens at 5pm.
│
✓  Order sent to the kitchen.
│
▲  The pear tart is running low.
│
✕  The oven did not reach temperature.
│  Check the fan and try again.
│
```

The type defaults to `info`. A newline starts another line, and a long line wraps with the bar and indent kept. Each wrapped row keeps the leading spaces of its line, so an indented list stays together. Each type has a `note_<type>` symbol and a `note_<type>` color that you can [configure](configuration.md). A note waits for no answer, so it also prints in [non-interactive mode](answers.md#non-interactive-mode).

### Notes in a flow

Inside a [flow](flows.md), `->note()` adds a note without a key. It sits in the tree where you declare it, among top-level steps or children, and adds nothing to the results. Follow it with `->when()` to show it only for some answers:

```php
$results = Prompty::flow()
  ->note('The kitchen opens at 5pm.')
  ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'])
  ->note('The pear tart is running low.', type: 'warning')
    ->when(fn(array $r): bool => $r['course'] === 'dessert')
  ->confirm('send', 'Send order?')
  ->run();
```

To mention an earlier answer, pass a closure as the message or the type. The closure receives the answers so far and runs when the flow reaches the note:

```php
$results = Prompty::flow()
  ->multiselect('extras', 'Extras', options: ['bread' => 'Bread', 'olives' => 'Olives'])
  ->note(fn(array $r): string => 'Next: ' . (in_array('bread', $r['extras'], TRUE) ? 'warm the bread' : 'plate the dish'))
  ->run();
```

A closure that returns anything other than a string throws an `UnexpectedValueException`. A type closure that returns a name other than `info`, `success`, `warning` or `error` throws an `InvalidArgumentException`. A note hidden by `->when()` calls neither closure.

`Prompty::note()` called while the flow runs, such as from a task's action or the `outro` callable, prints straight away.

<details>
<summary><strong>Display modes:</strong> Unicode and ASCII, with and without ANSI</summary>

<table>
  <tr>
    <td></td>
    <td align="center"><strong>ANSI</strong></td>
    <td align="center"><strong>No ANSI</strong></td>
  </tr>
  <tr>
    <td align="right"><strong>Unicode</strong></td>
    <td><img src="../scripts/assets/widget-note.svg" alt="Notes: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-note-no-ansi.svg" alt="Notes: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-note-ascii.svg" alt="Notes: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-note-ascii-no-ansi.svg" alt="Notes: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Tables and boxes

`Prompty::table()` prints a summary table and `Prompty::box()` prints a titled panel. Both print straight away and return nothing.

### Tables

To print a table, pass its rows and optional header cells. A string in `rows` becomes a section row that spans every column:

```php
Prompty::table([
  'The dish',
  ['Dish name', 'Pear tart'],
  ['Course', 'Dessert'],
  'Service',
  ['Table', 'Table 12'],
  ['Kitchen note', 'No nuts, and the cream on the side rather than poured over the tart'],
], headers: ['Field', 'Answer']);
```

```text
│  ┌──────────────┬────────────────────────────────────────────────────────────┐
│  │ Field        │ Answer                                                     │
│  ├──────────────┴────────────────────────────────────────────────────────────┤
│  │ The dish                                                                  │
│  ├──────────────┬────────────────────────────────────────────────────────────┤
│  │ Dish name    │ Pear tart                                                  │
│  │ Course       │ Dessert                                                    │
│  ├──────────────┴────────────────────────────────────────────────────────────┤
│  │ Service                                                                   │
│  ├──────────────┬────────────────────────────────────────────────────────────┤
│  │ Table        │ Table 12                                                   │
│  │ Kitchen note │ No nuts, and the cream on the side rather than poured over │
│  │              │ the tart                                                   │
│  └──────────────┴────────────────────────────────────────────────────────────┘
│
```

Each column is as wide as its widest cell. When the table is wider than the terminal, the widest columns shrink until it fits, and their cells wrap. A cell is a string, an integer or a float, and a newline in a cell starts another line. A row with fewer cells than the others gets empty cells. Any other row or cell type throws an `InvalidArgumentException`. A table with no rows and no headers prints nothing.

### Boxes

To print a box, pass its content and an optional title. The box is as wide as its widest line, up to the terminal width:

```php
Prompty::box("Plate the tart, then:\n  ring the bell\n  call the table", title: 'Order ready');
```

```text
│  ┌───────────────────────┐
│  │ Order ready           │
│  │ ───────────           │
│  │ Plate the tart, then: │
│  │   ring the bell       │
│  │   call the table      │
│  └───────────────────────┘
│
```

A newline in the content starts another line. A line wider than the box wraps, and its continuation rows keep the line's leading spaces.

### Borders and styles

Borders are gray, and header cells, section rows and the box title are bold. Bold, underline and color sequences in a cell or a line stay as you wrote them. In ASCII mode the borders use `+`, `-` and `|`. To draw other borders, override the `box_*` [symbols](configuration.md#available-options).

## Style your own lines

To print lines of your own between widgets, style and measure them with the helpers Prompty uses for its own layout. `style()` follows the [`ansi` setting and `NO_COLOR`](display.md#unicode-ascii-and-ansi-colors). To line up a column of styled dishes:

```php
$dishes = ['Pear tart' => 'Table 4', 'Plum compote' => 'Table 12'];
$lines = [];

foreach ($dishes as $dish => $table) {
  $name = Prompty::style($dish, 'bold');
  $pad = str_repeat(' ', 14 - Prompty::width($name));
  $lines[] = $name . $pad . Prompty::style($table, 'dim');
}

Prompty::output($lines);
```

The class has 4 helpers:

- `Prompty::style($text, ...$styles)` wraps each line of `$text` in the named styles and ends it with a reset, so the next line starts unstyled. Inside a line, a nested `style()` call ends its own style and the outer style continues. With ANSI off, it returns `$text` unchanged.
- `Prompty::strip($text)` removes escape sequences, such as colors, cursor moves and window titles. It leaves no escape byte or C1 control in the text. Newlines, tabs, carriage returns and the other control characters stay. Use it on text from outside your script before you join that text with your own words, because a style in it can change or hide the words after it.
- `Prompty::width($text)` returns the columns the widest line of `$text` takes. Escape sequences count as 0, and wide characters such as emoji count as 2.
- `Prompty::terminalWidth()` returns the width Prompty wraps its lines to, as described in [Long lines](display.md#long-lines).

`style()` takes every key of the `colors` [configuration](configuration.md#available-options) except `reset`, such as `bold`, `dim_italic` or `note_warning`. A `colors` override changes the codes `style()` writes. An unknown name throws an `InvalidArgumentException` that lists the available names.

## Tasks

<img src="../scripts/assets/widget-task.svg" alt="Tasks: Unicode + ANSI">

`task()` runs work between your questions, such as preheating the oven, and reports the result. While the action runs, the label shows a spinner. After the action returns, the label, the `hint` and a result line replace the spinner.

To run a task that preheats the oven:

```php
$ready = Prompty::task('Preheating the oven',
  action: fn(): bool => $oven->preheat(180),
  hint: 'Fan oven, 180°C',
  success: 'Oven ready',
  failure: 'Oven did not reach temperature',
);
```

The finished task looks like this:

```text
◆  Preheating the oven
│  Fan oven, 180°C
│  ✓ Oven ready
│
```

The action fails when it returns `false` and succeeds with any other value. `task()` returns the action's return value. `hint`, `success` and `failure` each take a string, or a callable that receives the return value:

```php
$degrees = Prompty::task('Preheating the oven',
  action: fn(): int => $oven->preheat(180),
  success: fn(int $degrees): string => sprintf('Oven at %d°C', $degrees),
);
```

### Task results

Without `success` or `failure`, the result line shows the `done` or `failed` [label](configuration.md#option-keys). When the action returns a list of strings, each string is drawn as a dim detail line under the label.

An exception from the action draws a failure line, and then `task()` rethrows it. The failure line is the exception message, unless you pass `failure`. A `failure` callable receives the exception, so it can reword the message. It receives `false` when the action returns `false`:

```php
Prompty::task('Lighting the grill',
  action: fn(): bool => $grill->light(),
  failure: fn(\Throwable|false $reason): string => $reason === FALSE
    ? 'Grill not lit' : 'Grill not lit: ' . $reason->getMessage(),
);
```

A `hint` callable isn't called after an exception, because the action returned no value.

### Spinner and terminal

The spinner animates in a forked child process, which needs the `pcntl` and `posix` extensions. Without them, it shows 1 still frame. It also shows a still frame while your script buffers output with `ob_start()` or writes to a callable [output target](configuration.md#output-target).

A task redraws only on a live terminal: interactive, with ANSI on and output going to a terminal. Otherwise, the task prints the label with its final symbol and the result after the action returns. A [streamed](#streamed-output) task prints its label first, because its output prints under the label as it arrives. In [plain mode](plain-mode.md), every task prints its label first.

### Tasks in a flow

Inside a [flow](flows.md), `->task()` adds a keyed step that takes `->when()` and `->children()` like any other. The flow stores `true` when the action succeeded and `false` when it failed:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', placeholder: 'pear tart')
  ->task('oven', 'Preheating the oven', action: fn(): bool => $oven->preheat(180))
  ->confirm('send', 'Send order?')
    ->when(fn(array $r): bool => $r['oven'])
  ->run();
```

In a flow, the action receives an array of the answers collected so far. The answer of a skipped step is `null`:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', placeholder: 'pear tart')
  ->task('order', 'Preparing the order',
    action: fn(array $r): bool => $kitchen->prepare($r['dish']),
    success: 'Order ready',
  )
  ->run();
```

Wrap a built-in function that takes no arguments, such as `time`, in a closure. Passed as is, it throws an `ArgumentCountError`, because the flow calls it with the answers.

### Streamed output

Some work prints its own output while it runs, such as a bake that reports each stage. To draw that output under the task in place of a spinner, pass `stream: TRUE`:

```php
Prompty::task('Baking the tart',
  action: function (): bool {
    echo "Oven at 180°C\n";
    passthru('bake --timer 40m 2>&1', $code);

    return $code === 0;
  },
  success: 'Tart baked',
  failure: 'The tart did not bake',
  stream: TRUE,
);
```

On a live terminal, a window under the label shows the last 5 lines, with a count of the earlier lines. A line still being written, such as a progress meter, updates in place:

```text
◇  Baking the tart
│  ↑ 2 more
│    Rising 100%
│    Crust golden at the edges
│    Tray 2 of 2 in the top rack
│    Fan cycling, temperature held
│    Both trays out, resting on the rack
```

When the action succeeds, the window collapses into the result line:

```text
◆  Baking the tart
│  ✓ Tart baked (7 lines)
│
```

When the action fails or throws, the window expands into every line it wrote, so you can look for the cause. Without a live terminal, each line is printed once as it arrives.

Each line is drawn dim and indented on the tree's bar, with its colors kept. A long line wraps with its indent and its own leading spaces kept. In the window, it's cut to 1 row with an ellipsis. A line redrawn with carriage returns shows only its last state.

The stream captures output that reaches PHP's output layer:

- `echo` and `print`.
- Child processes run with `passthru()` or `system()`. Their stderr goes straight to the terminal, so add `2>&1` to the command to stream it too.
- Prompty's own output, such as `Prompty::output()`.

Output written straight to a file descriptor reaches the terminal unstyled. That covers `fwrite(STDOUT, ...)` and a process started with `proc_open()` that inherits the terminal.

A streamed task draws on the output target it started on, even when its action calls `Prompty::configure(output: ...)`. Everything the action writes after that call stays in the stream, including Prompty's own output. The new target takes over after the task.

### Nested tasks

A streamed action can run other tasks, streamed or behind a spinner, at any depth. Each nested task prints its label, output and result line once, indented under the task that runs it. After a nested task returns, the outer action keeps streaming. On a live terminal, the nested lines scroll through the outer window:

```php
Prompty::task('Baking the tart',
  action: function (): bool {
    echo "Oven at 180°C\n";

    Prompty::task('Making the pastry',
      action: function (): bool {
        echo "Flour and butter rubbed together\n";

        return TRUE;
      },
      success: 'Pastry made',
      stream: TRUE,
    );

    echo "Tart in the top rack\n";

    return TRUE;
  },
  success: 'Tart baked',
  stream: TRUE,
);
```

Without a live terminal, the tasks print:

```text
◇  Baking the tart
│    Oven at 180°C
│    ◇  Making the pastry
│    │    Flour and butter rubbed together
│    │
│    │  ✓ Pastry made
│    │
│    Tart in the top rack
│
│  ✓ Tart baked
│
```

<details>
<summary><strong>Display modes:</strong> Unicode and ASCII, with and without ANSI</summary>

<table>
  <tr>
    <td></td>
    <td align="center"><strong>ANSI</strong></td>
    <td align="center"><strong>No ANSI</strong></td>
  </tr>
  <tr>
    <td align="right"><strong>Unicode</strong></td>
    <td><img src="../scripts/assets/widget-task.svg" alt="Tasks: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-task-no-ansi.svg" alt="Tasks: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-task-ascii.svg" alt="Tasks: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-task-ascii-no-ansi.svg" alt="Tasks: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Progress bars

<img src="../scripts/assets/widget-progress.svg" alt="Progress bars: Unicode + ANSI">

`progress()` runs an action for each item of an array and shows how many items are done. Use it when you know the number of steps, such as a list of orders to plate:

```php
$plates = Prompty::progress('Plating the orders',
  items: $orders,
  action: fn(string $order): Plate => $kitchen->plate($order),
  success: 'All orders plated',
);
```

While the action runs, a bar under the label shows the finished items and the total:

```text
◇  Plating the orders
│  ████████████░░░░░░░░  12/20
```

After the last item, the result line replaces the bar:

```text
◆  Plating the orders
│  ✓ All orders plated
│
```

`progress()` returns what the action returned for each item, in order and under the keys of `items`. `hint`, `success` and `failure` each take a string or a callable. The `hint` and `success` callables receive the array of results:

```php
Prompty::progress('Setting the tables',
  items: [4, 7, 12],
  action: fn(int $table): string => $room->set($table),
  success: fn(array $tables): string => sprintf('%d tables set', count($tables)),
);
```

An exception from the action stops the work. Prompty draws a failure line, and then `progress()` rethrows the exception, as [`task()`](#task-results) does. A `failure` callable receives the exception. An action that returns `false` doesn't fail: `false` is stored as the result of its item.

With an empty `items` array, `progress()` returns an empty array and draws the success line. It doesn't call the action or draw a bar.

### Bar size and symbols

The bar is up to 20 columns wide. It shrinks on a narrow terminal, and a terminal with no room for a bar shows only the count. To change how it looks, override the `progress_filled` and `progress_empty` [symbols](configuration.md#available-options). In ASCII mode they're `#` and `-`.

The bar needs a live terminal, as [the spinner](#spinner-and-terminal) does. Without one, `progress()` prints the label with its final symbol and the result after the last item. Inside a [streamed task](#streamed-output), it prints the label first and the result at the end, with no bar.

On a live terminal, output that the action prints breaks up the bar. To show that output, call `progress()` inside a streamed task.

### Progress bars in a flow

Inside a [flow](flows.md), `->progress()` adds a keyed step. The action receives the item, and then an array of the answers collected so far. To build the items from earlier answers, pass a closure:

```php
$results = Prompty::flow()
  ->multiselect('extras', 'Extras', options: ['bread' => 'Bread', 'olives' => 'Olives'])
  ->progress('plates', 'Plating the extras',
    items: fn(array $r): array => $r['extras'],
    action: fn(string $extra, array $r): bool => $kitchen->plate($extra),
  )
  ->run();
```

The flow stores `true` after the last item. To keep the results, collect them in the action. Wrap a built-in function that takes 1 argument, such as `trim`, in a closure, because the flow passes 2 arguments.

<details>
<summary><strong>Display modes:</strong> Unicode and ASCII, with and without ANSI</summary>

<table>
  <tr>
    <td></td>
    <td align="center"><strong>ANSI</strong></td>
    <td align="center"><strong>No ANSI</strong></td>
  </tr>
  <tr>
    <td align="right"><strong>Unicode</strong></td>
    <td><img src="../scripts/assets/widget-progress.svg" alt="Progress bars: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-progress-no-ansi.svg" alt="Progress bars: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-progress-ascii.svg" alt="Progress bars: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-progress-ascii-no-ansi.svg" alt="Progress bars: ASCII + No ANSI"></td>
  </tr>
</table>

</details>
