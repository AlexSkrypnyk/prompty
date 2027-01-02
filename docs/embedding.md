# Embed Prompty in a script

[`embed.php`](../embed.php) minifies `Prompty.php` and writes it into your script, so the script ships as 1 file with no `require_once`. Use this page to embed Prompty, to make the embedded code smaller with [modules](#modules) and to update it later.

## Before you begin

Download `embed.php` and `Prompty.php` from the assets of the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest) into 1 directory. To start from a script that has the markers in place, use the [starter script](#starter-script).

## Set up your script

In your script, put `// @embed-start` and `// @embed-end` markers around the `require_once` line and the `use` import, before the first line that calls Prompty:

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

Keep the `use` import inside the markers. The embedded classes have no namespace of their own, so your script can't declare or import the same names outside the markers. `embed.php` names each clash and stops before it writes anything. It reads only your script, so check the files your script loads yourself. The `phpcs` comments silence coding-standard warnings on the minified code.

## Run the embedder

To embed in place, run `embed.php` on your script:

```bash
php embed.php my-script.php
```

If the script has no [kill switch](#kill-switch), the first embed adds one after the embedded code. The script then stops there unless the `SHOULD_PROCEED` environment variable is set. To embed without it, pass `--no-killswitch`.

To write the result to a separate file and leave your script unchanged, add an output path:

```bash
php embed.php my-script.php dist/my-script.php
```

### Payload file and sizes

Before it embeds, `embed.php` writes the code it inserts between the markers to `Prompty.min.payload` beside the output script. With `--compact`, the file is `Prompty.compact.payload`. Open the file to read the code your script will carry. Minifying puts each class on 1 line and removes blank lines. It strips every comment except the [bundle line](installation.md#bundle-line) and the license header, and drops the static analysis tags from that header. Each release ships the [payload of every edition](installation.md#download-from-releases), so you can compare the hash of your payload file with the hash of the released one. The release's filenames include the edition, as in `Prompty.slim.min.payload`. To skip writing the file, pass `--no-payload-file`.

After embedding, `embed.php` prints the embedded modules and the size of each file involved:

```text
Sizes:
  Target script before    1,749 bytes      50 lines  my-script.php
  Prompty source        458,917 bytes  15,037 lines  /path/to/Prompty.php
  Prompty embeddable    192,936 bytes      23 lines  Prompty.min.payload (42.0% of the source)
  Target script after   194,792 bytes      69 lines  my-script.php (+193,043 bytes)
```

[`playground/05-flows-embed.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/playground/05-flows-embed.php) is a demo the embedder is tested against, and [`CONTRIBUTING.md`](../CONTRIBUTING.md#the-embedded-demos) shows how to build and compare its embedded copy.

## Modules

Prompty is made of modules, and a first embed takes all of them. To make the embedded code smaller, pick an edition, which is a named set of modules:

| Edition  | Modules                                                                 | Size    | With `--compact` |
|----------|-------------------------------------------------------------------------|---------|------------------|
| `full`   | Every module                                                            | 193 KB  | 132 KB           |
| `slim`   | `base`, `input`, `text`, `select`, `multiselect`, `confirm`, `flow`     | 131 KB  | 90 KB            |
| `output` | `base`, `tasks`, `table-box`                                            | 73 KB   | 49 KB            |

For example, [`starter.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/starter.php) runs on `slim`:

```bash
php embed.php --edition=slim my-script.php
```

Add modules to the set with `--with`, and leave modules out of it with `--without`. Both take a list separated by commas:

```bash
php embed.php --edition=slim --with=tasks,pause my-script.php
php embed.php --without=table-box my-script.php
```

The following table lists the modules:

| Module        | What it adds                                                  | Modules it needs  |
|---------------|---------------------------------------------------------------|-------------------|
| `base`        | Configuration, notes, banners and the text methods            | None              |
| `input`       | Key reading, the checks on an answer and the [key legend](display.md#key-legend) | None     |
| `text`        | [`text`](widgets.md#text)                                               | `input`           |
| `textarea`    | [`textarea`](widgets.md#textarea)                                       | `input`           |
| `password`    | [`password`](widgets.md#password)                                       | `input`           |
| `number`      | [`number`](widgets.md#number)                                           | `input`           |
| `select`      | [`select`](widgets.md#select)                                           | `input`           |
| `multiselect` | [`multiselect`](widgets.md#multiselect)                                 | `input`, `select` |
| `suggest`     | [`suggest`](widgets.md#suggest)                                         | `input`, `select` |
| `path`        | [`path`](widgets.md#path)                                               | `input`, `select`, `suggest` |
| `confirm`     | [`confirm`](widgets.md#confirm)                                         | `input`           |
| `pause`       | [`pause`](widgets.md#pause)                                             | `input`           |
| `flow`        | [`flow`](flows.md), and the step method of each widget in the build | `input`       |
| `tasks`       | [`task`](output.md#tasks) and [`progress`](output.md#progress-bars)    | None              |
| `table-box`   | [`table` and `box`](output.md#tables-and-boxes)                        | None              |

`base` is in every build. `embed.php` adds no other module by itself: when a module needs one that the set leaves out, `embed.php` names it and writes nothing.

A call to a method the build leaves out throws a `BadMethodCallException` that names the module:

```text
Prompty::task() is in the "tasks" module, which this build leaves out. To add it, embed again with --with=tasks and any module it needs, or use the full Prompty.php.
```

To check for a module first, call `Prompty::has('tasks')`. `Prompty::MODULES` lists every module in the build.

## Options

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
| `--check`         | Checks an embedded script. See [Verify an embedded script](verifying.md). |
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

## Update an embedded script

To update an embedded script to a newer Prompty, replace `Prompty.php` and `embed.php` with the files from the new release, then run `embed.php` again. Replace both files, because a [check against the release](verifying.md) fails for a script embedded by an older `embed.php`. The update replaces only the code between the markers and adds no [kill switch](#kill-switch):

```bash
php embed.php my-script.php
```

Re-embedding keeps the modules that the start marker lists. To change them, pass `--edition`, `--with` or `--without` again. Older versions of `embed.php` wrote a marker without a list, which counts as `full`.

A new release can move code from 1 module into a new one that your marker doesn't list. `embed.php` then names the new module and writes nothing. Pass `--with=<module>` to keep the code, or `--without=<module>` to leave it out.

If the new `Prompty.php` is in another directory, point `--source` at it:

```bash
php embed.php --source /path/to/new/Prompty.php my-script.php
```

## Kill switch

On the first embed, `embed.php` looks for `if (!getenv('SHOULD_PROCEED'))` in your script. If the line is missing, `embed.php` adds this block after the embed region and prints a line saying so:

```php
// Kill switch - stop here when running under tests.
// In production, set SHOULD_PROCEED=1 to continue past this point.
if (!getenv('SHOULD_PROCEED')) {
  return;
}
```

The added block sits before your prompts, so the script asks nothing and does nothing unless `SHOULD_PROCEED` is set. For tests that answer the prompts and stop before the real work, move the block after the flow, or write it there before the first embed, as [`starter.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/starter.php) does.

To skip adding the block on the first embed, pass `--no-killswitch`:

```bash
php embed.php --no-killswitch my-script.php
```

## Verification run

After writing the file, `embed.php` checks it with `php -l`. If the file has a kill switch, `embed.php` then runs it to confirm the embedded class works. In a terminal, you answer any prompts that come before the kill switch. Without a terminal, `embed.php` pipes in a few newlines and discards the output.

The kill switch stops the run before the real work unless `SHOULD_PROCEED` is set. The run inherits your environment. If `SHOULD_PROCEED` is set there, unset it or pass `--no-verify`. `--no-killswitch` skips the run too, even when the script has its own kill switch.

The kill switch stops only the code after it. A [task](output.md#tasks) that comes before it, such as a task step in the flow, still runs its action during the run. Pass `--no-verify` when such a task changes anything outside the script.

To add the kill switch but skip the run, pass `--no-verify`. Use it in build steps, CI jobs and scripts that regenerate an embedded file:

```bash
php embed.php --no-verify my-script.php
```

## Starter script

[`starter.php`](https://github.com/AlexSkrypnyk/prompty/blob/main/starter.php) is a template for your own scripts. It follows the *kill switch* pattern, which keeps a script testable. The script does 3 things in order:

1. Runs the flow.
2. Returns if the flow returns `null`.
3. Returns unless `SHOULD_PROCEED` is set, so tests stop before the real work.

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

## Commands for AI agents

Each block holds the commands for 1 task. In place of `my-script.php`, use the name of your script.

### Embed into the starter script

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

### Embed into a custom script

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

### Update Prompty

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
