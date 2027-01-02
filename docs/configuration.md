# Configuration

`Prompty::configure()` sets options for the rest of the process. A flow's `run()` takes the same options as named arguments and merges them over the global ones for that flow. Every option is optional, so pass only what you change. Use this page to look up the options and the keys they accept.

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

## Available options

The following table lists every option:

| Parameter         | Type                    | Description                                                                   |
|-------------------|-------------------------|-------------------------------------------------------------------------------|
| `unicode`         | `bool`                  | Forces Unicode or ASCII symbols. Detected from the locale by default.         |
| `ansi`            | `bool`                  | Forces ANSI colors on or off. On unless `NO_COLOR` is non-empty or `TERM` is `dumb`.|
| `env_prefix`      | `string`                | Prefix for environment variable discovery. Default `PROMPTY_`.                |
| `labels`          | `array<string, string>` | UI labels. The keys follow this table.                                        |
| `truthy`          | `list<string>`          | Values a confirm reads as yes. Default `1`, `true`, `yes`.                    |
| `falsy`           | `list<string>`          | Values a confirm reads as no. Default `0`, `false`, `no`.                     |
| `interactive`     | `bool\|string`          | If false, every widget answers without reading input. If `'auto'`, widgets read input only when STDIN is a terminal. Default `true`. |
| `scroll`          | `int`                   | Options select, multiselect, suggest and path show at once. Default `0` shows all, or 10 in path.   |
| `width`           | `int`                   | Columns that lines wrap to. Default `0` detects the terminal width.            |
| `legend`          | `bool`                  | If true, each widget draws the keys it accepts. Default `false`.              |
| `back_key`        | `string`                | Key that steps back in a flow. Takes `ctrl-a` to `ctrl-z` except `ctrl-c`, `ctrl-h`, `ctrl-i`, `ctrl-j` and `ctrl-m`. Default `ctrl-u`; `''` turns it off. |
| `timeout`         | `int`                   | Seconds a widget waits for a key before it answers from its default. Default `0` waits forever. |
| `plain`           | `bool`                  | If true, each widget prints its question once and reads a typed line. Default `false`, or `true` when `PLAIN_PROMPTS` is set to `1`, `true`, `yes` or `on`. |
| `symbols_unicode` | `array<string, string>` | Unicode symbol overrides.                                                     |
| `symbols_ascii`   | `array<string, string>` | ASCII symbol overrides.                                                       |
| `colors`          | `array<string, string>` | ANSI color escape overrides.                                                  |
| `spacing`         | `array<string, string>` | Indentation strings.                                                          |
| `output`          | `resource\|callable`    | Where Prompty writes: a writable stream or a callable. Default `echo`.        |

A build can [leave out modules](embedding.md#modules). It still accepts the options of the modules it leaves out, and they have no effect: `legend` and `timeout` without the `input` module, `back_key` and `env_prefix` without `flow`, `truthy` and `falsy` without `confirm` and `scroll` without `select`.

The following links explain some options in full: [`interactive`](answers.md#non-interactive-mode), [`scroll`](display.md#long-option-lists), [`width`](display.md#long-lines), [`legend`](display.md#key-legend), [`back_key`](flows.md#step-back-to-an-earlier-step), [`timeout`](answers.md#answer-after-a-timeout), [`plain`](plain-mode.md) and [`output`](#output-target).

### Option keys

The map-valued options take these keys:

- `symbols_unicode`, `symbols_ascii`: `bar`, `completed`, `active`, `intro`, `outro`, `section`, `pointer`, `radio_on`, `radio_off`, `check_on`, `check_off`, `disabled`, `hint_arrow`, `error`, `scroll_up`, `scroll_down`, `success`, `spinner`, `progress_filled`, `progress_empty`, `ellipsis`, `box_top_left`, `box_top_right`, `box_bottom_left`, `box_bottom_right`, `box_horizontal`, `box_vertical`, `box_cross`, `box_top_tee`, `box_bottom_tee`, `box_left_tee`, `box_right_tee`, `legend_vertical`, `legend_horizontal`, `legend_separator`, `note_info`, `note_success`, `note_warning`, `note_error`, `mask`. Each character of `spinner` is 1 frame.
- `colors`: `reset`, `dim`, `dim_italic`, `cyan`, `green`, `red`, `gray`, `bold`, `white`, `yellow`, `blue`, `italic`, `underline`, `note_info`, `note_success`, `note_warning`, `note_error`, `input_default`, `input_cursor`
- `spacing`: `indent`, `hint_indent`, `hint_cont`
- `labels`: `yes`, `no`, `cancelled`, `none`, `separator`, `more`, `no_matches`, `required`, `limit_min`, `limit_max`, `limit_range`, `limit_exact`, `number`, `number_min`, `number_max`, `number_range`, `timeout`, `done`, `failed`, `line`, `lines`, `step_total`, `legend_move`, `legend_toggle`, `legend_change`, `legend_enter`, `legend_newline`, `legend_submit`, `legend_editor`, `legend_space`, `legend_all`, `legend_invert`, `legend_type`, `legend_complete`, `legend_yes_no`, `legend_any_key`, `legend_continue`, `legend_back`, `plain_text`, `plain_textarea`, `plain_password`, `plain_password_shown`, `plain_select`, `plain_multiselect`, `plain_suggestions`, `plain_confirm`, `plain_pause`, `plain_disabled`, `plain_cancel`, `plain_cancel_hint`, `plain_back`, `plain_back_hint`, `plain_no_back`, `plain_info`, `plain_success`, `plain_warning`, `plain_error`

### Unknown keys are rejected

The map-valued options accept only the keys in the preceding list. `Prompty::config()` returns the same keys, plus `symbols`, the set of symbols in use. An unknown key throws an `InvalidArgumentException` that lists the valid keys, so a misspelling fails at the call:

```text
Configuration key "bogus" for "labels" is not valid. Available keys: yes, no, cancelled, none, separator, more, no_matches, required, limit_min, limit_max, limit_range, limit_exact, number, number_min, number_max, number_range, timeout, done, failed, line, lines, step_total, legend_move, legend_toggle, legend_change, legend_enter, legend_newline, legend_submit, legend_editor, legend_space, legend_all, legend_invert, legend_type, legend_complete, legend_yes_no, legend_any_key, legend_continue, legend_back, plain_text, plain_textarea, plain_password, plain_password_shown, plain_select, plain_multiselect, plain_suggestions, plain_confirm, plain_pause, plain_disabled, plain_cancel, plain_cancel_hint, plain_back, plain_back_hint, plain_no_back, plain_info, plain_success, plain_warning, plain_error.
```

`truthy` and `falsy` must each hold at least 1 value, and neither accepts a blank value. Values match after trimming, so a blank entry would turn an unfilled variable into a yes or a no.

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

### Output target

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

The target receives everything Prompty writes: widget frames, redraws, the sequences that show and hide the cursor and switch [bracketed paste](widgets.md#text) on and off, `intro()`, `outro()`, `note()`, `table()`, `box()`, `output()` and the lines of tasks. A redraw moves the cursor up with escape sequences, so an interactive widget draws correctly only when those bytes reach the terminal.

A filename, a closed stream and a read-only stream each throw an `InvalidArgumentException`. To write to standard output again, pass `STDOUT`.
