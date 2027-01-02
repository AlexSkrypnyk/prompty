# Answers

Use this page to answer prompts from environment variables, to run a script in CI and to check or rewrite answers.

Each widget takes its answer from the first source that has one: a `discovered:` value, then an environment variable when the widget runs in a flow, then the prompt. In [non-interactive mode](#non-interactive-mode), the `default` takes the place of the prompt. Whatever its source, the answer then goes through `transform`, `required`, the `min` and `max` of a `multiselect`, and `validate`.

## Where answers come from

A widget with a `discovered:` value or an environment variable skips its prompt. Prompty checks the value when the widget starts, so a mistyped value fails at the widget that reads it.

### Environment variable discovery

Inside a flow, each step can take its answer from an environment variable named after the step key, uppercased, with the `PROMPTY_` prefix. A widget called outside a flow reads no variables:

```bash
PROMPTY_DISH='pear tart' PROMPTY_COURSE=main php your-script.php
```

The flow draws `dish` and `course` as completed steps and prompts only for the rest.

To change the prefix for 1 flow, pass `env_prefix`. To change it for every flow, pass it to [`Prompty::configure()`](configuration.md):

```php
// Reads KITCHEN_DISH, KITCHEN_COURSE, etc.
$results = Prompty::flow()
  // ...
  ->run(env_prefix: 'KITCHEN_');
```

A multiselect reads its variable as a comma-separated list, so `PROMPTY_EXTRAS=bread,olives` selects both options. The result is deduplicated and follows the widget's [`order`](widgets.md#multiselect). With the default `'options'`, `PROMPTY_EXTRAS=olives,bread,olives` also gives `['bread', 'olives']`. A trailing comma is ignored.

Every [question widget](widgets.md#common-arguments) also takes a `discovered:` argument for an answer the script already holds, such as a parsed `--extras=bread,olives` flag. A widget given a `discovered:` value skips its prompt, inside a flow or outside one. In a flow, the `discovered:` value wins over the environment variable.

A multiselect reads a `discovered:` string as a comma-separated list too, so a string from `getopt()` and a list give the same answer:

```php
Prompty::multiselect('Extras',
  options: $extras, discovered: 'bread,olives');
Prompty::multiselect('Extras',
  options: $extras, discovered: ['bread', 'olives']);
```

The list form keeps each entry whole, so use it to select an option key that contains a comma.

A confirm matches its value against the `truthy` and `falsy` [options](configuration.md#available-options), after trimming and ignoring case. The defaults are `1`, `true` and `yes` for yes, and `0`, `false` and `no` for no, so `YES` and `True` both count as yes. A boolean `discovered:` value is taken as is.

A step key of `dish_name` reads `PROMPTY_DISH_NAME`. A shell can export a name only when it holds letters, digits and underscores and starts with a letter or an underscore. Only a parent process can set a name such as `PROMPTY_DISH-NAME`, as in `env 'PROMPTY_DISH-NAME=x' php your-script.php`. `export` rejects it in bash, zsh and sh. Most `.env` parsers reject it too. `run()` throws an `InvalidArgumentException` for such a step before the first prompt:

```text
Step "dish-name" is looked up as the environment variable "PROMPTY_DISH-NAME", which cannot be exported. A variable name may hold only letters, digits and underscores, and may not start with a digit.
```

Prompty checks the full variable name, so an `env_prefix` that can't be exported fails the same way. With an empty prefix, a key that starts with a digit fails too.

Each key must also be unique across the whole flow, children included. A flow stores every answer in 1 flat array keyed by step, so a reused key would overwrite an earlier answer. The chain rejects a reused key where you add it:

```text
Step "dish" appears more than once in the flow. Each answer is stored under its step key, so a later step would overwrite the earlier answer in the results.
```

### Default values

Every question widget except `password` takes a `default` that sets its starting state:

| Widget        | `default` type             | Effect                                     |
|---------------|----------------------------|--------------------------------------------|
| `text`        | `string`                   | Pre-fills the editable input buffer.       |
| `textarea`    | `string`                   | Pre-fills the input, newlines included.    |
| `password`    | Takes no `default`         | Starts empty.                              |
| `number`      | `int`                      | Pre-fills the editable input.              |
| `select`      | `string` (option key)      | Focuses that option instead of the first enabled one. |
| `multiselect` | `list<int\|string>` (keys) | Pre-checks those options.                  |
| `suggest`     | `string`                   | Pre-fills the editable input buffer.       |
| `path`        | `string`                   | Pre-fills the input. Typing adds to a default that ends with a separator. |
| `confirm`     | `bool`                     | Starts on Yes (`true`) or No (`false`).    |

A `discovered:` value or a `PROMPTY_*` variable wins over `default` and skips the prompt. The exception is a blank value for `text`, `textarea`, `number`, `suggest` or `path`, which takes the default. In [non-interactive mode](#non-interactive-mode), `default` is the answer when neither is set.

For `select` and `multiselect`, every key in `default` must be the key of an enabled option. See [Discovered and default values must be valid answers](#discovered-and-default-values-must-be-valid-answers).

### Non-interactive mode

In CI, nobody can answer the prompts of a script. Pass `interactive: FALSE`, and every widget answers without reading a key. The following example does that for a `--no-interaction` flag of the script:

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

In this mode, each widget takes the first answer it finds, in this order:

1. The `discovered:` argument
2. The `PROMPTY_*` variable, inside a flow
3. The `default`

The following table lists the answer each widget gives when its `default` is left empty:

| Widget        | Answer                   |
|---------------|--------------------------|
| `text`        | An empty string, `''`    |
| `textarea`    | An empty string, `''`    |
| `password`    | An empty string, `''`    |
| `number`      | None: the widget throws  |
| `select`      | The first enabled option |
| `multiselect` | An empty selection, `[]` |
| `suggest`     | An empty string, `''`    |
| `path`        | An empty string, `''`    |
| `confirm`     | Yes, `true`              |

Submitting without another key in a terminal gives the same answers, except that `number` shows a message and asks again. For `text`, `textarea`, `number`, `suggest` and `path`, a blank discovered value takes the `default`.

The checks in [Discovered and default values must be valid answers](#discovered-and-default-values-must-be-valid-answers) still run, so an invalid `default` throws an `InvalidArgumentException`.

Each widget still draws its completed lines, so the output logs every answer. A [`password`](widgets.md#password) logs a mask instead. To write that log elsewhere, set the [output target](configuration.md#output-target). The help is left out, and Prompty leaves the terminal settings as they are.

The default is `interactive: TRUE`. A flow then cancels at its first prompt when it has no input to read.

### Answer after a timeout

A prompt waits for a key forever by default. To let it answer on its own when nobody is there, pass `timeout` with the number of seconds to wait:

```php
Prompty::confirm('Send order?', default: TRUE, timeout: 30);
```

The widget counts the seconds down under its input:

```text
◇  Send order?
│
│  ● Yes / ○ No
│
│  Continuing in 30 s.
│
```

The first key press stops the countdown, and the widget then waits as long as the answer takes. When the time is up, the widget gives the same answer as in [non-interactive mode](#non-interactive-mode). An invalid `default` also throws the same exception.

To set the timeout for every widget, pass `timeout` to [`Prompty::configure()`](configuration.md). To set it for 1 flow, pass it to the flow's `run()`. A widget's own `timeout` wins over both, and `0` makes the widget wait forever:

```php
$results = Prompty::flow()
  ->text('dish', 'Dish name', default: 'pear tart')
  ->confirm('send', 'Send order?', timeout: 0)
  ->run(timeout: 30);
```

A negative `timeout` throws an `InvalidArgumentException`. To reword the countdown, override the `timeout` [label](configuration.md#option-keys), a `sprintf()` format that receives the seconds left. A label set to `''` hides the countdown.

A step that timed out can still be reopened with the [back key](flows.md#step-back-to-an-earlier-step), and then counts down again.

In a Windows console, the countdown can stop before you press a key, and the widget then waits for one.

### Discovered and default values must be valid answers

A discovered value must be an answer the widget accepts interactively:

- For `number`, a whole number from `min` to `max`
- For `select` and `multiselect`, a key of `options` that isn't [disabled](widgets.md#disabled-options)
- For `confirm`, a value in the `truthy` or `falsy` list
- For a `multiselect` with [`min` or `max`](#limits-on-a-multiselect), a number of options within the limits
- For any widget with a [`validate`](#validation) callback, an answer the callback accepts

Any other value throws an `InvalidArgumentException` that names the widget and the value. A `select`, `multiselect` or `confirm` message also lists the accepted values, and a `number` message names the limits:

```text
Discovered value "pudding" for "Course" is not a valid option. Available options: starter, main, dessert.
```

The check covers both the `discovered:` argument and the `PROMPTY_*` variable, with or without a terminal. Without `validate` or `required`, `text`, `textarea`, `password`, `suggest` and `path` accept any value except an array. They handle an empty one as a [blank value](#a-blank-value-means-no-answer-was-supplied).

`select` and `multiselect` check `default` against `options` too, and the message names the parameter:

```text
Default value "pudding" for "Course" is not a valid option. Available options: starter, main, dessert.
```

`number` checks `default` against its limits in the same way.

For a disabled option, the message includes the reason:

```text
Discovered value "dessert" for "Course" is disabled (The pastry oven is off). Available options: starter, main.
```

An empty default is always valid. `''` makes `select` focus the first enabled option, and `[]` makes `multiselect` pre-check nothing. The check against `options` runs before the widget draws.

### A blank value means no answer was supplied

A blank value is empty or holds only whitespace. An exported variable that was never filled gives one, and so does `DISH="$(some-command)"` when the command prints nothing. Each widget handles a blank value in its own way:

| Widget        | A blank value resolves to                                       |
|---------------|-----------------------------------------------------------------|
| `text`        | The [`default`](widgets.md#text), or `''` without one                     |
| `textarea`    | The [`default`](widgets.md#textarea), or `''` without one                 |
| `password`    | An empty string, `''`                                           |
| `number`      | The [`default`](widgets.md#number). Rejected without one        |
| `suggest`     | The [`default`](widgets.md#suggest), or `''` without one                     |
| `path`        | The [`default`](widgets.md#path), or `''` without one                     |
| `multiselect` | An empty selection, `[]`                                        |
| `select`      | Rejected - one choice has no answer that means "nothing chosen" |
| `confirm`     | Rejected - yes and no are the only answers                      |

A blank value differs from an unset variable. An unset `PROMPTY_COURSE` opens the prompt. For a `select`, `PROMPTY_COURSE=` fails the same check as any other invalid value, and the message shows the trimmed value:

```text
Discovered value "" for "Course" is not a valid option. Available options: starter, main, dessert.
```

The rule covers both the `discovered:` argument and the `PROMPTY_*` variable.

## Transform and validate answers

Every question widget can rewrite and check its answer before returning it. `transform` runs first, then `required` rejects an empty answer and [`min` and `max`](#limits-on-a-multiselect) reject a `multiselect` answer with too few or too many options, then `validate` can reject an answer with a message. In a terminal, the widget then asks again.

### Transform answers

Every question widget takes a `transform` callback that rewrites the answer before the widget returns it. Use it to normalize free input, such as a dish name typed in any case:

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
| `textarea`    | `string`                   | Each line of the returned text, with control characters removed.      |
| `password`    | `string`                   | A mask of 8 symbols, or nothing for an empty string.                  |
| `number`      | `int`                      | The returned number, which can be outside the limits.                 |
| `select`      | `string` (option key)      | The option's label for a key of `options`, otherwise the string.      |
| `multiselect` | `list<string>` (keys)      | Each entry as for `select`, joined by commas. `None` for no entries.  |
| `suggest`     | `string`                   | The returned text, with control characters removed.                   |
| `path`        | `string`                   | The returned path, with control characters removed.                   |
| `confirm`     | `bool`                     | Yes or No.                                                            |

A return value of any other type throws an `UnexpectedValueException` that names the widget:

```text
Transform for "Dish name" returned null. A transform returns a string, the type the widget answers with.
```

### Required answers

To reject an empty answer, pass `required` to any question widget. `TRUE` shows the `required` label, which reads `Required.` by default. A string shows that message instead:

```php
$guest = Prompty::text('Guest name',
  required: 'Enter a name for the ticket.',
);
$extras = Prompty::multiselect('Extras', options: $extras, required: TRUE);
```

An empty answer is a blank string, including one of only spaces, or a `multiselect` with nothing selected. A `text`, `textarea`, `suggest` or `path` answer that takes its `default` isn't empty. `select` and `confirm` always have an answer, so `required` rejects only a `select` whose `transform` returns `''`. `number` rejects an empty input even without `required`, which only changes the message.

The check runs after `transform` and before `validate`, so with `required` set, `validate` receives only answers that aren't empty. `required` also checks `discovered:` values, `PROMPTY_*` variables and the `default` in non-interactive mode. It throws for an empty one, as `validate` does for a rejected one:

```text
Discovered value "" for "Guest name" is not valid. Enter a name for the ticket.
```

### Limits on a multiselect

A `multiselect` takes [`min` and `max`](widgets.md#limit-how-many-options-to-choose), the fewest and the most options its answer can have. The limits count the entries that `transform` returns, and also apply to `discovered:` values, `PROMPTY_*` variables and the `default` in non-interactive mode:

```text
Discovered value "bread,olives,herbs" for "Extras" is not valid. Choose at most 2.
```

`required: TRUE` and `min: 1` reject the same empty answer. With both set, the `required` message wins, because that check runs first. The limits run before `validate`, so it receives only answers within them.

### Validation

Every question widget takes a `validate` callback that can reject an answer. The callback receives the answer and returns `null` for a valid answer, or an error message:

```php
$dish = Prompty::text('Dish name',
  placeholder: 'pear tart',
  validate: fn(string $dish): ?string => str_contains($dish, ' ')
    ? NULL : 'Name the whole dish, such as "pear tart".',
);
```

When the callback returns a message, the widget stays open and draws the message in red under the input. The message clears when the answer changes. Each submit runs the callback again, and the widget completes only on an answer that passes.

The answer has the type the widget returns:

| Widget        | `validate` receives                                                     |
|---------------|-------------------------------------------------------------------------|
| `text`        | The string, including a `default` accepted with <kbd>Enter</kbd>       |
| `textarea`    | The string with its newlines, including an accepted `default`           |
| `password`    | The string                                                              |
| `number`      | The `int`                                                               |
| `select`      | The option key                                                          |
| `multiselect` | The list of option keys                                                 |
| `suggest`     | The focused suggestion, or the string as for `text`                     |
| `path`        | The path, with `~` replaced by the home directory                       |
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

Then it throws an `InvalidArgumentException`. [`Prompty::isDrawn()`](methods.md) returns `true` for it, because the message is already on screen:

```text
Discovered value "pear" for "Dish name" is not valid. Name the whole dish, such as "pear tart".
```

In [non-interactive mode](#non-interactive-mode), the `default` that answers a widget goes through `validate` the same way, and the message opens with `Default value`.

The exception message shows a `multiselect` answer comma-separated, a `confirm` answer as `true` or `false` and a `password` answer as its mask. The checks against `options`, the limits of a `number` and the `truthy` and `falsy` lists run first, so `validate` receives only answers the widget accepts. The limits apply before `transform`, so `validate` can receive a transformed number that is outside them.
