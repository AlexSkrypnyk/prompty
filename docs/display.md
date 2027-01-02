# Display

Use this page to control how Prompty draws in different terminals. Prompty detects Unicode support, ANSI colors and the terminal width from the environment, and you can force each one. A long option list can scroll or narrow as you type, and a legend can list the keys each widget accepts. `unicode` and `ansi` combine into 4 display modes. The following table shows a flat flow in each mode:

<table align="center">
  <tr>
    <td></td>
    <td align="center"><strong>ANSI</strong></td>
    <td align="center"><strong>No ANSI</strong></td>
  </tr>
  <tr>
    <td align="right"><strong>Unicode</strong></td>
    <td><img src="../scripts/assets/flow.svg" width="100%" alt="Unicode + ANSI"></td>
    <td><img src="../scripts/assets/flow-no-ansi.svg" width="100%" alt="Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/flow-ascii.svg" width="100%" alt="ASCII + ANSI"></td>
    <td><img src="../scripts/assets/flow-ascii-no-ansi.svg" width="100%" alt="ASCII + No ANSI"></td>
  </tr>
</table>

## Unicode, ASCII and ANSI colors

Prompty detects Unicode support from the locale in the first of `LC_ALL`, `LC_CTYPE` and `LANG` that isn't empty. When all 3 are empty, it checks the locale that PHP uses. A UTF-8 locale gets symbols such as `◆`, `◇`, `│` and `●`. Any other locale gets their ASCII forms: `+`, `o`, `|` and `(*)`.

