# Widgets

Prompty has 9 widgets that ask a question, and `pause`, which waits for a key. Use this page to pick a widget for each question in your script and to look up its arguments. Each question widget returns the answer, and `pause` returns `true`. Every widget returns `null` after <kbd>Escape</kbd> or <kbd>Ctrl+C</kbd>.

To ask several questions in 1 wizard, add the same widgets to a [flow](flows.md).

Widgets draw only printable text. A newline or tab in a value, label or option label becomes a space. Prompty removes escape sequences such as colors, cursor moves and window titles, and drops every other control character, so a value can't break the tree or control the terminal. It also drops U+202A to U+202E and U+2066 to U+2069. These characters set the direction of text, so they can change the order in which a terminal draws a line. `text`, `textarea`, `suggest` and `path` return the same printable text they drew, and `password` returns printable text too. There are 2 exceptions: `textarea` keeps the newlines of its text, and a [description](#descriptions-hints-and-help) keeps its text styling.

<p align="center">
  <img src="../scripts/assets/widgets.svg" width="100%" alt="Text, select, multiselect and confirm widgets in sequence">
</p>

## Text

<img src="../scripts/assets/widget-text.svg" alt="Text: Unicode + ANSI">

Free-form text input, with an optional `default` and `placeholder`:

```php
$dish = Prompty::text('Dish name',
  default: 'pear tart',
  placeholder: 'pear tart',
  description: "Written on the order ticket and under\n"
    . '"Specials" on the board.',
);
```

`default` pre-fills the input, and `placeholder` is the gray hint shown while the input is empty. The placeholder is never an answer.

Prompty draws an untouched default dim. <kbd>Enter</kbd> accepts it, and the first printable character replaces it. To edit the default instead, move the cursor or delete a character first:

| Key                                                                                                             | Effect                                                           |
|-----------------------------------------------------------------------------------------------------------------|------------------------------------------------------------------|
| <kbd>←</kbd> / <kbd>→</kbd>                                                                                     | Moves the cursor 1 character.                                    |
| <kbd>Alt+←</kbd> / <kbd>Alt+→</kbd>, <kbd>Ctrl+←</kbd> / <kbd>Ctrl+→</kbd>, <kbd>Alt+B</kbd> / <kbd>Alt+F</kbd> | Moves the cursor 1 word.                                         |
| <kbd>Home</kbd> / <kbd>End</kbd>, <kbd>Ctrl+A</kbd> / <kbd>Ctrl+E</kbd>                                         | Moves the cursor to the start or end.                            |
| <kbd>Backspace</kbd>                                                                                            | Deletes the character before the cursor.                         |
| <kbd>Alt+Backspace</kbd>, <kbd>Ctrl+W</kbd>                                                                     | Deletes the word before the cursor.                              |
| <kbd>Delete</kbd>                                                                                               | Deletes the character under the cursor.                          |
| <kbd>Ctrl+K</kbd>                                                                                               | Deletes from the cursor to the end.                              |
| Any printable character                                                                                         | Replaces an untouched default. Otherwise, goes in at the cursor. |

