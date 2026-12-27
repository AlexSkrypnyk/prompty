<p align="center">
  <a href="https://github.com/AlexSkrypnyk/prompty" rel="noopener">
  <img height=200px src="logo.png" alt="Prompty logo"></a>
</p>

<h1 align="center">Zero-dependency interactive CLI prompt library for PHP</h1>

<div align="center">

[![GitHub Issues](https://img.shields.io/github/issues/alexskrypnyk/prompty.svg)](https://github.com/alexskrypnyk/prompty/issues)
[![GitHub Pull Requests](https://img.shields.io/github/issues-pr/alexskrypnyk/prompty.svg)](https://github.com/alexskrypnyk/prompty/pulls)
[![Test PHP](https://github.com/alexskrypnyk/prompty/actions/workflows/test-php.yml/badge.svg)](https://github.com/alexskrypnyk/prompty/actions/workflows/test-php.yml)
[![codecov](https://codecov.io/gh/alexskrypnyk/prompty/graph/badge.svg?token=7WEB1IXBYT)](https://codecov.io/gh/alexskrypnyk/prompty)
![GitHub release (latest by date)](https://img.shields.io/github/v/release/alexskrypnyk/prompty)
![LICENSE](https://img.shields.io/github/license/alexskrypnyk/prompty)
![Renovate](https://img.shields.io/badge/renovate-enabled-green?logo=renovatebot)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/AlexSkrypnyk/prompty/badge)](https://scorecard.dev/viewer/?uri=github.com/AlexSkrypnyk/prompty)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/16691/badge)](https://www.bestpractices.dev/projects/16691)

</div>

---

<p align="center">
  <img src="scripts/assets/flow-nested.svg" height="400" alt="Nested flow">
</p>

Prompty asks questions in the terminal for PHP command-line scripts, from a single text prompt to a multi-step wizard. It's 1 file with no dependencies, so you can require it, install it with Composer or embed it in your script. This README is for PHP developers and covers installing Prompty, building prompts and flows, testing them and shipping the script that uses them.

## Features

- 📦 [**Zero dependencies**](#installation) - 1 file for PHP 8.3 or later: require it, install it with Composer or [embed](#embedding) it in your script
- 🧩 [**Widgets**](#widgets) - `text`, `select`, `multiselect`, `suggest`, `confirm` and `pause`, with descriptions, hints and help
- 📣 [**Output**](#output) - notes, tables, boxes and your own styled lines in the tree, and tasks that run work behind a spinner or stream its output
- 🔀 [**Flows**](#flows) - a wizard declared as 1 chain, with nested conditional steps, steps built from earlier answers, your own step objects, numbering, sections and step back
- 🌍 [**Answers**](#answers) - answers from environment variables, script values or defaults for CI, transformed and validated before they return
- ⚙️ [**Configuration**](#configuration) - Unicode or ASCII, ANSI colors, long lists, a key legend, labels, symbols and the output target
- 🧪 [**Ship and test**](#ship-and-test-a-script) - an embedder, a starter script and a PHPUnit test harness

## Contents

- [Installation](#installation)
- [Quick start](#quick-start)
- [Widgets](#widgets)
  - [Text](#text)
  - [Select](#select)
  - [Multiselect](#multiselect)
  - [Suggest](#suggest)
  - [Confirm](#confirm)
  - [Pause](#pause)
  - [Common arguments](#common-arguments)
- [Output](#output)
  - [Notes](#notes)
  - [Tables and boxes](#tables-and-boxes)
  - [Tasks](#tasks)
- [Flows](#flows)
  - [Nested flows with conditions](#nested-flows-with-conditions)
  - [Steps built from earlier answers](#steps-built-from-earlier-answers)
  - [Step providers](#step-providers)
  - [Numbering and sections](#numbering-and-sections)
  - [Step back to an earlier step](#step-back-to-an-earlier-step)
- [Answers](#answers)
  - [Where answers come from](#where-answers-come-from)
  - [Transform and validate answers](#transform-and-validate-answers)
- [Configuration](#configuration)
  - [Available options](#available-options)
  - [Display](#display)
  - [Other methods](#other-methods)
- [Ship and test a script](#ship-and-test-a-script)
  - [Embedding](#embedding)
  - [Starter script](#starter-script)
  - [Test harness](#test-harness)
- [Contributing](#contributing)
- [Security](#security)

## Installation

Prompty is a single PHP file with no dependencies. It requires PHP 8.3 or later. To move a script from 1.x, follow [Upgrade from 1.x to 2.x](UPGRADING.md).

<details>
<summary><a name="download-from-releases"></a><strong>Download from releases:</strong> the editions, their minified copies and the payload files</summary>

Each release has 3 editions of the class. Pick the smallest one that has everything your script calls, and download its file from the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest) assets:

| Edition  | File to download     | What it contains                                                                        |
|----------|----------------------|-----------------------------------------------------------------------------------------|
| `full`   | `Prompty.php`        | Everything in this README                                                               |
| `slim`   | `Prompty.slim.php`   | Notes, flows with 1 level and the `text`, `select`, `multiselect` and `confirm` widgets |
| `output` | `Prompty.output.php` | Tasks, tables, boxes and notes, for a script that asks nothing                          |

Every edition has the configuration and the [text methods](#other-methods). [Modules](#modules) lists exactly what each edition holds. The files are built for each release, so the repository doesn't have a copy.

Each edition also comes in 2 smaller copies that run the same way:

| Edition  | Minified                | Compact                     |
|----------|-------------------------|-----------------------------|
| `full`   | `Prompty.min.php`       | `Prompty.compact.php`       |
| `slim`   | `Prompty.slim.min.php`  | `Prompty.slim.compact.php`  |
| `output` | `Prompty.output.min.php` | `Prompty.output.compact.php` |

A minified copy has no blank lines, no comments except the bundle line and the license header, and no interfaces except `PromptyStepInterface`. Its class body is on 1 line. A compact copy also has no optional whitespace, and its internal names, variables and parameters are shortened. Both copies keep the [Unicode symbols](#unicode-and-ascii), so save them as UTF-8.

<a name="bundle-line"></a>Every edition, copy and payload file has a `// Bundle:` line near the top. The line names the version, the edition, the modules and the command that builds the file again:

```text
// Bundle: Prompty 2.0.0, slim edition, min. Modules: base,input,text,select,multiselect,confirm,flow. Rebuild: php embed.php --edition=slim --stdout Prompty.slim.min.php
```

To run a command that starts with `php embed.php`, put `embed.php` and `Prompty.php` of the same release in 1 directory. For a payload file, replace `--stdout` with `--payload`. Run a command that starts with `php scripts/build.php` in a clone of the repository, at the tag of the version. It writes to the `.artifacts/build/` directory.

For testing, also download `PromptyTestTrait.php` from the same release.

To check what an embedded script carries, compare it with the payload files. Each one holds the exact code `embed.php` writes between the markers for 1 edition and mode:

| Edition  | Minified                     | Compact                          |
|----------|------------------------------|----------------------------------|
| `full`   | `Prompty.min.payload`        | `Prompty.compact.payload`        |
| `slim`   | `Prompty.slim.min.payload`   | `Prompty.slim.compact.payload`   |
| `output` | `Prompty.output.min.payload` | `Prompty.output.compact.payload` |

[Verify an embedded script](#verify-an-embedded-script) shows how to check a script against a release.

To embed the class in your script, see [Embedding](#embedding).

</details>

<details>
<summary><a name="verifying-a-download"></a><strong>Verifying a download:</strong> check the signed checksums and the attestations</summary>

Every release ships a `SHA256SUMS` file signed with the maintainer's GPG key, and a build attestation for every PHP file and payload. To check a download with GPG or the GitHub CLI, follow [Verifying a release](SECURITY.md#verifying-a-release) in `SECURITY.md`, which also lists the key's fingerprint.

</details>

<details>
<summary><a name="composer"></a><strong>Composer:</strong> install the package with Composer</summary>

```bash
composer require alexskrypnyk/prompty
```

Composer autoloads the library's classes and `PromptyTestTrait`. To embed Prompty in a script, download `Prompty.php` and `embed.php` from a [release](#download-from-releases).

</details>

## Quick start

Require the file and call a widget. Called outside a flow, a widget sets up the terminal, asks its question and returns the answer:

```php
require_once __DIR__ . '/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$dish = Prompty::text('Dish name');
$course = Prompty::select('Course', options: [
  'starter' => 'Starter',
  'main' => 'Main',
]);
$send = Prompty::confirm('Send order?');

if ($send) {
  echo "Sending $dish for the $course course...\n";
}
```

To ask a series of questions as 1 wizard, chain them into a [flow](#flows). A script can mix standalone widgets and flows:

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

To ship a single file instead, [embed](#embedding) the minified class in your script. To start from a template, copy the [starter script](#starter-script).

## Widgets

Prompty has 5 widgets that ask a question, and `pause`, which waits for a key. Each question widget returns the answer, or `null` when the user presses <kbd>Escape</kbd> or <kbd>Ctrl+C</kbd>. Expand a widget's **Details** for its usage and examples.

Widgets draw only printable text. A newline or tab in a value, label or option label becomes a space. Prompty removes escape sequences such as colors, cursor moves and window titles, and drops every other control character, so a value can't break the tree or control the terminal. `text` and `suggest` return the same printable text they drew. A [description](#descriptions-hints-and-help) also keeps its text styling.

<p align="center">
  <img src="scripts/assets/widgets.svg" width="100%" alt="Text, select, multiselect and confirm widgets in sequence">
</p>

### Text

<img src="scripts/assets/widget-text.svg" alt="Text: Unicode + ANSI">

Free-form text input, with an optional `default` and `placeholder`.

<details>
<summary><strong>Details:</strong> Text</summary>

```php
$dish = Prompty::text('Dish name',
  default: 'pear tart',
  placeholder: 'e.g. pear tart',
  description: "Written on the order ticket and under\n"
    . '"Specials" on the board.',
);
```

`default` pre-fills the input, and `placeholder` is the gray hint shown while the input is empty. The placeholder is never an answer.

Prompty draws an untouched default dim. <kbd>Enter</kbd> accepts it, and the first printable character replaces it. To edit the default instead, move the cursor or delete a character first:

| Key                              | Effect                                  |
|----------------------------------|-----------------------------------------|
| <kbd>←</kbd> / <kbd>→</kbd>      | Moves the cursor 1 character.           |
| <kbd>Home</kbd> / <kbd>End</kbd> | Moves the cursor to the start or end.   |
| <kbd>Backspace</kbd>             | Deletes the character before the cursor. |
| <kbd>Delete</kbd>                | Deletes the character under the cursor. |
| Any printable character          | Replaces an untouched default, or inserts it at the cursor. |

To draw the default dim and italic, override the `input_default` color:

```php
Prompty::configure(colors: ['input_default' => "\e[2;3m"]);
```

Submitting an empty input returns `''`. To make `text` or `suggest` re-prompt on an empty answer, pass [`required`](#required-answers).

Prompty trims a [discovered](#environment-variable-discovery) value, and an empty result takes the `default`:

```php
// All 3 answer 'pear tart'.
// Submitted without typing:
Prompty::text('Dish name', default: 'pear tart');
// Discovered as empty or blank:
Prompty::text('Dish name', default: 'pear tart', discovered: '');
Prompty::text('Dish name', default: 'pear tart', discovered: '  ');
```

In a flow with a `dish` step, an empty `PROMPTY_DISH=` takes the default without prompting. An unset `PROMPTY_DISH` opens the prompt, where submitting without typing gives the same default.

[Stepping back](#step-back-to-an-earlier-step) refills the input with the earlier answer. That answer is yours, so typing edits it instead of replacing it.

</details>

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
    <td><img src="scripts/assets/widget-text.svg" alt="Text: Unicode + ANSI"></td>
    <td><img src="scripts/assets/widget-text-no-ansi.svg" alt="Text: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/widget-text-ascii.svg" alt="Text: ASCII + ANSI"></td>
    <td><img src="scripts/assets/widget-text-ascii-no-ansi.svg" alt="Text: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

### Select

<img src="scripts/assets/widget-select.svg" alt="Select: Unicode + ANSI">

Pick 1 option from a list. Press the arrow keys to move and <kbd>Enter</kbd> to confirm. To focus an option other than the first, pass its key as `default`.

<details>
<summary><strong>Details:</strong> Select</summary>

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

`options` must hold at least 1 option. An empty `options` throws an `InvalidArgumentException` before the widget draws anything, even when the answer comes from `discovered` or an environment variable:

```text
No options declared for "Course". Provide at least one option.
```

</details>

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
    <td><img src="scripts/assets/widget-select.svg" alt="Select: Unicode + ANSI"></td>
    <td><img src="scripts/assets/widget-select-no-ansi.svg" alt="Select: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/widget-select-ascii.svg" alt="Select: ASCII + ANSI"></td>
    <td><img src="scripts/assets/widget-select-ascii-no-ansi.svg" alt="Select: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

### Multiselect

<img src="scripts/assets/widget-multiselect.svg" alt="Multiselect: Unicode + ANSI">

Pick any number of options from a list. Press <kbd>Space</kbd> to toggle an option and <kbd>Enter</kbd> to confirm. To pre-check options, pass a list of their keys as `default`. Pre-checking every option makes an opt-out list.

<details>
<summary><strong>Details:</strong> Multiselect</summary>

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

As with [select](#select), an empty `options` throws an `InvalidArgumentException` that names the widget.

The answer lists the checked keys in option order. To answer a saved list in its own order, pass `order`:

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
- `'selection'` lists the keys in the order they were checked. The `default` keys count as checked first, in `default` order. A key checked again moves to the end.
- A closure sorts the keys. It's a comparator, as for `usort()`: it receives 2 option keys and returns an `int`.

A comparator starts from the `'selection'` order, so keys it ranks equal stay in the order they were checked. To answer the checked keys sorted by their labels:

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

The same `order` applies to a [discovered](#environment-variable-discovery) value and an environment variable. With `'selection'`, those keep the order they give. An unknown `order` throws an `InvalidArgumentException` before the widget draws anything.

</details>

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
    <td><img src="scripts/assets/widget-multiselect.svg" alt="Multiselect: Unicode + ANSI"></td>
    <td><img src="scripts/assets/widget-multiselect-no-ansi.svg" alt="Multiselect: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/widget-multiselect-ascii.svg" alt="Multiselect: ASCII + ANSI"></td>
    <td><img src="scripts/assets/widget-multiselect-ascii-no-ansi.svg" alt="Multiselect: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

### Suggest

<img src="scripts/assets/widget-suggest.svg" alt="Suggest: Unicode + ANSI">

Free-form text input with suggestions. As you type, the options that contain the typed text show under the input, ignoring case. Press <kbd>↑</kbd> or <kbd>↓</kbd> to focus a suggestion and <kbd>Enter</kbd> to take it. With no suggestion focused, <kbd>Enter</kbd> takes the typed text as is, so the answer can be anything.

<details>
<summary><strong>Details:</strong> Suggest</summary>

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

Pressing <kbd>↓</kbd> on the last suggestion, or <kbd>↑</kbd> on the first, unfocuses it and leaves the typed text as the answer. Typing or deleting a character also clears the focus.

`default`, `placeholder` and [discovered](#environment-variable-discovery) values work as they do for [text](#text). A discovered value can be any text, in `options` or not. To show a long list a few suggestions at a time, pass `scroll`, as described in [Long option lists](#long-option-lists).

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

</details>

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
    <td><img src="scripts/assets/widget-suggest.svg" alt="Suggest: Unicode + ANSI"></td>
    <td><img src="scripts/assets/widget-suggest-no-ansi.svg" alt="Suggest: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/widget-suggest-ascii.svg" alt="Suggest: ASCII + ANSI"></td>
    <td><img src="scripts/assets/widget-suggest-ascii-no-ansi.svg" alt="Suggest: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

### Confirm

<img src="scripts/assets/widget-confirm.svg" alt="Confirm: Unicode + ANSI">

A yes/no toggle. Press the arrow keys or <kbd>Tab</kbd> to switch, <kbd>y</kbd> or <kbd>n</kbd> to pick directly and <kbd>Enter</kbd> to confirm.

<details>
<summary><strong>Details:</strong> Confirm</summary>

```php
$send = Prompty::confirm('Send order?',
  description: 'Passes the order to the kitchen.',
);
```

To end a flow when the answer is No, pass `cancel_on_no: TRUE`. A No then draws its answer line and returns `null`, so a [flow](#flows) draws its `cancelled` message and `run()` returns `null`, as on <kbd>Escape</kbd>. The No can come from a key press, a `discovered` value or an environment variable.

</details>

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
    <td><img src="scripts/assets/widget-confirm.svg" alt="Confirm: Unicode + ANSI"></td>
    <td><img src="scripts/assets/widget-confirm-no-ansi.svg" alt="Confirm: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/widget-confirm-ascii.svg" alt="Confirm: ASCII + ANSI"></td>
    <td><img src="scripts/assets/widget-confirm-ascii-no-ansi.svg" alt="Confirm: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

### Pause

<img src="scripts/assets/widget-pause.svg" alt="Pause: Unicode + ANSI">

A message that waits for a key, such as "Press any key to continue" after a welcome screen. Any key continues and returns `true`.

<details>
<summary><strong>Details:</strong> Pause</summary>

```php
Prompty::pause('Press any key to start the order...',
  description: 'The kitchen opens at noon.',
);
```

To continue only on <kbd>Enter</kbd> and ignore every other key, pass `enter_only: TRUE`. After the key, a completed line replaces the message. To erase the message instead, pass `erase: TRUE`.

In [non-interactive mode](#non-interactive-mode), `pause()` returns `true` without reading a key. Inside a [flow](#flows), a pause is a keyed step that stores `true`.

</details>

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
    <td><img src="scripts/assets/widget-pause.svg" alt="Pause: Unicode + ANSI"></td>
    <td><img src="scripts/assets/widget-pause-no-ansi.svg" alt="Pause: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/widget-pause-ascii.svg" alt="Pause: ASCII + ANSI"></td>
    <td><img src="scripts/assets/widget-pause-ascii-no-ansi.svg" alt="Pause: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

### Common arguments

The 5 question widgets, `text`, `select`, `multiselect`, `suggest` and `confirm`, take these arguments. `pause` also takes `description` and `help`. The **Widgets** column lists which take each one:

| Argument                          | Widgets                   | Effect                                            |
|-----------------------------------|---------------------------|---------------------------------------------------|
| `description`                     | Question widgets, `pause` | Draws text under the label.                       |
| `hints`                           | `select`, `multiselect`   | Draws text under the focused option.              |
| `help`                            | Question widgets, `pause` | Draws a usage tip under the input.                |
| [`default`](#default-values)      | Question widgets          | Sets the starting answer.                         |
| [`transform`](#transform-answers) | Question widgets          | Rewrites the answer before the widget returns it. |
| [`required`](#required-answers)   | Question widgets          | Rejects an empty answer.                          |
| [`validate`](#validation)         | Question widgets          | Rejects an answer with a message and asks again.  |

[Answers](#answers) covers `default`, `transform`, `required` and `validate`.

<details>
<summary><a name="descriptions-hints-and-help"></a><strong>Descriptions, hints and help:</strong> text under the label, the options and the input</summary>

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

`select` and `multiselect` also take `hints`, keyed by option. The focused option's hint shows under the list and can span several lines:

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

The help shows only while the widget waits for an answer. The line drawn after an answer or a cancellation leaves it out. A widget that takes a [discovered](#environment-variable-discovery) value draws no help. On `select` and `multiselect`, the focused option's hint stays under that option, and the help follows the whole list:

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

</details>

## Output

Between questions, Prompty prints notes, tables, boxes and lines you style yourself. It also runs tasks that report their result. Each one draws in the same tree, with the same symbols and colors as the widgets.

### Notes

<img src="scripts/assets/widget-note.svg" alt="Notes: Unicode + ANSI">

`note()` prints a message between your questions: an informational note, a success, a warning or an error. The type's symbol takes the place of the bar, and the message is drawn in the type's color.

<details>
<summary><strong>Details:</strong> Notes</summary>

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

The type defaults to `info`. A newline starts another line, and a long line wraps with the bar and indent kept. The continuation rows of a line keep its leading spaces, so an indented list stays together. Each type has a `note_<type>` symbol and a `note_<type>` color that you can [configure](#configuration). A note waits for no answer, so it also prints in [non-interactive mode](#non-interactive-mode).

Inside a [flow](#flows), `->note()` adds a note without a key. It sits in the tree where you declare it, among top-level steps or children, and adds nothing to the results. Follow it with `->when()` to show it only for some answers:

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
  ->multiselect('stations', 'Stations', options: ['grill' => 'Grill', 'pastry' => 'Pastry'])
  ->note(fn(array $r): string => 'Next: ' . (in_array('grill', $r['stations'], TRUE) ? 'light the grill' : 'warm the pastry oven'))
  ->run();
```

A closure that returns anything other than a string throws an `UnexpectedValueException`. A type closure that returns a name other than `info`, `success`, `warning` or `error` throws an `InvalidArgumentException`. A note hidden by `->when()` calls neither closure.

`Prompty::note()` called while the flow runs, such as from a task's action or the `outro` callable, prints straight away.

</details>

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
    <td><img src="scripts/assets/widget-note.svg" alt="Notes: Unicode + ANSI"></td>
    <td><img src="scripts/assets/widget-note-no-ansi.svg" alt="Notes: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/widget-note-ascii.svg" alt="Notes: ASCII + ANSI"></td>
    <td><img src="scripts/assets/widget-note-ascii-no-ansi.svg" alt="Notes: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

### Tables and boxes

`Prompty::table()` prints a summary table and `Prompty::box()` prints a titled panel. Both print straight away and return nothing.

<details>
<summary><strong>Details:</strong> Tables and boxes</summary>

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

Each column is as wide as its widest cell. When the table is wider than the terminal, the widest column shrinks 1 column at a time and its cells wrap. A cell is a string, an integer or a float, and a newline in a cell starts another line. A row with fewer cells than the others gets empty cells. Any other row or cell type throws an `InvalidArgumentException`. A table with no rows and no headers prints nothing.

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

Borders are gray, and header cells, section rows and the box title are bold. Bold, underline and color sequences in a cell or a line stay as you wrote them. In ASCII mode the borders use `+`, `-` and `|`. To draw other borders, override the `box_*` [symbols](#available-options).

</details>

<details>
<summary><a name="style-your-own-lines"></a><strong>Style your own lines:</strong> style and measure the lines you print</summary>

To print lines of your own between widgets, style and measure them with the helpers Prompty uses for its own layout. Each one follows the `ansi` setting and `NO_COLOR`. To line up a column of styled dishes:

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
- `Prompty::strip($text)` removes escape sequences, such as colors, cursor moves and window titles.
- `Prompty::width($text)` returns the columns the widest line of `$text` takes. Escape sequences count as 0, and wide characters such as emoji count as 2.
- `Prompty::terminalWidth()` returns the width Prompty wraps its lines to, as described in [Long lines](#long-lines).

`style()` takes every key of the `colors` [configuration](#available-options) except `reset`, such as `bold`, `dim_italic` or `note_warning`. A `colors` override changes the codes `style()` writes. An unknown name throws an `InvalidArgumentException` that lists the available names.

</details>

### Tasks

<img src="scripts/assets/widget-task.svg" alt="Tasks: Unicode + ANSI">

`task()` runs work between your questions, such as preheating the oven, and reports the result. While the action runs, the label shows a spinner. After the action returns, the label, the `hint` and a result line replace the spinner.

<details>
<summary><strong>Details:</strong> Tasks</summary>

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

An empty `success` or `failure` draws the `done` or `failed` label. When the action returns a list of strings, each string is drawn as a dim detail line under the label.

An exception from the action draws a failure line, and then `task()` rethrows it. The failure line is the exception message, unless you pass `failure`. A `failure` callable receives the exception, so it can reword the message:

```php
Prompty::task('Lighting the grill',
  action: fn(): bool => $grill->light(),
  failure: fn(\Throwable $e): string => 'Grill not lit: ' . $e->getMessage(),
);
```

A `hint` callable isn't called after an exception, because the action returned no value.

The spinner animates in a forked child process, which needs the `pcntl` and `posix` extensions. Without them, it shows 1 still frame. It also shows a still frame while your script buffers output with `ob_start()` or writes to a callable [output target](#output-target).

A task redraws only on a live terminal: interactive, with ANSI on and output going to a terminal. Otherwise, the task prints the label with its final symbol and the result after the action returns. A [streamed](#streamed-output) task prints its label first, because its output prints under the label as it arrives.

Inside a [flow](#flows), `->task()` adds a keyed step that takes `->when()` and `->children()` like any other. The flow stores `true` when the action succeeded and `false` when it failed:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', placeholder: 'pear tart')
  ->task('oven', 'Preheating the oven', action: fn(): bool => $oven->preheat(180))
  ->confirm('send', 'Send order?')
    ->when(fn(array $r): bool => $r['oven'])
  ->run();
```

In a flow, the action receives the answers collected so far, with `null` for a skipped step:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', placeholder: 'pear tart')
  ->task('order', 'Preparing the order',
    action: fn(array $r): bool => $kitchen->prepare($r['dish']),
    success: 'Order ready',
  )
  ->run();
```

Wrap a built-in function such as `time` in a closure. A built-in function that takes no arguments throws an `ArgumentCountError` when the flow passes it the answers.

</details>

<details>
<summary><a name="streamed-output"></a><strong>Streamed output:</strong> draw the action's own output under the task</summary>

Some work prints its own output while it runs, such as a bake that reports each stage. To draw that output under the task in place of a spinner, pass `stream: TRUE`.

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

On a live terminal, the last 5 lines stay on screen under the label, with a count of the earlier lines. A line still being written, such as a progress meter, updates in place:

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

When the action fails or throws, the window expands into every line it wrote, because the cause is usually among them. Without a live terminal, each line is printed once as it arrives.

Each line is drawn dim and indented on the tree's bar, with its colors kept. A long line wraps with its indent and its own leading spaces kept. In the window, it's cut to 1 row with an ellipsis. A line redrawn with carriage returns shows only its last state.

The stream captures output that reaches PHP's output layer:

- `echo` and `print`.
- Child processes run with `passthru()` or `system()`. Their stderr goes straight to the terminal, so add `2>&1` to the command to stream it too.
- Prompty's own output, such as `Prompty::output()`.

Output written straight to a file descriptor reaches the terminal unstyled. That covers `fwrite(STDOUT, ...)` and a process started with `proc_open()` that inherits the terminal.

A streamed task draws on the output target it started on, even when its action calls `Prompty::configure(output: ...)`. Everything the action writes after that call stays in the stream, including Prompty's own output. The new target takes over after the task.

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

</details>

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
    <td><img src="scripts/assets/widget-task.svg" alt="Tasks: Unicode + ANSI"></td>
    <td><img src="scripts/assets/widget-task-no-ansi.svg" alt="Tasks: Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/widget-task-ascii.svg" alt="Tasks: ASCII + ANSI"></td>
    <td><img src="scripts/assets/widget-task-ascii-no-ansi.svg" alt="Tasks: ASCII + No ANSI"></td>
  </tr>
</table>

</details>

## Flows

`Prompty::flow()` starts a step-by-step wizard. You add each step to 1 chain under its own key. `run()` then asks the steps in order.

<details>
<summary><strong>Details:</strong> Flows</summary>

Each widget method takes the step key first, then the same arguments as the [widget](#widgets) on its own:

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
  ->confirm('send', 'Send order?')
  ->run(intro: 'Compose an order', outro: 'Order sent!');
```

The chain has a method for each widget: `->text()`, `->select()`, `->multiselect()`, `->suggest()`, `->confirm()`, `->pause()` and `->task()`. `->note()` and `->section()` add a [note](#notes) and a [heading](#section-headings), and take no key. Each key can appear once in the flow, so a reused key throws an `InvalidArgumentException` where you add it.

`run()` returns the answers keyed by step, or `null` when the user cancels any step. A No on a `->confirm()` step with `cancel_on_no: TRUE` cancels the flow too.

An input stream with nothing left to read counts as a cancellation. A flow run from a pipe, from `/dev/null` or in CI without a terminal returns `null` at the first prompt it can't read. To answer every step from its default instead, use [non-interactive mode](#non-interactive-mode). `interactive: 'auto'` does that only when STDIN is a pipe, a file or `/dev/null`.

`run()` takes the flow's options as named arguments. `intro`, `outro`, `cancelled` and `failed` each take a string or a callable. A callable receives the answers collected so far and returns the message to draw:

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

A `discovered:` value, `PROMPTY_*` variable or non-interactive `default` that fails `required` or `validate` also draws its message in the tree. Other exceptions draw only the `failed` message, such as one thrown by a closure argument. To print the message only when the tree lacks it, check `Prompty::isDrawn()`:

```php
catch (\Throwable $e) {
  if (!Prompty::isDrawn($e)) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
  }

  exit(1);
}
```

`->intro('Compose an order')` sets the intro inside the chain instead. An `intro` passed to `run()` replaces it.

</details>

### Nested flows with conditions

`->children()` opens a scope under the step added before it, and `->end()` closes it. Prompty draws the steps in between as an indented tree under that step, joined by vertical bars. `->when()` gives the step, note or section added before it a condition, which receives the answers collected so far. When the condition returns `false`, the flow skips the step and its children.

<details>
<summary><strong>Details:</strong> Nested flows with conditions</summary>

Indent the chain the way the tree draws: the steps inside `->children()` 1 level under their parent, and each `->when()` under the step it applies to:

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

Every step the flow declares gets an answer. A skipped step answers `null`, and so does every step under it, in the answers each condition receives and in the array `run()` returns. Picking Dessert and then Glazed in the example gives:

```php
['course' => 'dessert', 'method' => NULL, 'rest' => NULL, 'finishes' => ['glazed']]
```

A step the flow hasn't reached yet has no key in the answers, so `null` always means the step was skipped. A later condition can read a skipped step's key without a `??` guard.

</details>

### Steps built from earlier answers

A widget argument can be a closure that receives the answers collected so far. The flow calls it when it reaches the step, so a step's label, options, default or description can come from an earlier answer.

<details>
<summary><strong>Details:</strong> Steps built from earlier answers</summary>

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

A skipped step never calls its closures. A step built this way is numbered, drawn in the tree and filled from its [environment variable](#environment-variable-discovery) like any other step.

Any argument that takes a value can take a closure instead, including `label`, `default`, `options`, `placeholder`, `description`, `help`, `hints`, `scroll`, `required` and `discovered`. Arguments that already take a callable keep their meaning:

- `transform` and `validate` receive the answer, as on the widget.
- A `suggest`'s `options` closure receives the typed text and returns the suggestions.
- A `multiselect`'s `order` closure compares 2 option keys.
- A task's `action` runs the work, and its `hint`, `success` and `failure` closures receive the action's return value.

A [note](#notes) takes a closure for its message and its type in the same way.

</details>

### Step providers

An app that already describes its questions as objects can pass them into the chain with `->add()`. Each object implements `PromptyStepInterface`, which names the step's key, its widget and the widget's arguments, and decides whether the flow asks the step.

<details>
<summary><strong>Details:</strong> Step providers</summary>


`PromptyStepInterface` has 4 methods:

| Method                          | Returns                                                                 |
|---------------------------------|-------------------------------------------------------------------------|
| `key(): string`                 | The step key the answer is stored under.                                |
| `widget(): string`              | `'text'`, `'select'`, `'multiselect'`, `'suggest'` or `'confirm'`.      |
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
      'options' => ['tart' => 'Tart', 'compote' => 'Compote'],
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
      ->confirm('cream', 'Cream on the side?')
    ->end()
  ->run();
```

The flow calls `key()` when you add the step, and the other 3 methods when it reaches the step. A `->when()` after `->add()` replaces the provider's `condition()`. A `widget()` outside the 5 names, or `arguments()` holding a `ctx` key or no string `label`, throws an `UnexpectedValueException` when the flow reaches the step.

</details>

### Numbering and sections

`numbering: TRUE` adds the step number to each label: `(1)` and `(2)` at the top level, `(2.1)` for a child of step 2. To show how many top-level steps are due as well, pass `numbering: 'total'`. To group a long flow's steps under headings, add `->section()` between top-level steps.

<details>
<summary><a name="step-numbering"></a><strong>Step numbering:</strong> show the total, change the format and leave a step unnumbered</summary>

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

Prompty tests each remaining condition before the answers it reads exist. While counting, a condition that raises a warning or throws counts as not due. When the flow reaches the step, Prompty calls the condition again, and any error surfaces there.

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

</details>

<details>
<summary><a name="section-headings"></a><strong>Section headings:</strong> group a long flow's steps under headings</summary>

Add `->section()` between top-level steps. The flow draws its title in bold, with an optional dim description under it.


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

A section's group is the steps and notes up to the next section. The flow draws a heading only when at least 1 of them renders. In a flow with no `intro`, the first heading opens the tree with `┌`. To hide a heading by itself, follow it with `->when()`. The steps under it keep their own conditions.

`->section()` throws an exception in 2 cases:

- Its title is blank. It throws an `InvalidArgumentException`.
- It sits inside a `->children()` scope. It throws a `LogicException`.

</details>

### Step back to an earlier step

In a flow, press <kbd>Ctrl+U</kbd> to go back. The widget you're on disappears, and the previous step opens again with your answer filled in, as you gave it before any `transform`. The previous step is the latest earlier step at the same depth or shallower that asked something: a previous sibling, else the parent. The children of a previous sibling don't count. When no such step asked anything, the key reopens the latest step that did, such as a child of a parent answered from an environment variable.

<details>
<summary><strong>Details:</strong> Step back to an earlier step</summary>

Answers you gave after the reopened step become those steps' defaults, so you only press <kbd>Enter</kbd> to move forward again. A step starts from its declared `default` instead in 2 cases:

- The new answer makes the step's condition false. The flow skips it, and it answers `null`. When a later change shows the step again, it starts from the answer it had before it was skipped.
- A [closure argument](#steps-built-from-earlier-answers) builds a widget the old answer doesn't fit, such as `options` that no longer include it.

Steps answered from a [discovered](#environment-variable-discovery) value or an environment variable asked nothing, so the key skips them. [`task()`](#tasks) and [`pause()`](#pause) steps ask nothing either. A task after the reopened step runs its action again when you move forward, and a task before it keeps its outcome. At a pause, the back key steps back instead of continuing. On the first asked step, and outside a flow, the key does nothing.

To use another key, pass `back_key` to [`Prompty::configure()`](#configuration) or to the flow's `run()`, from `ctrl-a` to `ctrl-z`. `ctrl-c`, `ctrl-h`, `ctrl-i`, `ctrl-j` and `ctrl-m` already mean cancel, backspace, tab and enter, so they throw an `InvalidArgumentException`. To turn the key off, pass `''`:

```php
Prompty::configure(back_key: 'ctrl-b');
```

The flow erases the rows it drew since the reopened step. Rows that scrolled off the top of the terminal stay in the scrollback, so on a very long flow the reopened step draws at the top of the screen.

</details>

## Answers

Each widget takes its answer from the first source that has one: a `discovered:` value, then an environment variable when the widget runs in a flow, then the prompt. In non-interactive mode, the `default` takes the place of the prompt. Whatever its source, the answer then goes through `transform`, `required` and `validate`.

### Where answers come from

A `discovered:` value and an environment variable each skip the prompt. Prompty validates them and the `default` when the widget starts, before it draws, so a mistyped value fails at the widget that reads it.

<details>
<summary><a name="environment-variable-discovery"></a><strong>Environment variable discovery:</strong> fill answers from environment variables</summary>

Inside a flow, each step can take its answer from an environment variable named after the step key, uppercased, with the `PROMPTY_` prefix. A widget called outside a flow reads no variables:

```bash
PROMPTY_DISH='pear tart' PROMPTY_COURSE=main php your-script.php
```

The flow draws `dish` and `course` as completed steps and prompts only for the rest.

To change the prefix for 1 flow, pass `env_prefix`. To change it for every flow, pass it to [`Prompty::configure()`](#configuration):

```php
// Reads KITCHEN_DISH, KITCHEN_COURSE, etc.
$results = Prompty::flow()
  // ...
  ->run(env_prefix: 'KITCHEN_');
```

A multiselect reads its variable as a comma-separated list, so `PROMPTY_EXTRAS=bread,olives` selects both options. The result is deduplicated and follows the widget's [`order`](#multiselect). With the default `'options'`, `PROMPTY_EXTRAS=olives,bread,olives` also gives `['bread', 'olives']`. A trailing comma is ignored.

Every widget also takes a `discovered:` argument for an answer the script already holds, such as a parsed `--extras=bread,olives` flag. A widget given a `discovered:` value skips its prompt, inside a flow or outside one. In a flow, the `discovered:` value wins over the environment variable.

A multiselect reads a `discovered:` string as a comma-separated list too, so a string from `getopt()` and a list give the same answer:

```php
Prompty::multiselect('Extras',
  options: $extras, discovered: 'bread,olives');
Prompty::multiselect('Extras',
  options: $extras, discovered: ['bread', 'olives']);
```

The list form keeps each entry whole, so use it to select an option key that contains a comma.

A confirm matches its value against the `truthy` and `falsy` lists, after trimming and ignoring case. The defaults are `1`, `true` and `yes` for yes, and `0`, `false` and `no` for no, so `YES` and `True` both count as yes. A boolean `discovered:` value is taken as is.

A step key of `dish_name` reads `PROMPTY_DISH_NAME`. A name a shell can export holds only letters, digits and underscores. It doesn't start with a digit. Only a parent process can set a name such as `PROMPTY_DISH-NAME`, as in `env 'PROMPTY_DISH-NAME=x' php your-script.php`. `export` rejects it in bash, zsh and sh. Most `.env` parsers reject it too. `run()` throws an `InvalidArgumentException` for such a step before the first prompt:

```text
Step "dish-name" is looked up as the environment variable "PROMPTY_DISH-NAME", which cannot be exported. A variable name may hold only letters, digits and underscores, and may not start with a digit.
```

Prompty checks the full variable name, so an `env_prefix` that can't be exported fails the same way. With an empty prefix, a key that starts with a digit fails too.

Each key must also be unique across the whole flow, children included. A flow stores every answer in 1 flat array keyed by step, so a reused key would overwrite an earlier answer. The chain rejects a reused key where you add it:

```text
Step "dish" appears more than once in the flow. Each answer is stored under its step key, so a later step would overwrite the earlier answer in the results.
```

</details>

<details>
<summary><a name="default-values"></a><strong>Default values:</strong> the starting answer of each widget</summary>

Every widget takes a `default` that sets its starting state:

| Widget        | `default` type             | Effect                                     |
|---------------|----------------------------|--------------------------------------------|
| `text`        | `string`                   | Pre-fills the editable input buffer.       |
| `select`      | `string` (option key)      | Focuses that option instead of the first.  |
| `multiselect` | `list<int\|string>` (keys) | Pre-checks those options.                  |
| `suggest`     | `string`                   | Pre-fills the editable input buffer.       |
| `confirm`     | `bool`                     | Starts on Yes (`true`) or No (`false`).    |

A `discovered:` value or a `PROMPTY_*` variable wins over `default` and skips the prompt. The exception is a blank value for `text` or `suggest`, which takes the default. In [non-interactive mode](#non-interactive-mode), `default` is the answer when neither is set.

For `select` and `multiselect`, every key in `default` must be a key of `options`. See [Discovered and default values must be valid answers](#discovered-and-default-values-must-be-valid-answers).

</details>

<details>
<summary><a name="non-interactive-mode"></a><strong>Non-interactive mode:</strong> answer every prompt from its default, for CI and scripted runs</summary>

A script run in CI or with a `--no-interaction` flag has nobody to answer its prompts. Pass `interactive: FALSE`, and every widget answers without reading a key:

```php
// For every widget and flow.
$opts = getopt('', ['no-interaction']);
Prompty::configure(interactive: !isset($opts['no-interaction']));

// For 1 flow.
$results = Prompty::flow()
  // ...
  ->run(interactive: FALSE);
```

To prompt in a terminal and take the defaults everywhere else, pass `interactive: 'auto'`. Prompty reads input when STDIN is a terminal. When STDIN is a pipe, a file or `/dev/null`, every widget answers without reading it. Prompty checks STDIN only, so a script run with `> order.log` still prompts:

```php
$results = Prompty::flow()
  // ...
  ->run(interactive: 'auto');
```

`configure()` takes `'auto'` too. It checks STDIN when you call it and stores the result, so `Prompty::config()['interactive']` returns `true` or `false`.

Each widget takes the first answer it finds, in this order:

1. The `discovered:` argument
2. The `PROMPTY_*` variable, inside a flow
3. The `default`

The following table lists the answer each widget gives when its `default` is left empty:

| Widget        | Answer                   |
|---------------|--------------------------|
| `text`        | An empty string, `''`    |
| `select`      | The first option         |
| `multiselect` | An empty selection, `[]` |
| `suggest`     | An empty string, `''`    |
| `confirm`     | Yes, `true`              |

Each answer matches what <kbd>Enter</kbd> accepts in a terminal before any other key, so a flow answers the same in both modes. For `text` and `suggest`, a blank discovered value takes the `default`.

The checks in [Discovered and default values must be valid answers](#discovered-and-default-values-must-be-valid-answers) still run, so an invalid `default` throws an `InvalidArgumentException`.

Each widget still draws its completed lines, so the output logs every answer. To write that log elsewhere, set the [output target](#output-target). The help is left out, and Prompty leaves the terminal settings as they are.

Input is on by default, so a flow without a terminal still cancels at its first prompt.

</details>

<details>
<summary><a name="discovered-and-default-values-must-be-valid-answers"></a><strong>Discovered and default values must be valid answers:</strong> an invalid value throws before the widget draws</summary>

A discovered value must be an answer the widget accepts interactively:

- For `select` and `multiselect`, a key of `options`
- For `confirm`, a value in the `truthy` or `falsy` list
- For any widget with a [`validate`](#validation) callback, an answer the callback accepts

Any other value throws an `InvalidArgumentException` that names the widget, the value and the accepted values:

```text
Discovered value "pudding" for "Course" is not a valid option. Available options: starter, main, dessert.
```

The check covers both the `discovered:` argument and the `PROMPTY_*` variable, with or without a terminal. `text` accepts any value, and an empty one falls back to the [default](#text).

`select` and `multiselect` check `default` against `options` too, and the message names the parameter:

```text
Default value "pudding" for "Course" is not a valid option. Available options: starter, main, dessert.
```

An empty default is always valid. `''` makes `select` focus the first option, and `[]` makes `multiselect` pre-check nothing. Both checks run when the widget starts, before it draws, so a mistyped key in a CI variable or a script fails at the widget that reads it.

</details>

<details>
<summary><a name="a-blank-value-means-no-answer-was-supplied"></a><strong>A blank value means no answer was supplied:</strong> how each widget treats an empty value</summary>

A blank value is empty or holds only whitespace. An exported variable that was never filled gives one, and so does `DISH="$(some-command)"` when the command prints nothing. A widget with an answer that means "nothing supplied" takes that answer, and the other widgets reject a blank value:

| Widget        | A blank value resolves to                                       |
|---------------|-----------------------------------------------------------------|
| `text`        | The [`default`](#text), or `''` without one                     |
| `suggest`     | The [`default`](#text), or `''` without one                     |
| `multiselect` | An empty selection, `[]`                                        |
| `select`      | Rejected - one choice has no answer that means "nothing chosen" |
| `confirm`     | Rejected - yes and no are the only answers                      |

A blank value differs from an unset variable. An unset `PROMPTY_COURSE` opens the prompt. `PROMPTY_COURSE=` fails the same check as any other invalid value, and the message shows the trimmed value:

```text
Discovered value "" for "Course" is not a valid option. Available options: starter, main, dessert.
```

The rule covers both the `discovered:` argument and the `PROMPTY_*` variable.

</details>

### Transform and validate answers

Every widget can rewrite and check its answer before returning it. `transform` runs first, then `required` rejects an empty answer, then `validate` rejects an answer with a message and asks again.

<details>
<summary><a name="transform-answers"></a><strong>Transform answers:</strong> normalize an answer before the widget returns it</summary>

Every widget takes a `transform` callback that rewrites the answer before the widget returns it. Use it to normalize free input, such as a dish name typed in any case:

```php
// Typing '  PEAR tart ' returns 'Pear Tart'.
$dish = Prompty::text('Dish name',
  transform: fn(string $value): string => ucwords(strtolower(trim($value))),
);
```

The callback receives the answer alone, so a built-in function such as `trim(...)` works as a transform. Its return value is the answer: the completed line shows it, and a flow stores it, so a later step's `condition` receives it. A `discovered:` value, a `PROMPTY_*` variable and the `default` answered in [non-interactive mode](#non-interactive-mode) go through `transform` too. Canceling a widget skips the callback.

The callback returns the type its widget answers with:

| Widget        | Receives and returns       | Completed line shows                                                  |
|---------------|----------------------------|-----------------------------------------------------------------------|
| `text`        | `string`                   | The returned text, with control characters removed.                   |
| `select`      | `string` (option key)      | The option's label for a key of `options`, otherwise the string.      |
| `multiselect` | `list<string>` (keys)      | Each entry as for `select`, joined by commas. `None` for no entries.  |
| `suggest`     | `string`                   | The returned text, with control characters removed.                   |
| `confirm`     | `bool`                     | Yes or No.                                                            |

A return value of any other type throws an `UnexpectedValueException` that names the widget:

```text
Transform for "Dish name" returned null. A transform returns a string, the type the widget answers with.
```

</details>

<details>
<summary><a name="required-answers"></a><strong>Required answers:</strong> reject an empty answer</summary>

To reject an empty answer, pass `required` to any widget. `TRUE` shows the `required` label, which reads `Required.` by default. A string shows that message instead:

```php
$guest = Prompty::text('Guest name',
  required: 'Enter a name for the ticket.',
);
$extras = Prompty::multiselect('Extras', options: $extras, required: TRUE);
```

An empty answer is a blank string, including one of only spaces, or a `multiselect` with nothing selected. A `text` or `suggest` answer that takes its `default` isn't empty. `select` and `confirm` always have an answer, so `required` rejects only a `select` whose `transform` returns `''`.

The check runs after `transform` and before `validate`, so with `required` set, `validate` receives only answers that aren't empty. `required` also checks `discovered:` values, `PROMPTY_*` variables and the `default` in non-interactive mode. It throws for an empty one, as `validate` does for a rejected one:

```text
Discovered value "" for "Guest name" is not valid. Enter a name for the ticket.
```

</details>

<details>
<summary><a name="validation"></a><strong>Validation:</strong> reject an answer, show why and ask again</summary>

Every widget takes a `validate` callback that can reject an answer. The callback receives the answer and returns `null` for a valid answer, or an error message:

```php
$dish = Prompty::text('Dish name',
  placeholder: 'pear tart',
  validate: fn(string $dish): ?string => str_contains($dish, ' ')
    ? NULL : 'Name the whole dish, such as "pear tart".',
);
```

When the callback returns a message, the widget stays open and draws the message in red under the input. The message clears when the answer changes. Each <kbd>Enter</kbd> runs the callback again, and the widget completes only on an answer that passes.

The answer has the type the widget returns:

| Widget        | `validate` receives                                                     |
|---------------|-------------------------------------------------------------------------|
| `text`        | The string, including a `default` accepted with <kbd>Enter</kbd>       |
| `select`      | The option key                                                          |
| `multiselect` | The list of option keys                                                 |
| `suggest`     | The focused suggestion, or the string as for `text`                     |
| `confirm`     | `true` or `false`                                                       |

On a widget with a [`transform`](#transform-answers), `validate` receives the transformed answer, so the rule checks what the widget returns.

Inside a flow, the second argument holds the answers collected so far, so a rule can depend on an earlier step. Outside a flow, it's an empty array:

```php
$results = Prompty::flow()
  ->select('course', 'Course', options: $courses)
  ->multiselect('extras', 'Extras', options: $extras,
    validate: fn(array $extras, array $r): ?string =>
      $r['course'] === 'dessert' && in_array('olives', $extras, TRUE)
        ? 'Olives are not served with dessert.' : NULL,
  )
  ->run();
```

An empty message counts as valid, like `null`. Any other return type throws an `UnexpectedValueException`, so a callback written to return a boolean fails at the first answer:

```text
Validator for "Dish name" returned bool. A validator returns NULL for a valid answer or an error message string.
```

A `discovered:` value or a `PROMPTY_*` variable goes through `validate` too. With nobody to ask again, the widget draws the rejected value and the message:

```text
◇  Dish name
│  pear
│  ▲ Name the whole dish, such as "pear tart".
│
```

Then it throws an `InvalidArgumentException`. [`Prompty::isDrawn()`](#other-methods) returns `true` for it, because the message is already on screen:

```text
Discovered value "pear" for "Dish name" is not valid. Name the whole dish, such as "pear tart".
```

In [non-interactive mode](#non-interactive-mode), the `default` that answers a widget goes through `validate` the same way, and the message opens with `Default value`.

The message shows a `multiselect` answer comma-separated and a `confirm` answer as `true` or `false`. The checks against `options` and the `truthy` and `falsy` lists run first, so `validate` receives only answers the widget accepts.

</details>

## Configuration

`Prompty::configure()` sets options for the rest of the process. A flow's `run()` takes the same options as named arguments and merges them over the global ones for that flow. Every option is optional, so pass only what you change.

<details>
<summary><strong>Details:</strong> Configuration</summary>

A per-flow option lasts until the flow returns, whether the flow completes, is canceled or throws. The next flow gets the global settings again.

The following example sets options globally, then for 1 flow:

```php
// Global.
Prompty::configure(
  unicode: FALSE,
  env_prefix: 'KITCHEN_',
  labels: ['yes' => 'Yep', 'no' => 'Nope'],
);

// Per-flow (merges on top).
$results = Prompty::flow()
  // ...
  ->run(
    env_prefix: 'ORDER_',
    truthy: ['1', 'true', 'yes', 'on'],
    falsy: ['0', 'false', 'no', 'off'],
  );
```

</details>

### Available options

The following table lists every option:

| Parameter         | Type                    | Description                                                                   |
|-------------------|-------------------------|-------------------------------------------------------------------------------|
| `unicode`         | `bool`                  | Forces Unicode or ASCII symbols. Detected from the locale by default.         |
| `ansi`            | `bool`                  | Forces ANSI colors on or off. On unless `NO_COLOR` or `TERM=dumb` is set.     |
| `env_prefix`      | `string`                | Prefix for environment variable discovery. Default `PROMPTY_`.                |
| `labels`          | `array<string, string>` | UI labels. The keys follow this table.                                        |
| `truthy`          | `list<string>`          | Values a confirm reads as yes. Default `1`, `true`, `yes`.                    |
| `falsy`           | `list<string>`          | Values a confirm reads as no. Default `0`, `false`, `no`.                     |
| `interactive`     | `bool\|string`          | If false, every widget answers without reading input. If `'auto'`, widgets read input only when STDIN is a terminal. Default `true`. |
| `scroll`          | `int`                   | Options select, multiselect and suggest show at once. Default `0` shows all.   |
| `width`           | `int`                   | Columns that lines wrap to. Default `0` detects the terminal width.            |
| `legend`          | `bool`                  | If true, each widget draws the keys it accepts. Default `false`.              |
| `back_key`        | `string`                | Key that steps back in a flow, `ctrl-a` to `ctrl-z` except `ctrl-c`, `ctrl-h`, `ctrl-i`, `ctrl-j` and `ctrl-m`. Default `ctrl-u`; `''` turns it off. |
| `symbols_unicode` | `array<string, string>` | Unicode symbol overrides.                                                     |
| `symbols_ascii`   | `array<string, string>` | ASCII symbol overrides.                                                       |
| `colors`          | `array<string, string>` | ANSI color escape overrides.                                                  |
| `spacing`         | `array<string, string>` | Indentation strings.                                                          |
| `output`          | `resource\|callable`    | Where Prompty writes: a writable stream or a callable. Default `echo`.        |

A build can [leave out modules](#modules). It still accepts the options of the modules it leaves out, and they have no effect: `legend` without the `legend` module, `back_key` without `step-back` and `scroll` without `select`. The `numbering` option of a flow's `->run()` has no effect without `flow-tree`.

These options each have a section of their own: [`interactive`](#non-interactive-mode), [`scroll`](#long-option-lists), [`width`](#long-lines), [`legend`](#key-legend), [`back_key`](#step-back-to-an-earlier-step) and [`output`](#output-target).

<details>
<summary><strong>Option keys:</strong> the keys of labels, symbols, colors and spacing</summary>

The map-valued options take these keys:

- `symbols_unicode`, `symbols_ascii`: `bar`, `completed`, `active`, `intro`, `outro`, `section`, `pointer`, `radio_on`, `radio_off`, `check_on`, `check_off`, `hint_arrow`, `error`, `scroll_up`, `scroll_down`, `success`, `spinner`, `ellipsis`, `box_top_left`, `box_top_right`, `box_bottom_left`, `box_bottom_right`, `box_horizontal`, `box_vertical`, `box_cross`, `box_top_tee`, `box_bottom_tee`, `box_left_tee`, `box_right_tee`, `legend_vertical`, `legend_horizontal`, `legend_separator`, `note_info`, `note_success`, `note_warning`, `note_error`. Each character of `spinner` is 1 frame.
- `colors`: `reset`, `dim`, `dim_italic`, `cyan`, `green`, `red`, `gray`, `bold`, `white`, `yellow`, `blue`, `italic`, `underline`, `note_info`, `note_success`, `note_warning`, `note_error`, `input_default`, `input_cursor`
- `spacing`: `indent`, `hint_indent`, `hint_cont`
- `labels`: `yes`, `no`, `cancelled`, `none`, `separator`, `more`, `required`, `done`, `failed`, `line`, `lines`, `step_total`, `legend_move`, `legend_toggle`, `legend_enter`, `legend_space`, `legend_type`, `legend_yes_no`, `legend_any_key`, `legend_continue`, `legend_back`

</details>

<details>
<summary><a name="unknown-keys-are-rejected"></a><strong>Unknown keys are rejected:</strong> a misspelled key throws at the call</summary>

The map-valued options accept only the keys in the preceding list, which `Prompty::config()` also returns. An unknown key throws an `InvalidArgumentException` that lists the valid keys, so a misspelling fails at the call:

```text
Configuration key "bogus" for "labels" is not valid. Available keys: yes, no, cancelled, none, separator, more, required, done, failed, line, lines, step_total, legend_move, legend_toggle, legend_enter, legend_space, legend_type, legend_yes_no, legend_any_key, legend_continue, legend_back.
```

`truthy` and `falsy` must each hold at least 1 value, and neither accepts a blank value. Values match after trimming, so a blank entry would accept the empty value that `confirm` otherwise rejects.

`configure()` validates every argument before it applies any, so a rejected call changes nothing:

```php
// Throws, and neither the labels nor the prefix are changed.
Prompty::configure(
  labels: ['yes' => 'Yep'],
  env_prefix: 'KITCHEN_',
  truthy: [],
);
```

An empty `env_prefix` makes discovery read the uppercased step key alone. A step named `path`, `home` or `user` then reads `PATH`, `HOME` or `USER`, so keep a prefix unless you mean that.

</details>

<details>
<summary><a name="output-target"></a><strong>Output target:</strong> send the output to a stream or a callable</summary>

Prompty writes with `echo` by default. To send its output to your own writer, pass `output` a writable stream or a callable. The callable receives each chunk as a string:

```php
// A stream.
Prompty::configure(output: STDERR);

// A callable.
$buffer = '';
Prompty::configure(output: function (string $chunk) use (&$buffer): void {
  $buffer .= $chunk;
});
```

The target receives everything Prompty writes: widget frames, redraws, the cursor show and hide sequences, `intro()`, `outro()`, `table()`, `box()` and `output()`. A redraw moves the cursor up with escape sequences, so an interactive widget draws correctly only when those bytes reach the terminal.

A filename, a closed stream and a read-only stream each throw an `InvalidArgumentException`. To write to standard output again, pass `STDOUT`.

</details>

### Display

Prompty detects Unicode support, ANSI colors and the terminal width from the environment, and you can force each one. A long option list can scroll, and a legend can list the keys each widget accepts. `unicode` and `ansi` combine into 4 display modes. The following table shows a flat flow in each mode:

<table align="center">
  <tr>
    <td></td>
    <td align="center"><strong>ANSI</strong></td>
    <td align="center"><strong>No ANSI</strong></td>
  </tr>
  <tr>
    <td align="right"><strong>Unicode</strong></td>
    <td><img src="scripts/assets/flow.svg" width="100%" alt="Unicode + ANSI"></td>
    <td><img src="scripts/assets/flow-no-ansi.svg" width="100%" alt="Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/flow-ascii.svg" width="100%" alt="ASCII + ANSI"></td>
    <td><img src="scripts/assets/flow-ascii-no-ansi.svg" width="100%" alt="ASCII + No ANSI"></td>
  </tr>
</table>

<details>
<summary><a name="unicode-and-ascii"></a><a name="ansi-colors"></a><strong>Unicode, ASCII and ANSI colors:</strong> how each is detected, and how to force it</summary>

Prompty detects Unicode support from the locale in `LANG`, `LC_ALL` or `LC_CTYPE`. A UTF-8 locale gets symbols such as `◆`, `◇`, `│` and `●`. Any other locale gets their ASCII forms: `+`, `o`, `|` and `(*)`.

Prompty uses ANSI colors unless the [`NO_COLOR`](https://no-color.org/) environment variable is set to a non-empty value or `TERM` is `dumb`.

To force either mode for every widget and flow:

```php
Prompty::configure(unicode: FALSE); // Always ASCII
Prompty::configure(unicode: TRUE);  // Always Unicode
Prompty::configure(ansi: FALSE); // Suppress all color codes
Prompty::configure(ansi: TRUE);  // Force ANSI colors
```

To force either for 1 flow:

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
    <td><img src="scripts/assets/flow-nested.svg" width="100%" alt="Nested Unicode + ANSI"></td>
    <td><img src="scripts/assets/flow-nested-no-ansi.svg" width="100%" alt="Nested Unicode + No ANSI"></td>
  </tr>
  <tr>
    <td align="right"><strong>ASCII</strong></td>
    <td><img src="scripts/assets/flow-nested-ascii.svg" width="100%" alt="Nested ASCII + ANSI"></td>
    <td><img src="scripts/assets/flow-nested-ascii-no-ansi.svg" width="100%" alt="Nested ASCII + No ANSI"></td>
  </tr>
</table>

</details>

<details>
<summary><a name="long-option-lists"></a><strong>Long option lists:</strong> show a long list a few options at a time</summary>

`select`, `multiselect` and `suggest` draw every option by default. For a long list, pass `scroll` with the number of options to show at once:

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

The window opens with the focused option in view. Moving the focus past the top or bottom row shifts the window by 1 option. The rows above and below the window count the options hidden on each side:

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

In `suggest`, the window holds the matches for the typed text. It opens at the top of the matches each time the typed text changes.

A `scroll` of `0`, or one at or above the number of options, draws every option. A negative `scroll` throws an `InvalidArgumentException` before the widget draws anything:

```text
Scroll size -1 for "Menu" is not valid. Use 0 to show every option, or the number of options to show at once.
```

To set the size for every `select`, `multiselect` and `suggest`, pass `scroll` to [`Prompty::configure()`](#configuration). To set it for 1 flow, pass it to the flow's `run()`. A widget's own `scroll` takes precedence over both:

```php
Prompty::configure(scroll: 10);
```

</details>

<details>
<summary><a name="long-lines"></a><strong>Long lines:</strong> how lines wider than the terminal wrap</summary>

Prompty wraps every line that's wider than the terminal. Labels, descriptions, options, hints, help, errors and answers break between words, and each continuation row starts with the same bar and indent as its first row. In labels, notes, descriptions, hints, help and task lines, a line that starts with spaces keeps them on its continuation rows too. A word wider than the row breaks at the row's edge:

```text
◆  Extras
│  Sourdough bread, warm, cut at the table, Marinated olives, served in oil,
│  Herbs picked the same morning
│
```

Prompty measures the terminal width at most once a second, so frames draw at the new width within 1 second of a resize. It reads a positive `COLUMNS` environment variable first, then the width `stty size` reports when standard input is a terminal, and falls back to 80 columns. Wide characters such as emoji count as 2 columns.

To wrap at a fixed width, pass `width` to [`Prompty::configure()`](#configuration). To set it for 1 flow, pass it to the flow's `run()`. A `width` of `0` detects the terminal width again, and a negative `width` throws an `InvalidArgumentException`:

```php
Prompty::configure(width: 100);
```

Lines you print with `Prompty::output()` keep your layout, so Prompty doesn't wrap them. To fit them to the terminal yourself, measure them with [`Prompty::width()` and `Prompty::terminalWidth()`](#style-your-own-lines).

</details>

<details>
<summary><a name="key-legend"></a><strong>Key legend:</strong> list the keys each widget accepts under it</summary>

To show the keys each widget accepts, pass `legend: TRUE` to [`Prompty::configure()`](#configuration). To show them for 1 flow, pass it to the flow's `run()`. Each widget then draws a dim legend after its `help`, so `help` can hold tips about the answer itself:

```text
◇  Extras
│
│❯ ◻ Bread
│  ◻ Olives
│  ◻ Herbs
│
│  ↑↓ move · space toggle · enter confirm
│
```

Each widget type lists its own keys:

| Widget        | Legend                                     |
|---------------|--------------------------------------------|
| `text`        | `enter confirm`                            |
| `select`      | `↑↓ move · enter confirm`                  |
| `multiselect` | `↑↓ move · space toggle · enter confirm`   |
| `suggest`     | `type to filter · ↑↓ move · enter confirm` |
| `confirm`     | `←→ toggle · y/n choose · enter confirm`   |
| `pause`       | `any key continue`                         |
| `pause` with `enter_only: TRUE` | `enter continue`         |

In ASCII mode, the arrows read `up/down` and `left/right`, and a `-` separates the keys. Like the help, the legend shows only while the widget waits for an answer.

In a flow, a step that can [step back](#step-back-to-an-earlier-step) adds the back key at the end, such as `↑↓ move · enter confirm · ctrl+u back`. The first asked step leaves it out.

To reword the legend, override its `legend_*` [labels](#available-options). The arrows come from the `legend_vertical` and `legend_horizontal` symbols, and the separator from `legend_separator`. A label set to `''` removes its key from the legend:

```php
Prompty::configure(legend: TRUE, labels: [
  'legend_enter' => 'enter to send',
  'legend_type' => '',
]);
```

</details>

### Other methods

Besides the 5 widgets, `flow()` and `configure()`, the class has these methods:

| Method                       | Returns  | Description                                                     |
|------------------------------|----------|-----------------------------------------------------------------|
| `Prompty::results()`         | `array`  | The answers collected by the last flow.                         |
| `Prompty::config()`          | `array`  | The resolved configuration, including detected values.          |
| `Prompty::version()`         | `string` | The release version, or `development` when running from source. |
| `Prompty::has($module)`      | `bool`   | Whether this build holds a [module](#modules). False for an unknown name. |
| `Prompty::isDrawn($e)`       | `bool`   | Whether Prompty drew the failure before throwing the exception. |
| `Prompty::intro($message)`   | `void`   | Prints an intro banner outside `flow()`.                        |
| `Prompty::outro($message)`   | `void`   | Prints an outro banner outside `flow()`.                        |
| `Prompty::output($lines)`    | `int`    | Prints an array of lines, 1 per line. Returns the count.        |
| `Prompty::style($text, ...)` | `string` | Styles each line of the text with the named colors.             |
| `Prompty::strip($text)`      | `string` | Removes ANSI escape sequences from the text.                    |
| `Prompty::width($text)`      | `int`    | Display width of the widest line of the text.                   |
| `Prompty::terminalWidth()`   | `int`    | The terminal width Prompty wraps its lines to.                  |
| `Prompty::table($rows)`      | `void`   | Prints a [table](#tables-and-boxes), with optional `headers`.   |
| `Prompty::box($content)`     | `void`   | Prints a [box](#tables-and-boxes), with an optional `title`.    |

<details>
<summary><strong>Details:</strong> Other methods</summary>

The following example reads the answers 2 ways and prints a banner:

```php
// run() returns the collected answers.
$results = Prompty::flow()
  // ...
  ->run();

// Or read them later.
$results = Prompty::results();

// Print a banner yourself, such as from an outro callable that draws its
// own output.
Prompty::outro('Order sent to the kitchen!');
```

</details>

## Ship and test a script

Prompty comes with 3 tools for the script that uses it:

- `embed.php` writes the class into your script, so the script ships as 1 file.
- `starter.php` is a template to copy for a new script.
- `PromptyTestTrait` drives the widgets from PHPUnit.

### Embedding

[`embed.php`](embed.php) minifies `Prompty.php` and writes it into your script, so the script ships as 1 file with no `require_once`. Minifying strips every comment except the [bundle line](#bundle-line) and the license header, drops the static analysis tags from that header, drops blank lines and puts the class body on 1 line. It also drops the interfaces that describe Prompty's own classes, such as `PromptyTasksInterface`, so use `Prompty` and `PromptyFlow` as types in a script that embeds the class. `PromptyStepInterface` stays, because your steps implement it. A script that calls only some of Prompty's features can embed only the [modules](#modules) it needs.

Download `embed.php` with `Prompty.php` from the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest) assets.

<details>
<summary><a name="setup"></a><strong>Setup:</strong> put the embed markers in your script</summary>

In your script, put `// @embed-start` and `// @embed-end` markers around the `require_once` line and the `use` import, above the first line that calls Prompty:

```php
<?php

declare(strict_types=1);

// phpcs:disable
// @embed-start
require_once __DIR__ . '/Prompty.php';
use AlexSkrypnyk\Prompty\Prompty;
// @embed-end
// phpcs:enable

$dish = Prompty::text('Dish name');
```

Keep the `use` import inside the markers. The embedded class has no namespace, so an import left outside them collides with the class name and the embedded script fails to compile.

</details>

<details>
<summary><a name="run-the-embedder"></a><strong>Run the embedder:</strong> embed in place or into a separate file</summary>

To embed in place, run `embed.php` on your script:

```bash
php embed.php my-script.php
```

To write the result to a separate file and leave your script unchanged, add an output path:

```bash
php embed.php my-script.php dist/my-script.php
```

Before it embeds, `embed.php` writes the code it inserts between the markers to `Prompty.min.payload` beside the output script. With `--compact`, the file is `Prompty.compact.payload`. Open the file to read the code your script will carry. Each release ships the [payload of every edition](#download-from-releases), so you can compare the 2 hashes. The release's filenames include the edition, as in `Prompty.slim.min.payload`. To skip writing the file, pass `--no-payload-file`.

After embedding, `embed.php` prints the embedded modules and the size of each file involved:

```text
Sizes:
  Target script before    1,799 bytes     50 lines  my-script.php
  Prompty source        216,660 bytes  6,439 lines  /path/to/Prompty.php
  Prompty embeddable    105,488 bytes     22 lines  Prompty.min.payload (48.7% of the source)
  Target script after   107,278 bytes     68 lines  my-script.php (+105,479 bytes)
```

To silence coding-standard warnings on the minified code, wrap the markers in `// phpcs:disable` and `// phpcs:enable`.

[`starter.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/starter.php) has the markers in place. [`playground/05-flows-embed.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/playground/05-flows-embed.php) is a demo the embedder is tested against, and [`CONTRIBUTING.md`](CONTRIBUTING.md#the-embedded-demos) shows how to build and compare its embedded copy.

</details>

<details>
<summary><a name="modules"></a><strong>Modules:</strong> embed only the features your script calls</summary>

Prompty is made of modules, and a first embed takes all of them. To make the embedded code smaller, pick an edition, which is a named set of modules:

| Edition  | Modules                                                                 | Size    | With `--compact` |
|----------|-------------------------------------------------------------------------|---------|------------------|
| `full`   | Every module                                                            | 119 KB  | 83 KB            |
| `slim`   | `base`, `input`, `text`, `select`, `multiselect`, `confirm`, `flow`     | 78 KB   | 55 KB            |
| `output` | `base`, `tasks`, `table-box`                                            | 55 KB   | 38 KB            |

For example, [`starter.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/starter.php) runs on `slim`:

```bash
php embed.php --edition=slim my-script.php
```

A flow in `slim` runs its steps in 1 level. To nest or number steps, or to add sections, notes or step providers to a flow, add the `flow-tree` module:

```bash
php embed.php --edition=slim --with=flow-tree my-script.php
```

Add modules to the set with `--with`, and leave modules out of it with `--without`. Both take a list separated by commas:

```bash
php embed.php --edition=slim --with=tasks,legend my-script.php
php embed.php --without=table-box my-script.php
```

The following table lists the modules:

| Module        | What it adds                                                  | Modules it needs  |
|---------------|---------------------------------------------------------------|-------------------|
| `base`        | Configuration, notes, banners and the text methods            | None              |
| `input`       | Key reading, and the checks on an answer                      | None              |
| `text`        | [`text`](#text)                                               | `input`           |
| `select`      | [`select`](#select)                                           | `input`           |
| `multiselect` | [`multiselect`](#multiselect)                                 | `input`, `select` |
| `suggest`     | [`suggest`](#suggest)                                         | `input`, `select` |
| `confirm`     | [`confirm`](#confirm)                                         | `input`           |
| `pause`       | [`pause`](#pause)                                             | `input`           |
| `legend`      | The [key legend](#key-legend)                                 | None              |
| `flow`        | [`flow`](#flows), and the step method of each widget in the build | `input`       |
| `flow-tree`   | [Nested steps](#nested-flows-with-conditions), [numbering, sections](#numbering-and-sections), notes and [step providers](#step-providers) in a flow | `flow` |
| `step-back`   | [Stepping back](#step-back-to-an-earlier-step) in a flow      | `flow`            |
| `tasks`       | [`task`](#tasks)                                              | None              |
| `table-box`   | [`table` and `box`](#tables-and-boxes)                        | None              |

`base` is in every build. `embed.php` adds no other module by itself: when a module needs one that the set leaves out, `embed.php` names it and writes nothing.

A call to a method the build leaves out throws a `BadMethodCallException` that names the module:

```text
Prompty::task() is in the "tasks" module, which this build leaves out. To add it, embed again with --with=tasks and any module it needs, or use the full Prompty.php.
```

To check for a module first, call `Prompty::has('tasks')`. `Prompty::MODULES` lists every module in the build.

</details>

<details>
<summary><a name="options"></a><strong>Options:</strong> every embed.php option</summary>

`embed.php` takes these options:

| Option            | Description                                                                             |
|-------------------|-----------------------------------------------------------------------------------------|
| `--source <path>` | Sets the class file to embed. Defaults to `Prompty.php` beside `embed.php`.             |
| `--edition=<name>` | Embeds a named set of [modules](#modules): `full`, `slim` or `output`.                 |
| `--with=<list>`   | Adds modules to the set.                                                                |
| `--without=<list>` | Leaves modules out of the set.                                                         |
| `--compact`       | Strips optional whitespace, shortens internal names and renames local variables and parameters. |
| `--stdout`        | Writes the processed class as a standalone PHP file instead of embedding it.            |
| `--payload`       | Writes only the code that embedding puts between the markers.                           |
| `--check`         | Checks an embedded script. See [Verify an embedded script](#verify-an-embedded-script). |
| `--sums <path>`   | With `--check`, sets the `SHA256SUMS` file of the release that the start marker names.  |
| `--no-killswitch` | Skips adding the kill switch block on the first embed, and the verification run.        |
| `--no-verify`     | Skips the verification run but still adds the kill switch block.                        |
| `--no-payload-file` | Skips writing the embedded code to a `.payload` file beside the output script.        |

For example:

```bash
php embed.php --compact my-script.php
php embed.php --source /path/to/Prompty.php my-script.php
php embed.php --stdout Prompty.min.php
```

With `--stdout` or `--payload`, `embed.php` takes an output file path in place of a target script. The release workflow uses `--stdout` to build the minified and compact copies of each edition, and `--payload` to build the `.payload` assets.

Pass at most 1 of `--stdout`, `--payload` and `--check`. `--sums` works only with `--check`, and `--no-payload-file` only when embedding into a script. `--edition`, `--with` and `--without` work with every mode except `--check`, which reads the modules from the marker. `embed.php` exits with an error when the options break 1 of these rules, or when it can't write an output file.

</details>

<details>
<summary><a name="re-embedding"></a><strong>Re-embedding:</strong> update an embedded script to a newer Prompty</summary>

To update an embedded script to a newer Prompty, replace `Prompty.php` and `embed.php` with the files from the new release, then run `embed.php` again. The marker records the embedder's hash, so a check against the release fails for a script embedded by an older `embed.php`. `embed.php` replaces the code between the markers and leaves everything outside them as it is, so it adds no [kill switch](#kill-switch):

```bash
php embed.php my-script.php
```

Re-embedding keeps the modules that the start marker lists. To change them, pass `--edition`, `--with` or `--without` again. A marker with no list, as older versions of `embed.php` wrote it, counts as `full`.

A new release can move code from 1 module into a new one that your marker doesn't list. `embed.php` then names the new module and writes nothing. Pass `--with=<module>` to keep the code, or `--without=<module>` to leave it out.

If the new `Prompty.php` is in another directory, point `--source` at it:

```bash
php embed.php --source /path/to/new/Prompty.php my-script.php
```

</details>

<details>
<summary><a name="kill-switch"></a><strong>Kill switch:</strong> the block that stops the script under tests</summary>

On the first embed, `embed.php` looks for `if (!getenv('SHOULD_PROCEED'))` in your script. If the line is missing, `embed.php` adds this block after the embed region and prints a line saying so:

```php
// Kill switch - stop here when running under tests.
// In production, set SHOULD_PROCEED=1 to continue past this point.
if (!getenv('SHOULD_PROCEED')) {
  return;
}
```

The added block sits before your prompts, so the script asks nothing and does nothing unless `SHOULD_PROCEED` is set. For tests that answer the prompts and stop before the real work, write the kill switch yourself after the flow, as [`starter.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/starter.php) does.

To skip adding the block on the first embed, pass `--no-killswitch`:

```bash
php embed.php --no-killswitch my-script.php
```

</details>

<details>
<summary><a name="verification-run"></a><strong>Verification run:</strong> how embed.php checks the file it wrote</summary>

After writing the file, `embed.php` checks it with `php -l` and then runs it to confirm the embedded class works. In a terminal, you answer any prompts that come before the kill switch. Without a terminal, `embed.php` pipes in a few newlines and discards the output.

The run happens only when the file has a kill switch, which stops the run before the real work unless `SHOULD_PROCEED` is set. The run inherits your environment, so with `SHOULD_PROCEED` set, unset it or pass `--no-verify`. `--no-killswitch` skips the run too, even when the script has its own kill switch.

The kill switch stops only the code after it. A [task](#tasks) that comes before it, such as a task step in the flow, still runs its action during the run. Pass `--no-verify` when such a task changes anything outside the script.

To add the kill switch but skip the run, pass `--no-verify`. Use it in build steps, CI jobs and scripts that regenerate an embedded file:

```bash
php embed.php --no-verify my-script.php
```

</details>

<details>
<summary><a name="verify-an-embedded-script"></a><strong>Verify an embedded script:</strong> check embedded code against its marker or a release</summary>

Embedded code sits on 1 line that's too long to review in a diff, so `embed.php` records what it embedded and can check it later. Embedding writes 6 attributes into the start marker line:

```php
// @embed-start class=Prompty version=2.0.0 mode=min modules=base,tasks,table-box sha256=f9a6c847...d278f embedder=46232669...8a747
```

| Attribute  | Value                                                                                                 |
|------------|-------------------------------------------------------------------------------------------------------|
| `class`    | The name of the embedded class.                                                                       |
| `version`  | The class's `VERSION` constant: a release tag, `development` for an unreleased copy, or `unknown` when the class has none. |
| `mode`     | `min`, or `compact` for an embed made with `--compact`.                                               |
| `modules`  | The embedded [modules](#modules), separated by commas.                                                |
| `sha256`   | The SHA-256 of the code between the start marker line and the end marker line.                       |
| `embedder` | The SHA-256 of the `embed.php` that did the embedding.                                                |

Re-embedding rewrites the whole line. The same `Prompty.php`, `embed.php`, mode and modules always produce the same code, so `--check` can build the code again and compare it.

To check that the embedded code still matches its marker:

```bash
php embed.php --check my-script.php
```

To also check the code against a release, download `embed.php`, `Prompty.php` and `SHA256SUMS` from the release the marker names into 1 directory. `--check` trusts `SHA256SUMS` as given, so verify its signature first, as in [Verifying a download](#verifying-a-download). Then run the downloaded `embed.php`:

```bash
php embed.php --check my-script.php --sums SHA256SUMS
```

`--check` compares `embed.php` and `Prompty.php` with `SHA256SUMS`. When both match, it builds the code again from the mode and the modules in the marker, and compares it with the embedded code byte by byte. A rebuild works for any set of modules. If `Prompty.php` is in another directory, point `--source` at it.

`--check` prints `OK` or `FAIL` for each comparison, and exits with `1` when any comparison fails. Without `--sums`, it also prints `NOT VERIFIED AGAINST A RELEASE`. It reads Windows line endings as Unix ones.

After every embed into a script, `embed.php` prints 3 snippets for the script's repository. It fills in the script's path and the repository's GitHub remote, and lists any placeholder it couldn't fill. The `--stdout`, `--payload` and `--check` modes print no snippets. For `my-script.php` outside a git repository, the snippets look like this.

A README section that shows your users how to verify the script:

````markdown
## Verifying my-script.php

`my-script.php` runs on your machine with your permissions, so check that the file you downloaded is the one this repository built. Each release includes a build attestation for `my-script.php`. GitHub Actions signs it and ties it to the commit and workflow run that built the file.

To verify the file with the [GitHub CLI](https://cli.github.com):

```bash
curl -fsSL https://github.com/<owner>/<repo>/releases/latest/download/my-script.php -o my-script.php
gh attestation verify my-script.php --repo <owner>/<repo>
php my-script.php
```

`gh attestation verify` fails when the file changed after the build or came from another repository's workflows.

To verify the file without the GitHub CLI, compare it with the checksum attached to the release:

```bash
curl -fsSL https://github.com/<owner>/<repo>/releases/latest/download/my-script.php -o my-script.php
curl -fsSL https://github.com/<owner>/<repo>/releases/latest/download/my-script.php.sha256 -o my-script.php.sha256
sha256sum -c my-script.php.sha256    # macOS: shasum -a 256 -c my-script.php.sha256
```

When you download `my-script.php` from a host other than GitHub, tampering with that host alone fails the check, because the checksum comes from GitHub. Both checks trust this repository: anyone who controls it can rebuild the attestation and the checksum along with the file.

### The embedded Prompty library

`my-script.php` embeds [Prompty](https://github.com/AlexSkrypnyk/prompty) as minified code that's too long to review in a diff. On every pull request, CI rebuilds that code from the signed Prompty release named in its `// @embed-start` marker and compares them. The check fails when 1 byte differs.
````

A workflow, `.github/workflows/publish-my-script.yml`, that attaches the script, its checksum and a build attestation to each release:

```yaml
name: Publish my-script.php

on:
  release:
    types:
      - published

permissions:
  contents: read

jobs:
  publish:
    name: Publish my-script.php
    runs-on: ubuntu-latest

    permissions:
      contents: write     # Upload to the release.
      id-token: write     # Sign the attestation.
      attestations: write # Record the attestation.

    steps:
      - name: Checkout code
        uses: actions/checkout@v7 # Pin to a commit SHA.
        with:
          persist-credentials: false

      # Hash the file exactly as users download it. If a build step changes
      # it after checkout, run that step first and copy its output instead.
      - name: Checksum my-script.php
        run: |
          mkdir -p .publish
          cp my-script.php .publish/my-script.php
          cd .publish
          sha256sum my-script.php > my-script.php.sha256

      - name: Attest my-script.php
        uses: actions/attest-build-provenance@v4 # Pin to a commit SHA.
        with:
          subject-path: .publish/my-script.php

      - name: Upload my-script.php to the release
        env:
          GH_TOKEN: ${{ github.token }}
          TAG: ${{ github.event.release.tag_name }}
        run: gh release upload "${TAG}" .publish/my-script.php .publish/my-script.php.sha256 --clobber
```

A job for the workflow that tests your pull requests. It downloads the Prompty release named in the marker, verifies it, checks the script against it and confirms that a changed copy fails:

```yaml
  check-embedded-prompty:
    name: Check embedded Prompty
    runs-on: ubuntu-latest

    permissions:
      contents: read

    steps:
      - name: Checkout code
        uses: actions/checkout@v7 # Pin to a commit SHA.
        with:
          persist-credentials: false

      - name: Setup PHP
        uses: shivammathur/setup-php@v2 # Pin to a commit SHA.
        with:
          php-version: '8.3'

      - name: Download the Prompty release named in the marker
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          version="$(sed -n 's/.*@embed-start.* version=\([^ ]*\).*/\1/p' my-script.php)"
          gh release download "${version}" --repo AlexSkrypnyk/prompty --dir .prompty --pattern embed.php --pattern Prompty.php --pattern SHA256SUMS --pattern SHA256SUMS.asc

      - name: Verify the Prompty release
        env:
          GH_TOKEN: ${{ github.token }}
        run: |
          gh attestation verify .prompty/embed.php --repo AlexSkrypnyk/prompty
          gh attestation verify .prompty/Prompty.php --repo AlexSkrypnyk/prompty
          gpg --batch --keyserver hkps://keys.openpgp.org --recv-keys 755E824E80F849135F5F4043E71EDB25C4F6D89D
          gpg --batch --status-fd 1 --verify .prompty/SHA256SUMS.asc .prompty/SHA256SUMS | grep -q '^\[GNUPG:\] VALIDSIG 755E824E80F849135F5F4043E71EDB25C4F6D89D '
          cd .prompty
          sha256sum --ignore-missing -c SHA256SUMS

      - name: Check the embedded code
        run: php .prompty/embed.php --check my-script.php --sums .prompty/SHA256SUMS

      # Proves the check above fails on a changed copy, so it can't pass
      # without checking anything.
      - name: Check that a changed copy fails
        run: |
          cp my-script.php .prompty/changed.php
          sed -i '/@embed-start/{n;s/^/ /;}' .prompty/changed.php
          ! php .prompty/embed.php --check .prompty/changed.php --sums .prompty/SHA256SUMS
```

The job passes only for a script embedded from a release. Re-embed from the release you want to pin, and commit the new marker line with it. Copy this job again when you re-embed from 2.0 or later: earlier versions of it don't download `Prompty.php`, which the check needs.

</details>

<details>
<summary><a name="for-ai-agents"></a><strong>For AI agents:</strong> commands to embed and update</summary>

<details>
<summary>Embed into starter script</summary>

```bash
BASE=https://github.com/AlexSkrypnyk/prompty/releases/latest/download

# Download Prompty.php, embed.php, and the starter template.
curl -LO $BASE/Prompty.php
curl -LO $BASE/embed.php
curl -LO $BASE/starter.php

# Rename the starter to your script name.
mv starter.php my-script.php

# Embed the minified class into the script. The starter runs on the slim
# edition.
php embed.php --edition=slim my-script.php
```

</details>

<details>
<summary>Embed into custom script</summary>

```bash
BASE=https://github.com/AlexSkrypnyk/prompty/releases/latest/download

# Download Prompty.php and embed.php.
curl -LO $BASE/Prompty.php
curl -LO $BASE/embed.php

# Add markers in your script around the require_once line and the import.
# Both must sit inside the markers - the embedded class has no namespace,
# so an import left outside them collides with it:
#
#   // phpcs:disable
#   // @embed-start
#   require_once __DIR__ . '/Prompty.php';
#   use AlexSkrypnyk\Prompty\Prompty;
#   // @embed-end
#   // phpcs:enable

# Embed the minified class into the script. To embed only the modules the
# script needs, add --edition=slim, --with=<list> or --without=<list>.
php embed.php my-script.php
```

</details>

<details>
<summary>Update Prompty</summary>

```bash
BASE=https://github.com/AlexSkrypnyk/prompty/releases/latest/download

# Download the new Prompty.php and embed.php, overwriting the old ones.
curl -LO $BASE/Prompty.php
curl -LO $BASE/embed.php

# Re-run the embedder. The modules stay the ones the marker lists, and code
# outside the markers is preserved.
php embed.php my-script.php

# Or use --source if the new Prompty.php is in a different location.
php embed.php --source /path/to/new/Prompty.php my-script.php
```

</details>

</details>

### Starter script

[`starter.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/starter.php) is a template for your own scripts. It follows the *kill switch* pattern, which keeps a script testable. The script does 3 things in order:

1. Runs the flow.
2. Returns if the flow returns `null`.
3. Returns unless `SHOULD_PROCEED` is set, so tests stop before the real work.

<details>
<summary><strong>Details:</strong> Starter script</summary>

The following excerpt shows the pattern:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', placeholder: 'pear tart')
  // ...
  ->run(intro: 'Compose an order');

if ($results === NULL) {
  return; // Cancelled, so there is nothing to act on.
}

if (!getenv('SHOULD_PROCEED')) {
  return; // Tests stop here.
}

// Real work below - only runs in production.
echo 'Dish: ' . $results['dish'] . "\n";
```

To start a script, download `starter.php` and `Prompty.php` from the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest) into 1 directory. Rename `starter.php` and replace its steps with your own.

</details>

### Test harness

`PromptyTestTrait` drives widgets from PHPUnit. It feeds keystrokes from a memory stream and captures the output, so tests run without a terminal.

<details>
<summary><strong>Details:</strong> Test harness</summary>

To assert on what a flow returns, use `promptyRun()`:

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

To test a whole script, use `promptyRunScript()`. Leave the script's [kill switch](#starter-script) variable unset so the script stops before its real work, then read the answers from `Prompty::results()`:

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

Both helpers return an array whose `output` key holds the output with ANSI codes stripped. `promptyRun()` adds a `result` key with the callback's return value.

Under both helpers, widgets draw ASCII symbols and wrap lines at 80 columns, so the output doesn't depend on the terminal that runs the tests. To change either in `promptyRun()`, pass a configuration array such as `['unicode' => TRUE, 'width' => 120]` as its third argument.

A widget that reads past the last keystroke cancels, so a test with too few keystrokes gets `null` instead of hanging.

</details>

<details>
<summary><a name="test-a-script-that-configures-prompty"></a><strong>Test a script that configures Prompty:</strong> keep the script's own settings in a test</summary>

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

</details>

<details>
<summary><a name="test-a-rejected-answer"></a><strong>Test a rejected answer:</strong> assert on a validation message</summary>

A widget whose [`validate`](#validation) callback rejects an answer asks again. In a test, it then reads past the last keystroke and cancels, so the test gets `null`. To assert on the message instead, call `promptyThrowOnInvalid()` first:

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

The first rejected answer throws `AlexSkrypnyk\Prompty\PromptyValidationException`, which `PromptyTestTrait.php` defines. Its `label`, `value` and `reason` properties hold the widget label, the rejected answer and the callback's message. Its message reads `Value "pear" for "Dish name" is not valid.`, followed by the callback's message.

A rejected `discovered:` value or [non-interactive](#non-interactive-mode) default throws the same class. The class extends `InvalidArgumentException`, which those rejections throw without the switch.

The switch lasts across `promptyRun()` calls until `promptyTearDown()` resets it. To switch it off sooner, call `promptyThrowOnInvalid(FALSE)`.

</details>

<details>
<summary><a name="available-key-constants"></a><strong>Available key constants:</strong> the keys promptyKeys() accepts</summary>

Pass these constants to `promptyKeys()`:

| Constant         | Key                  |
|------------------|----------------------|
| `KEY_ENTER`      | <kbd>Enter</kbd>     |
| `KEY_SPACE`      | <kbd>Space</kbd>     |
| `KEY_BACKSPACE`  | <kbd>Backspace</kbd> |
| `KEY_TAB`        | <kbd>Tab</kbd>       |
| `KEY_ESCAPE`     | <kbd>Escape</kbd>    |
| `KEY_CTRL_C`     | <kbd>Ctrl+C</kbd>    |
| `KEY_CTRL_U`     | <kbd>Ctrl+U</kbd>    |
| `KEY_UP`         | <kbd>↑</kbd>         |
| `KEY_DOWN`       | <kbd>↓</kbd>         |
| `KEY_LEFT`       | <kbd>←</kbd>         |
| `KEY_RIGHT`      | <kbd>→</kbd>         |
| `KEY_HOME`       | <kbd>Home</kbd>      |
| `KEY_END`        | <kbd>End</kbd>       |
| `KEY_DELETE`     | <kbd>Delete</kbd>    |

</details>

## Contributing

For local setup, the lint and test commands, the playground scripts and the release process, see [`CONTRIBUTING.md`](CONTRIBUTING.md).

## Security

Prompty reads keystrokes from a stream and writes ANSI escape sequences to stdout. It makes no network requests, writes no files and runs no input as code. It runs `stty` through the shell to switch the terminal into raw mode and back.

`embed.php` is a build-time tool. It runs `php -l` and `git`, and runs the embedded script only when the script has a [kill switch](#kill-switch).

To report a vulnerability, verify a downloaded release or read the full scope, see [`SECURITY.md`](SECURITY.md).

---
_This repository was created using the [Scaffold](https://getscaffold.dev/) project template_