Prompty uses ANSI colors unless the [`NO_COLOR`](https://no-color.org/) environment variable is set to a non-empty value or `TERM` is `dumb`.

To force Unicode or ANSI on or off for every widget and flow:

```php
Prompty::configure(unicode: FALSE); // Always ASCII
Prompty::configure(unicode: TRUE);  // Always Unicode
Prompty::configure(ansi: FALSE); // Suppress all color codes
Prompty::configure(ansi: TRUE);  // Force ANSI colors
```

To force them for 1 flow:

```php
$results = Prompty::flow()
  // ...
  ->run(unicode: FALSE, ansi: FALSE);
```

The following table shows a nested flow in each mode:

<table align="center">
  <tr>
    <td></td>
    <td align="center"><strong>ANSI</strong></td>
    <td align="center"><strong>No ANSI</strong></td>
  </tr>
  <tr>
    <td align="right"><strong>Unicode</strong></td>
    <td><img src="../scripts/assets/flow-nested.svg" width="100%" alt="Nested Unicode + ANSI"></td>
    <td><img src="../scripts/assets/flow-nested-no-ansi.svg" width="100%" alt="Nested Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="../scripts/assets/flow-nested-ascii.svg" width="100%" alt="Nested ASCII + ANSI"></td>
    <td><img src="../scripts/assets/flow-nested-ascii-no-ansi.svg" width="100%" alt="Nested ASCII + No ANSI"></td>
  </tr>
</table>

## Long option lists

`select`, `multiselect` and `suggest` draw every option by default, and [`path`](widgets.md#path) draws 10 entries. For a long list, pass `scroll` with the number of options to show at once:

```php
$dish = Prompty::select('Menu',
  options: [
    'tart' => 'Pear Tart',
    'crumble' => 'Apple Crumble',
    'soup' => 'Onion Soup',
    'stew' => 'Lentil Stew',
    'omelette' => 'Herb Omelette',
    'salad' => 'Barley Salad',
    'compote' => 'Plum Compote',
    'loaf' => 'Walnut Loaf',
  ],
  default: 'compote',
  scroll: 3,
);
```

The window opens with the focused option in view. Moving the focus past the top or bottom row shifts the window until the focused option is in view. The window shifts further to show the [disabled options](widgets.md#disabled-options) beside it. The focused option always stays in view, so a long run of disabled options shows only as many as fit beside it. The rows above and below the window count the options hidden on each side:

```text
◇  Menu
│
│  ↑ 4 more
│  ○ Herb Omelette
│  ○ Barley Salad
│❯ ● Plum Compote
│  ↓ 1 more
│
```

In a scrolled `multiselect`, focus starts on the first pre-checked option, so the window opens with it in view. A list drawn in full keeps focus on the first option. The answer line shows the chosen options, the same as in a list drawn in full.

In a list with [headings](widgets.md#group-options-under-headings), `scroll` and both counts include only the options. The heading of the first option shown stays at the top of the window, even when the options above it in the group are hidden. Blank rows keep the window at the same height as headings scroll in and out:

```text
◇  Dish
│
│
│  Mains
│❯ ● Lentil Stew
│  ○ Herb Omelette
│
│  ↓ 2 more
│
```

In `suggest` and `path`, the window holds the matches for the typed text. It opens at the top of the matches each time the typed text changes.

A `scroll` of `0`, or one at or above the number of options, draws every option. A negative `scroll` throws an `InvalidArgumentException` before the widget draws anything:

```text
Scroll size -1 for "Menu" is not valid. Use 0 to show every option, or the number of options to show at once.
```

To set the size for every `select`, `multiselect`, `suggest` and `path`, pass `scroll` to [`Prompty::configure()`](configuration.md). To set it for 1 flow, pass it to the flow's `run()`, which wins over `configure()`. A widget's own `scroll` wins over both. For `path`, only its own `scroll: 0` draws every entry:

```php
Prompty::configure(scroll: 10);
```

## Filter a list

To let people type part of a label instead of moving through a long `select` or `multiselect`, pass `filter: TRUE`:

```php
$dish = Prompty::select('Dish',
  options: [
    'tart' => 'Pear Tart',
    'crumble' => 'Apple Crumble',
    'soup' => 'Onion Soup',
    'stew' => 'Lentil Stew',
    'omelette' => 'Herb Omelette',
    'salad' => 'Barley Salad',
    'compote' => 'Plum Compote',
    'loaf' => 'Walnut Loaf',
  ],
  scroll: 5,
  filter: TRUE,
);
```

As you type, the list narrows to the options whose label contains the typed text, ignoring case. After typing `le`:

```text
◇  Dish
│
│  le█
│❯ ● Apple Crumble
│  ○ Lentil Stew
│  ○ Herb Omelette
│  ○ Barley Salad
│
```

The answer is always the key of a declared option. The scroll window and its counts follow the narrowed list.

In a list with [headings](widgets.md#group-options-under-headings), the filter ignores the headings. Each heading shows while an option under it matches.

The keys work as follows in a list with a filter:

- <kbd>↑</kbd>, <kbd>↓</kbd>, <kbd>Page Up</kbd> and <kbd>Page Down</kbd> move the focus.
- <kbd>Space</kbd> toggles the focused option in `multiselect`, so you can't type a space there. In `select`, it types a space.
- <kbd>Ctrl+A</kbd> and <kbd>Ctrl+R</kbd> in `multiselect` [change every option](widgets.md#check-every-option-at-once) that matches, and leave the hidden ones as they are.
- [Pasted text](widgets.md#text) goes into the typed text in both widgets, with its spaces.
- The [editing keys of `text`](widgets.md#text), such as <kbd>←</kbd>, <kbd>Home</kbd> and <kbd>Backspace</kbd>, edit the typed text.

The focused option keeps the focus while it matches. Otherwise, the first match takes the focus until the option matches again. In `multiselect`, checked options stay checked while the filter hides them, and the answer includes them. They also count toward [`min` and `max`](widgets.md#limit-how-many-options-to-choose).

When nothing matches, the list shows `No matches.` and <kbd>Enter</kbd> does nothing. <kbd>Enter</kbd> also does nothing while only [disabled options](widgets.md#disabled-options) match. To reword the message, override the `no_matches` [label](configuration.md#option-keys).

## Long lines

Prompty wraps every line of its own that's wider than the terminal. Labels, descriptions, options, hints, help, errors and answers break between words, and each continuation row starts with the same bar and indent as its first row. In labels, notes, descriptions, hints, help and task lines, the continuation rows also keep the leading spaces of the line. A word wider than the row breaks at the row's edge:

```text
◆  Extras
│  Sourdough bread, warm, cut at the table, Marinated olives, served in oil,
│  Herbs picked the same morning
│
```

Prompty measures the terminal width at most once a second, so frames draw at the new width within 1 second of a resize. It reads a positive `COLUMNS` environment variable first, then the width `stty size` reports when standard input is a terminal, and falls back to 80 columns. Wide characters such as emoji count as 2 columns.

To wrap at a fixed width, pass `width` to [`Prompty::configure()`](configuration.md). To set it for 1 flow, pass it to the flow's `run()`. A `width` of `0` detects the terminal width again, and a negative `width` throws an `InvalidArgumentException`:

```php
Prompty::configure(width: 100);
```

Lines you print with `Prompty::output()` keep your layout, so Prompty doesn't wrap them. To fit them to the terminal yourself, measure them with [`Prompty::width()` and `Prompty::terminalWidth()`](output.md#style-your-own-lines).

## Key legend

To show the keys each widget accepts, pass `legend: TRUE` to [`Prompty::configure()`](configuration.md). To show them for 1 flow, pass it to the flow's `run()`. Each widget then draws a dim legend after its `help`, so `help` can hold tips about the answer itself:

```text
◇  Extras
│
│❯ ◻ Bread
│  ◻ Olives
│  ◻ Herbs
│
│  ↑↓ move · space toggle · ctrl+a all · ctrl+r invert · enter confirm
│
```

Each widget type lists its own keys:

| Widget        | Legend                                     |
|---------------|--------------------------------------------|
| `text`        | `enter confirm`                            |
| `textarea`    | `enter new line · ctrl+d submit`           |
| `password`    | `enter confirm`                            |
| `number`      | `↑↓ change · enter confirm`                |
| `select`      | `↑↓ move · enter confirm`                  |
| `multiselect` | `↑↓ move · space toggle · ctrl+a all · ctrl+r invert · enter confirm`   |
| `suggest`     | `type to filter · ↑↓ move · enter confirm` |
| `path`        | `type to filter · ↑↓ move · tab complete · enter confirm` |
| `confirm`     | `←→ toggle · y/n choose · enter confirm`   |
| `pause`       | `any key continue`                         |
| `pause` with `enter_only: TRUE` | `enter continue`         |

A `select` or `multiselect` with a [filter](#filter-a-list) lists `type to filter` first.

In ASCII mode, the arrows read `up/down` and `left/right`, and a `-` separates the keys. Like the help, the legend shows only while the widget waits for an answer. With the legend off, `textarea` still draws `ctrl+d submit`.

A `text` or `textarea` with [`editor: TRUE`](widgets.md#your-own-editor) adds `ctrl+g editor` after its own keys when an editor is configured.

In a flow, a step that can [step back](flows.md#step-back-to-an-earlier-step) adds the back key at the end, such as `↑↓ move · enter confirm · ctrl+u back`. The first step that asks a question leaves it out. When `back_key` is `ctrl-a` or `ctrl-r`, the `multiselect` legend leaves out `ctrl+a all` or `ctrl+r invert`.

To reword the legend, override its `legend_*` [labels](configuration.md#available-options). The arrows come from the `legend_vertical` and `legend_horizontal` symbols, and the separator from `legend_separator`. A label set to `''` removes its key from the legend:

```php
Prompty::configure(legend: TRUE, labels: [
  'legend_enter' => 'enter to send',
  'legend_type' => '',
]);
```