The same keys edit the input of [`suggest`](#suggest) and [`path`](#path). Words are separated by spaces, so `sugar-free` is 1 word. A key set as the [`back_key`](flows.md#step-back-to-an-earlier-step) steps back and never edits.

Prompty ignores any other <kbd>Alt</kbd> combination. <kbd>Escape</kbd> cancels only when you press it on its own.

Text you paste goes in at the cursor as 1 line, or replaces an untouched default. Each newline or tab becomes a space, and trailing newlines are dropped, so a paste never submits the answer. `password`, `suggest`, `path` and a [filtered list](display.md#filter-a-list) take a paste the same way, and [`textarea`](#textarea) keeps the newlines. [`number`](#number) takes a pasted whole number, and every other widget ignores a paste.

Prompty recognizes a paste when the terminal supports bracketed paste, a mode that marks where pasted text starts and ends. In a terminal without that mode, pasted text arrives as key presses, and a newline works as <kbd>Enter</kbd>. It submits the answer, except in `textarea`.

To draw the default dim and italic, override the `input_default` color:

```php
Prompty::configure(colors: ['input_default' => "\e[2;3m"]);
```

Submitting an empty input returns `''`. To make `text`, `textarea`, `suggest` or `path` re-prompt on an empty answer, pass [`required`](answers.md#required-answers).

Prompty trims a [discovered](answers.md#environment-variable-discovery) value, and an empty result takes the `default`:

```php
// All 3 answer 'pear tart'.
// Submitted without typing:
Prompty::text('Dish name', default: 'pear tart');
// Discovered as empty or blank:
Prompty::text('Dish name', default: 'pear tart', discovered: '');
Prompty::text('Dish name', default: 'pear tart', discovered: '  ');
```

In a flow with a `dish` step, an empty `PROMPTY_DISH=` takes the default without prompting. An unset `PROMPTY_DISH` opens the prompt, where submitting without typing gives the same default.

[Stepping back](flows.md#step-back-to-an-earlier-step) refills the input with the earlier answer. That answer is yours, so typing edits it instead of replacing it.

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
    <td><img src="../scripts/assets/widget-text.svg" alt="Text: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-text-no-ansi.svg" alt="Text: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-text-ascii.svg" alt="Text: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-text-ascii-no-ansi.svg" alt="Text: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Textarea

<img src="../scripts/assets/widget-textarea.svg" alt="Textarea: Unicode + ANSI">

Text input with several lines, for a longer answer such as a note. <kbd>Enter</kbd> starts a new line, and <kbd>Ctrl+D</kbd> submits the answer:

```php
$note = Prompty::textarea('Kitchen note',
  description: 'Read out before the order is cooked.',
  rows: 5,
);
```

The answer keeps its newlines, and the completed widget shows every line of it:

```text
◆  Kitchen note
│  No nuts, please.
│  Cream on the side.
│
```

`default`, `placeholder` and stepping back work as in [`text`](#text). <kbd>Enter</kbd> and the arrow keys keep an untouched default, so you can add to it. The other keys that edit `text` work here too. The following keys differ:

| Key                                                                                 | Effect                                                              |
|-------------------------------------------------------------------------------------|---------------------------------------------------------------------|
| <kbd>Enter</kbd>                                                                    | Starts a new line.                                                  |
| <kbd>Ctrl+D</kbd>                                                                   | Submits the answer.                                                 |
| <kbd>↑</kbd> / <kbd>↓</kbd>                                                         | Moves the cursor 1 row, as close to the same column as the row allows. |
| <kbd>Home</kbd> / <kbd>End</kbd>, <kbd>Ctrl+A</kbd> / <kbd>Ctrl+E</kbd>             | Moves the cursor to the start or end of the line.                   |
| <kbd>Ctrl+K</kbd>                                                                   | Deletes from the cursor to the end of the line.                     |

Prompty draws `ctrl+d submit` under the input, even with the [key legend](display.md#key-legend) off. To reword it, override the `legend_submit` label.

A line wider than the terminal wraps onto the next row, and the answer gets no extra newline. Text you paste keeps its newlines, and each tab becomes a space.

`rows` sets how many rows of text show at once, 5 by default. Longer text scrolls with the cursor, and arrows count the hidden rows. With `rows: 3`, a note of 5 lines draws as follows:

```text
◇  Kitchen note
│
│  ↑ 1 more
│  Cream on the side.
│  Warm the bread.
│  Ring the bell.█
│  ↓ 1 more
│
│  ctrl+d submit
│
```

A `rows` below 1 throws an `InvalidArgumentException`.

A [discovered](answers.md#environment-variable-discovery) value can hold newlines. Unlike `text`, `textarea` keeps the spaces and newlines around it. A blank value takes the `default`.

When the [`back_key`](flows.md#step-back-to-an-earlier-step) is `ctrl-d`, the key still submits a `textarea`, so you can't step back from that widget. It steps back from every other widget.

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
    <td><img src="../scripts/assets/widget-textarea.svg" alt="Textarea: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-textarea-no-ansi.svg" alt="Textarea: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-textarea-ascii.svg" alt="Textarea: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-textarea-ascii-no-ansi.svg" alt="Textarea: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Your own editor

To let people write a long answer in the editor they already use, pass `editor: TRUE` to `text` or `textarea`. It's off by default:

```php
$note = Prompty::textarea('Kitchen note', editor: TRUE);
```

<kbd>Ctrl+G</kbd> opens the typed text in the command that the `VISUAL` environment variable names, or `EDITOR` when `VISUAL` isn't set. After you save and close the editor, the widget shows the saved text. You can still change it before you submit.

The command can have arguments. A graphical editor needs the one that makes it wait until you close the file:

```bash
export VISUAL='code --wait'
```

Prompty drops the newline that editors add at the end of the file. In `text`, which holds 1 line, every other newline becomes a space. When the editor exits with an error, the widget keeps the text it had.

The [key legend](display.md#key-legend) lists `ctrl+g editor`. When neither variable is set, or when the [`back_key`](flows.md#step-back-to-an-earlier-step) is `ctrl-g`, the key doesn't open an editor and the legend leaves it out.

While the editor is open, the text is in a file in the temporary directory of the system. Only your user can read the file, and Prompty removes it when the editor closes. The file stays behind when a signal ends the script first, for example when you close the terminal window. On PHP without the `pcntl` extension, so does <kbd>Ctrl+C</kbd> in the terminal while a graphical editor is open. Don't ask for a secret this way: use [`password`](#password), which has no `editor` argument.

## Password

<img src="../scripts/assets/widget-password.svg" alt="Password: Unicode + ANSI">

Free-form text input that draws a mask in place of the typed text. Use it for a secret that must stay out of the scrollback and CI logs:

```php
$code = Prompty::password('Pantry code',
  description: 'Opens the pantry door.',
  required: TRUE,
);
```

The input draws 1 mask symbol for each typed character, and the editing keys and pasting work as they do for [text](#text). After you answer or cancel, or when a callback throws an exception, the widget draws 8 mask symbols, so the line doesn't show how long the answer is. An empty answer draws no mask.

`password` takes no `default`, because a default secret would be in your source code. It takes no `placeholder` either. To answer it in CI, set its [environment variable](answers.md#environment-variable-discovery) in a flow or pass `discovered`. Prompty trims that value, as it does for `text`.

The exception message of a rejected answer holds the mask too, such as `Discovered value "••••••••" for "Pantry code" is not valid.` When you [step back](flows.md#step-back-to-an-earlier-step) to a `password` step, its input is empty, so type the answer again.

To change the mask, override the `mask` symbol. An empty symbol draws nothing while you type:

```php
Prompty::configure(
  symbols_unicode: ['mask' => '●'],
  symbols_ascii: ['mask' => '#'],
);
```

Prompty hides the answer only in what it draws and throws. Keep these limits in mind:

- `password()`, `run()` and `Prompty::results()` return the answer as plain text. Your script must not print it.
- Prompty draws the message of your `validate` callback, and doesn't change an exception that your callback throws. Leave the answer out of both.
- `getTraceAsString()` hides the answer in the calls of Prompty. A dump that expands the objects in a trace, such as `print_r($exception->getTrace())`, can show it when `zend.exception_ignore_args` is off. Don't log such a dump.
- Other processes of the same user can often read an environment variable, and child processes inherit it.
- Prompty turns off the echo of the terminal with `stty`. Where `stty` isn't available, such as in a Windows console, the terminal itself can show the typed characters.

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
    <td><img src="../scripts/assets/widget-password.svg" alt="Password: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-password-no-ansi.svg" alt="Password: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-password-ascii.svg" alt="Password: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-password-ascii-no-ansi.svg" alt="Password: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Number

<img src="../scripts/assets/widget-number.svg" alt="Number: Unicode + ANSI">

Input that accepts only a whole number and returns an `int`. Every limit is optional:

```php
$guests = Prompty::number('Guests',
  default: 2,
  min: 1,
  max: 12,
  description: 'How many places to lay.',
);
```

<kbd>↑</kbd> and <kbd>↓</kbd> change the number by `step`, which is 1 by default, and stop at `min` and `max`. On an empty input, both keys enter the allowed number closest to 0. The other editing keys work as they do for [text](#text). A key that can't be part of a number does nothing, and neither does <kbd>-</kbd> when `min` is 0 or more.

`step` applies only to the arrow keys. The following widget moves 5 minutes at a time, and still accepts a typed `12`:

```php
$minutes = Prompty::number('Resting time',
  default: 20,
  min: 0,
  max: 60,
  step: 5,
);
```

When a typed number is outside the limits, the widget stays open and shows a message:

```text
◇  Guests
│  How many places to lay.
│
│  20█
│  ▲ Enter a whole number from 1 to 12.
│
```

`number` rejects an empty input too, because `null` already means that the widget was canceled. To show your own message for it, pass [`required`](answers.md#required-answers). To reword the message about the limits, override the `number`, `number_min`, `number_max` and `number_range` [labels](configuration.md#option-keys). The last 3 are `sprintf()` formats that receive the limits, the minimum first:

```php
Prompty::configure(labels: [
  'number_range' => 'We seat %d to %d guests.',
]);
```

A `default` or a [discovered](answers.md#environment-variable-discovery) value goes through the same checks. A value that fails them throws an `InvalidArgumentException` before the widget draws anything:

```text
Discovered value "20" for "Guests" is not valid. Enter a whole number from 1 to 12.
```

A `min` above `max` or a `step` below 1 throws an `InvalidArgumentException` too.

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
    <td><img src="../scripts/assets/widget-number.svg" alt="Number: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-number-no-ansi.svg" alt="Number: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-number-ascii.svg" alt="Number: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-number-ascii-no-ansi.svg" alt="Number: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Select

<img src="../scripts/assets/widget-select.svg" alt="Select: Unicode + ANSI">

Pick 1 option from a list. Press the arrow keys to move and <kbd>Enter</kbd> to confirm. To focus an option other than the first, pass its key as `default`:

```php
$course = Prompty::select('Course',
  options: [
    'starter' => 'Starter',
    'main' => 'Main',
    'dessert' => 'Dessert',
  ],
  default: 'main',
  description: 'Where the dish sits in the meal.',
  hints: [
    'starter' => 'Served first, in a small portion.',
    'main' => 'The centre of the meal.',
    'dessert' => 'Sweet, served last.',
  ],
);
```

The following keys move the focus:

| Key                                                      | Effect                                                               |
|----------------------------------------------------------|----------------------------------------------------------------------|
| <kbd>↑</kbd> / <kbd>↓</kbd>, <kbd>←</kbd> / <kbd>→</kbd> | Moves 1 option, and wraps around at the ends.                        |
| <kbd>Page Up</kbd> / <kbd>Page Down</kbd>                | Moves by the number of options shown at once, and stops at the ends. |
| <kbd>Home</kbd> / <kbd>End</kbd>                         | Moves to the first or last option.                                   |

In a list drawn in full, <kbd>Page Up</kbd> and <kbd>Page Down</kbd> move to the first and last option. To show a long list a few options at a time, pass `scroll`, as described in [Long option lists](display.md#long-option-lists). To split a list into named parts, [group the options](#group-options-under-headings).

To narrow a long list by typing, pass `filter: TRUE`, as described in [Filter a list](display.md#filter-a-list).

`options` must hold at least 1 option. An empty `options` throws an `InvalidArgumentException` before the widget draws anything, even when the answer comes from `discovered` or an environment variable:

```text
No options declared for "Course". Provide at least one option.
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
    <td><img src="../scripts/assets/widget-select.svg" alt="Select: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-select-no-ansi.svg" alt="Select: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-select-ascii.svg" alt="Select: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-select-ascii-no-ansi.svg" alt="Select: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Multiselect

<img src="../scripts/assets/widget-multiselect.svg" alt="Multiselect: Unicode + ANSI">

Pick any number of options from a list. Press <kbd>Space</kbd> to toggle an option and <kbd>Enter</kbd> to confirm. The keys that move the focus are the same as in [select](#select). To pre-check options, pass a list of their keys as `default`. Pre-checking every option makes an opt-out list:

```php
$extras = Prompty::multiselect('Extras',
  options: [
    'bread' => 'Bread',
    'olives' => 'Olives',
    'herbs' => 'Herbs',
  ],
  default: ['bread', 'olives', 'herbs'],
  description: 'Anything served alongside.',
  help: 'Space to toggle, enter to confirm.',
);
```

As with [select](#select), `filter: TRUE` narrows the list by typing, and an empty `options` throws an `InvalidArgumentException` that names the widget.

### Check every option at once

2 keys change every option of a `multiselect`:

- <kbd>Ctrl+A</kbd> checks them all. When they're all checked, it clears them.
- <kbd>Ctrl+R</kbd> inverts the selection: it checks the unchecked options and clears the checked ones.

Both keys skip [disabled options](#disabled-options). Neither checks more options than [`max`](#limit-how-many-options-to-choose) allows. When [`back_key`](flows.md#step-back-to-an-earlier-step) is `ctrl-a` or `ctrl-r`, that key only steps back.

### Limit how many options to choose

To set how many options the answer can have, pass `min`, `max` or both:

```php
$extras = Prompty::multiselect('Extras',
  options: [
    'bread' => 'Bread',
    'olives' => 'Olives',
    'herbs' => 'Herbs',
  ],
  min: 1,
  max: 2,
);
```

The limits show under the options while the widget waits:

```text
◇  Extras
│
│❯ ◻ Bread
│  ◻ Olives
│  ◻ Herbs
│
│  Choose 1 to 2.
│
```

- A key that would check an option and take the selection above `max` changes nothing and shows `Choose at most 2.` You can still clear an option, and <kbd>Ctrl+R</kbd> works when the inverted selection fits.
- With fewer than `min` options checked, <kbd>Enter</kbd> shows `Choose at least 1.` and the widget stays open.

The message clears when the selection changes. A `default` with too many or too few options is still pre-checked, and <kbd>Enter</kbd> rejects it.

An answer that comes from a `discovered:` value, an environment variable or a non-interactive `default` follows the same limits. See [Limits on a multiselect](answers.md#limits-on-a-multiselect).

To change the texts, set these [labels](configuration.md#option-keys). Each is a `sprintf()` format:

| Label         | Default               | Receives                    | Shows                                                               |
|---------------|-----------------------|-----------------------------|---------------------------------------------------------------------|
| `limit_min`   | `Choose at least %d.` | The minimum                 | Under the options with only `min`, and as the message for too few.  |
| `limit_max`   | `Choose at most %d.`  | The maximum                 | Under the options with only `max`, and as the message for too many. |
| `limit_range` | `Choose %d to %d.`    | The minimum and the maximum | Under the options with both.                                        |
| `limit_exact` | `Choose exactly %d.`  | The number of options       | Under the options when `min` and `max` are equal.                   |

A format that needs more values than its label receives, or holds an unknown conversion, throws an `InvalidArgumentException`.

A negative limit, a `min` above `max` or a `min` above the number of enabled options throws an `InvalidArgumentException` before the widget draws anything:

```text
Minimum 4 for "Extras" is above the number of enabled options, 3.
```

### Order the answer

The answer lists the checked keys in option order. To get the keys of a saved list back in the order of that list, pass `order`:

```php
$extras = Prompty::multiselect('Extras',
  options: [
    'bread' => 'Bread',
    'olives' => 'Olives',
    'herbs' => 'Herbs',
  ],
  default: ['herbs', 'bread'],
  order: 'default',
);
```

Accepting that default gives `['herbs', 'bread']`. Pick the `order` that matches how you use the answer:

- `'options'`, the default, lists the keys in option order.
- `'default'` lists the `default` keys that are still checked, in `default` order. Newly checked keys follow in option order.
- `'selection'` lists the keys in the order they were checked. The `default` keys count as checked first, in `default` order. A key checked again moves to the end. Options checked together by <kbd>Ctrl+A</kbd> or <kbd>Ctrl+R</kbd> follow in option order.
- A closure sorts the keys. It's a comparator, as for `usort()`: it receives 2 option keys and returns an `int`.

A comparator starts from the `'selection'` order, so keys it ranks equal stay in the order they were checked. To return the checked keys sorted by their labels:

```php
$options = [
  'bread' => 'Bread',
  'olives' => 'Olives',
  'herbs' => 'Herbs',
];

$extras = Prompty::multiselect('Extras',
  options: $options,
  order: fn(string $a, string $b): int => strcmp($options[$a], $options[$b]),
);
```

Pass a function as a closure, such as `strcmp(...)`. A string `order` is read as 1 of the 3 names. A comparator that returns anything other than an `int` throws an `UnexpectedValueException`.

The same `order` applies to a [discovered](answers.md#environment-variable-discovery) value and an environment variable. With `'selection'`, the answer keeps the order of that value or variable. An unknown `order` throws an `InvalidArgumentException` before the widget draws anything.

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
    <td><img src="../scripts/assets/widget-multiselect.svg" alt="Multiselect: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-multiselect-no-ansi.svg" alt="Multiselect: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-multiselect-ascii.svg" alt="Multiselect: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-multiselect-ascii-no-ansi.svg" alt="Multiselect: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Suggest

<img src="../scripts/assets/widget-suggest.svg" alt="Suggest: Unicode + ANSI">

Free-form text input with suggestions. As you type, the options that contain the typed text show under the input, ignoring case. Press <kbd>↑</kbd> or <kbd>↓</kbd> to focus a suggestion and <kbd>Enter</kbd> to take it. With no suggestion focused, <kbd>Enter</kbd> takes the typed text as is, so the answer can be anything.

The following example suggests dishes from a menu, 4 at a time:

```php
$dish = Prompty::suggest('Dish',
  options: [
    'Pear Tart',
    'Apple Crumble',
    'Onion Soup',
    'Lentil Stew',
    'Herb Omelette',
    'Barley Salad',
    'Plum Compote',
    'Walnut Loaf',
  ],
  placeholder: 'Pear Tart',
  description: 'Pick from the menu, or type a dish that is not on it.',
  scroll: 4,
);
```

After typing `a` and pressing <kbd>↓</kbd>:

```text
◇  Dish
│  Pick from the menu, or type a dish that is not on it.
│
│  a█
│❯ Pear Tart
│  Apple Crumble
│  Barley Salad
│  Walnut Loaf
│
```

Pressing <kbd>↓</kbd> on the last suggestion, or <kbd>↑</kbd> on the first, unfocuses it and leaves the typed text as the answer. <kbd>Page Up</kbd> and <kbd>Page Down</kbd> move the focus by the number of suggestions shown at once, and stop at the first and last. <kbd>Home</kbd> and <kbd>End</kbd> move the text cursor. Typing or deleting a character also clears the focus.

`default`, `placeholder` and [discovered](answers.md#environment-variable-discovery) values work as they do for [text](#text). A discovered value can be any text, in `options` or not. To show a long list a few suggestions at a time, pass `scroll`, as described in [Long option lists](display.md#long-option-lists).

An empty `options` list throws an `InvalidArgumentException`, as with [select](#select). The keys of `options` are ignored; the widget returns the suggestion text.

To compute the suggestions yourself, pass a closure as `options`. It receives the typed text and returns the suggestions to draw, which Prompty draws without filtering:

```php
$menu = ['Pear Tart', 'Plum Compote', 'Walnut Loaf'];

// Suggests only the dishes that start with the typed text.
$starts_with = fn(string $typed): array => array_values(array_filter(
  $menu,
  fn(string $dish): bool => stripos($dish, $typed) === 0,
));

$dish = Prompty::suggest('Dish', options: $starts_with);
```

`options` takes a closure, so pass a named function as `find_dishes(...)`. Prompty calls the closure when the widget opens and each time the typed text changes, and never for a discovered value. A return value that isn't an array suggests nothing, and entries that aren't scalar values are skipped.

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
    <td><img src="../scripts/assets/widget-suggest.svg" alt="Suggest: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-suggest-no-ansi.svg" alt="Suggest: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-suggest-ascii.svg" alt="Suggest: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-suggest-ascii-no-ansi.svg" alt="Suggest: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Path

<img src="../scripts/assets/widget-path.svg" alt="Path: Unicode + ANSI">

Text input for a file or directory path. Under the input, the widget suggests the entries of the typed directory that start with the rest of the text, ignoring the case of ASCII letters:

```php
$menu = Prompty::path('Menu file', default: './menus/');
```

After typing `su` and pressing <kbd>↓</kbd>:

```text
◇  Menu file
│
│  ./menus/su█
│❯ summer.txt
│  sunday/
│
```

The following keys use the suggestions. The other keys edit the path as in [`text`](#text):

| Key                                                                     | Effect                                                                      |
|-------------------------------------------------------------------------|-----------------------------------------------------------------------------|
| <kbd>Tab</kbd>                                                          | Completes the focused entry, or the first one when none has focus. A completed directory opens, so its entries show next. |
| <kbd>↑</kbd> / <kbd>↓</kbd>, <kbd>Page Up</kbd> / <kbd>Page Down</kbd> | Moves the focus, as in [`suggest`](#suggest).                               |
| <kbd>Enter</kbd>                                                        | Answers with the focused entry, or with the typed path when none has focus. |

Entries whose names start with a dot show after you type the dot. To suggest only directories, pass `directories_only: TRUE`.

Typing adds to a `default` that ends with a separator, such as `./menus/`. It replaces any other untouched default, as in `text`.

A `~` before the first separator, or on its own, stands for the home directory. The input keeps the `~`, and the answer holds the full path: `~/menus/summer.txt` returns `/home/jane/menus/summer.txt`. The home directory comes from the `HOME` environment variable, or from `USERPROFILE` when `HOME` isn't set.

The answer can be a path that doesn't exist, so the widget also works for a file to create. To accept only an existing file, pass [`validate`](answers.md#validation):

```php
$menu = Prompty::path('Menu file',
  default: './menus/',
  validate: fn(string $path): ?string => is_file($path)
    ? NULL : 'Pick a menu that exists.',
);
```

The widget shows 10 entries at a time. To change that, pass [`scroll`](display.md#long-option-lists).

On Windows, both `/` and `\` separate the parts of a path. The widget suggests a link to a directory as a file there, because following the link can contact another computer. To open the link, type a separator after its name. A path such as `C:menus`, with no separator after the drive, gets no suggestions. Type the full path instead, such as `C:\kitchen\menus`.

The widget lists local directories and opens no file. It suggests nothing for a directory it can't read, a URL or a Windows network path such as `\\host\share`. It leaves out names with characters that Prompty [removes](#widgets), and the names after the first 100,000 in a directory. You can still type any of these paths, except for those characters. The widget reads a directory once, when you open it, so a file created later shows only after you open the directory again.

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
    <td><img src="../scripts/assets/widget-path.svg" alt="Path: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-path-no-ansi.svg" alt="Path: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-path-ascii.svg" alt="Path: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-path-ascii-no-ansi.svg" alt="Path: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Confirm

<img src="../scripts/assets/widget-confirm.svg" alt="Confirm: Unicode + ANSI">

A yes/no toggle. Press the arrow keys or <kbd>Tab</kbd> to switch, <kbd>y</kbd> or <kbd>n</kbd> to pick directly and <kbd>Enter</kbd> to confirm:

```php
$send = Prompty::confirm('Send order?',
  description: 'Passes the order to the kitchen.',
);
```

To end a flow when the answer is No, pass `cancel_on_no: TRUE`. On a No, the widget draws the answer and returns `null`, so a [flow](flows.md) draws its `cancelled` message and `run()` returns `null`, as on <kbd>Escape</kbd>. The No can come from a key press, a `discovered` value or an environment variable.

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
    <td><img src="../scripts/assets/widget-confirm.svg" alt="Confirm: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-confirm-no-ansi.svg" alt="Confirm: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-confirm-ascii.svg" alt="Confirm: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-confirm-ascii-no-ansi.svg" alt="Confirm: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Pause

<img src="../scripts/assets/widget-pause.svg" alt="Pause: Unicode + ANSI">

A message that waits for a key, such as "Press any key to continue" after a welcome screen. Any key continues and returns `true`:

```php
Prompty::pause('Press any key to start the order...',
  description: 'The kitchen opens at noon.',
);
```

To continue only on <kbd>Enter</kbd> and ignore every other key, pass `enter_only: TRUE`. After the key press, Prompty draws the message as completed. To erase the message, pass `erase: TRUE`.

To continue without a key after some seconds, pass [`timeout`](answers.md#answer-after-a-timeout). The pause draws `Continuing in 5 s.` and counts down:

```php
Prompty::pause('Press any key to start the order...', timeout: 5);
```

In [non-interactive mode](answers.md#non-interactive-mode), `pause()` returns `true` without reading a key. Inside a [flow](flows.md), a pause is a keyed step that stores `true`.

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
    <td><img src="../scripts/assets/widget-pause.svg" alt="Pause: Unicode + ANSI"></td>
    <td><img src="../scripts/assets/widget-pause-no-ansi.svg" alt="Pause: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/widget-pause-ascii.svg" alt="Pause: ASCII + ANSI"></td>
    <td><img src="../scripts/assets/widget-pause-ascii-no-ansi.svg" alt="Pause: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Common arguments

The question widgets are `text`, `textarea`, `password`, `number`, `select`, `multiselect`, `suggest`, `path` and `confirm`. The **Widgets** column lists which widgets take each argument:

| Argument                          | Widgets                   | Effect                                            |
|-----------------------------------|---------------------------|---------------------------------------------------|
| `description`                     | Question widgets, `pause` | Draws text under the label.                       |
| `hints`                           | `select`, `multiselect`   | Draws text under the focused option.              |
| `placeholder`                     | `text`, `textarea`, `suggest`, `path` | Draws a hint while the input is empty. |
| [`editor`](#your-own-editor)      | `text`, `textarea`        | Opens the text in an external editor.             |
| [`rows`](#textarea)               | `textarea`                | Sets how many rows of text show at once.          |
| [`options`](#select)              | `select`, `multiselect`, `suggest` | Sets the options to pick from, or to suggest. |
| [`scroll`](display.md#long-option-lists) | `select`, `multiselect`, `suggest`, `path` | Sets how many options show at once. |
| [`disabled`](#disabled-options)   | `select`, `multiselect`   | Shows options that can't be picked, and why.      |
| [`filter`](display.md#filter-a-list) | `select`, `multiselect` | Narrows the options to the typed text.           |
| [`min`, `max`](#limit-how-many-options-to-choose) | `multiselect` | Limits how many options the answer has. |
| [`min`, `max`, `step`](#number)   | `number`                  | Limits the number, and sets the arrow key step.   |
| [`order`](#order-the-answer)      | `multiselect`             | Sets the order of the keys in the answer.         |
| [`directories_only`](#path)       | `path`                    | Suggests only directories.                        |
| [`cancel_on_no`](#confirm)        | `confirm`                 | Cancels on a No.                                  |
| [`enter_only`, `erase`](#pause)   | `pause`                   | Waits for <kbd>Enter</kbd> only, and erases the message. |
| `help`                            | Question widgets, `pause` | Draws a usage tip under the input.                |
| [`default`](answers.md#default-values)      | Question widgets except `password` | Sets the starting answer.                         |
| [`discovered`](answers.md#environment-variable-discovery) | Question widgets | Answers without asking.                           |
| [`transform`](answers.md#transform-answers) | Question widgets          | Rewrites the answer before the widget returns it. |
| [`required`](answers.md#required-answers)   | Question widgets          | Rejects an empty answer.                          |
| [`validate`](answers.md#validation)         | Question widgets          | Rejects an answer with a message and asks again.  |
| [`timeout`](answers.md#answer-after-a-timeout) | Question widgets, `pause` | Answers from the default when no key arrives in time. |

[Answers](answers.md) covers `default`, `transform`, `required`, `validate` and `timeout`.

### Descriptions, hints and help

Every widget takes a `description`, shown under the label. A description can span several lines:

```php
Prompty::text('Dish name',
  description: "Written on the order ticket and under\n"
    . '"Specials" on the board.',
);
```

A description draws dim and italic. It keeps the SGR sequences it carries, so bold, italic, underline and colors written as `\e[...m` still show. Prompty removes every other escape sequence, such as cursor moves and window titles, and drops the remaining control characters. After a sequence that switches an attribute off, such as `\e[0m` or `\e[22m`, the text returns to dim italic. Each line ends with a full reset, so styling stops at the end of its line:

```php
Prompty::select('Course',
  options: [
    'starter' => 'Starter',
    'main' => 'Main',
    'dessert' => 'Dessert',
  ],
  description: "Where the dish sits in the meal.\n"
    . "\e[1mDessert\e[22m goes out \e[4mafter the mains\e[24m.",
);
```

With ANSI output off or `NO_COLOR` set, Prompty removes the styling and draws the description as plain text.

`select` and `multiselect` also take `hints`, keyed by option. The hint shows under the focused option and can span several lines:

```php
Prompty::select('Method',
  options: [
    'baked' => 'Baked',
    'poached' => 'Poached',
    'grilled' => 'Grilled',
  ],
  hints: [
    'baked' => 'Dry heat, all the way through.',
    'poached' => "Gently, in barely moving liquid.\n"
      . 'Keeps delicate things whole.',
    'grilled' => 'Over the flame for colour. Fast, hot, and unforgiving.',
  ],
);
```

Every widget also takes `help`, a usage tip drawn dim under the input or the option list. Put how to answer in `help` and what the question means in `description`:

```php
Prompty::multiselect('Extras',
  options: [
    'bread' => 'Bread',
    'olives' => 'Olives',
    'herbs' => 'Herbs',
  ],
  description: 'Anything served alongside.',
  hints: [
    'bread' => 'Warm, cut at the table.',
    'olives' => 'Marinated, served in oil.',
    'herbs' => 'Picked the same morning.',
  ],
  help: 'Space to toggle, enter to confirm.',
);
```

The help shows only while the widget waits for an answer. The line drawn after an answer or a cancellation leaves it out. A widget answered from a [discovered](answers.md#environment-variable-discovery) value draws no help. On `select` and `multiselect`, the focused option's hint stays under that option, and the help follows the whole list:

```text
◇  Extras
│  Anything served alongside.
│
│❯ ◻ Bread
│    ↳ Warm, cut at the table.
│  ◻ Olives
│  ◻ Herbs
│
│  Space to toggle, enter to confirm.
│
```

Like a description, the help can span several lines.

### Group options under headings

To split the options of a `select` or `multiselect` into named parts, nest them in `options`. The key of each nested array becomes a heading:

```php
Prompty::select('Dish',
  options: [
    'Mains' => ['stew' => 'Lentil Stew', 'omelette' => 'Herb Omelette'],
    'Desserts' => ['tart' => 'Pear Tart', 'compote' => 'Plum Compote'],
  ],
);
```

Headings draw bold, and the focus skips them:

```text
◇  Dish
│
│  Mains
│❯ ● Lentil Stew
│  ○ Herb Omelette
│  Desserts
│  ○ Pear Tart
│  ○ Plum Compote
│
```

The answer is the option key, such as `'tart'`. Pass the same key in `default`, `discovered`, `hints` and `disabled`, without the heading.

You can mix grouped and ungrouped options. An ungrouped option that follows a group has a blank row above it. Groups can't hold other groups.

Use each option key only once in the whole list. A repeated key throws an `InvalidArgumentException` before the widget draws anything:

```text
Option "tart" for "Dish" is declared twice. Use each option key only once, also across groups.
```

An empty group throws one too:

```text
Group "Mains" for "Dish" has no options. Provide at least one option in each group.
```

[Long option lists](display.md#long-option-lists) shows how headings draw in a list that scrolls.

### Disabled options

To show an option that can't be picked right now, pass `disabled` to `select` or `multiselect`. It takes a reason for each option, keyed by option:

```php
Prompty::select('Course',
  options: [
    'starter' => 'Starter',
    'main' => 'Main',
    'dessert' => 'Dessert',
  ],
  disabled: ['dessert' => 'The pastry oven is off'],
);
```

A disabled option draws dim, with its own mark and the reason after the label. The focus skips it, whichever key moves the focus:

```text
◇  Course
│
│❯ ● Starter
│  ○ Main
│  ⊘ Dessert (The pastry oven is off)
│
```

A blank reason leaves out the parentheses. To change the mark, override the `disabled` [symbol](configuration.md#option-keys).

In a [flow](flows.md), pass a closure to disable an option based on an earlier answer:

```php
Prompty::flow()
  ->select('course', 'Course',
    options: ['main' => 'Main', 'dessert' => 'Dessert'],
  )
  ->multiselect('extras', 'Extras',
    options: ['bread' => 'Bread', 'olives' => 'Olives'],
    disabled: fn(array $r): array => $r['course'] === 'dessert'
      ? ['olives' => 'Not served with dessert']
      : [],
  )
  ->run();
```

A `disabled` key that isn't in `options` throws an `InvalidArgumentException` before the widget draws anything. So does a list in which every option is disabled:

```text
Every option for "Course" is disabled. Provide at least one enabled option.
```

A disabled option can't be the answer from a [discovered or default value](answers.md#discovered-and-default-values-must-be-valid-answers) either.
