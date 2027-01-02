# Plain mode

In plain mode, Prompty prints a question and reads the answer as a typed line. It moves no cursor, erases nothing and draws no colors, so a screen reader can read the output from top to bottom. It also suits terminals that can't redraw. This page is for developers who offer the mode in their scripts, and for people who answer the questions.

A `select` in plain mode numbers its options and asks for a number:

```text
Course
  1. Starter
  2. Main
  3. Dessert
Enter a number [2]: 3
```

The value in brackets is the default. Press <kbd>Enter</kbd> on an empty line to accept it.

## Turn plain mode on

To run any script in plain mode, set the `PLAIN_PROMPTS` environment variable to `1`, `true`, `yes` or `on`:

```bash
PLAIN_PROMPTS=1 php my-script.php
```

To turn the mode on in your script, pass `plain` to [`Prompty::configure()`](configuration.md):

```php
Prompty::configure(plain: TRUE);
```

To turn it on for 1 flow, pass `plain` to the flow's `run()`.

`plain` wins over the variable, so `plain: FALSE` keeps the mode off for a person who sets `PLAIN_PROMPTS`. Pass `plain` only when your script has its own setting for the mode.

## Answer each widget

Every widget returns the same value as in normal mode. Question widgets run the same [`transform`, `required` and `validate`](answers.md) checks first. The following table lists what to type:

| Widget        | Answer                                                                        |
|---------------|-------------------------------------------------------------------------------|
| `text`        | A line of text.                                                               |
| `textarea`    | Lines of text, then a line with only a period (`.`).                          |
| `password`    | A line of text, which the terminal hides.                                     |
| `number`      | A whole number.                                                               |
| `select`      | The number of an option.                                                      |
| `multiselect` | Numbers separated by commas or spaces, such as `1,3`. `0` chooses no options. |
| `suggest`     | A line of text. The question lists the suggestions.                          |
| `path`        | A path. The question lists the entries of the default's directory, or of the working directory. |
| `confirm`     | The yes or no label, `y`, `n` or a value from `truthy` or `falsy`, in any case. |
| `pause`       | <kbd>Enter</kbd>.                                                             |

To clear the default of a `text`, `suggest` or `path`, type a space and press <kbd>Enter</kbd>. In a `textarea`, leave 1 line empty, then type the line with the period.

When an answer isn't valid, Prompty prints the message and asks again:

```text
Guests
Enter a whole number from 1 to 12 [2]: 40
Error: Enter a whole number from 1 to 12.
Enter a whole number from 1 to 12 [2]:
```

A disabled option stays in the list with its number and reason, such as `3. Pear Tart (not available: The pastry oven is off)`. Its number is rejected.

## Cancel or go back

Type a command in place of an answer, or on its own line in a `textarea`:

- `:cancel` cancels the widget. In a flow, it cancels the whole flow. <kbd>Ctrl+D</kbd> on an empty line, which ends the input, does the same. In a `textarea` that already has a line, the end of the input ends the text.
- `:back` [steps back](flows.md#step-back-to-an-earlier-step) to an earlier step of a flow. Prompty prints the step again, with your last answer as its default. Setting the `back_key` option to `''` turns the command off.

To print the commands with each question, turn on the [`legend`](display.md#key-legend) option.

To rename a command, override its `plain_cancel` or `plain_back` [label](configuration.md#option-keys). An empty label turns the command off, so your users can then type its text as an answer:

```php
Prompty::configure(labels: ['plain_cancel' => 'quit', 'plain_back' => '']);
```

<kbd>Ctrl+C</kbd> ends the script. Only in a `password` does it cancel the widget, as it does in normal mode.

## Read the other output

Symbols that carry a meaning become words, and decoration is left out:

- A [note](output.md) starts with `Note:`, `Success:`, `Warning:` or `Error:`.
- A task prints its label, then its output and its result, with no spinner. A failure starts with `Error:`.
- A progress bar prints its label, then its result.
- A table prints 1 line for each row, with the header before each cell: `Field: Course; Answer: Dessert`.
- A box prints its title and its text, with no border.

The `symbols_unicode`, `symbols_ascii`, `colors` and `spacing` options have no effect. To change the words, override the `plain_*` [labels](configuration.md#option-keys).

## Limits

Plain mode differs from normal mode in these ways:

- Prompty drops everything typed or pasted before a question appears, so the rest of a paste doesn't answer the next question. Type each answer after its question. A `textarea` takes all the lines of a paste.
- A [`timeout`](answers.md#answer-after-a-timeout) prints the number of seconds once, without counting down. It applies until the first <kbd>Enter</kbd>. Text typed without <kbd>Enter</kbd> is dropped.
- Where `stty` isn't available, such as in a Windows console, the terminal shows a `password` as you type it. The prompt then says so.
- [`editor`](widgets.md#your-own-editor) has no effect, so <kbd>Ctrl+G</kbd> opens no editor.
- A `suggest` or `path` lists its suggestions once, before you type. `scroll` limits how many it lists. In a `path`, <kbd>Tab</kbd> completes nothing. A `select` or `multiselect` ignores `scroll` and `filter`, and lists every option.

To see every widget in plain mode, run [`playground/07-display-plain.php`](../playground/07-display-plain.php) in a clone of the repository.
