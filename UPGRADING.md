# Upgrade from 1.x to 2.x

Follow this guide to move a PHP script from Prompty 1.x to 2.x. Most scripts only need the new files. Public methods, their documented arguments and configuration keys keep their names, but some arguments have a new position.

Prompty 1.x gets security fixes until 28 February 2027, and no new features.

## Check what affects your script

Find how your script gets Prompty, then make the change:

| Your script | What to change |
|-------------|----------------|
| Embeds Prompty with `embed.php` | [Embed the new version](#upgrade-an-embedded-script) |
| Requires a downloaded `Prompty.php` | Replace the file with `Prompty.php` from the newest 2.x [release](https://github.com/AlexSkrypnyk/prompty/releases) |
| Uses Composer's autoloader | Run `composer require 'alexskrypnyk/prompty:^2'` |
| Requires `vendor/alexskrypnyk/prompty/Prompty.php` | Run `composer require 'alexskrypnyk/prompty:^2'`, then load `vendor/autoload.php` in place of that file, because `Prompty.php` in the 2.x package doesn't work alone |
| Runs `vendor/alexskrypnyk/prompty/embed.php` | Download `embed.php` and `Prompty.php` from a [release](https://github.com/AlexSkrypnyk/prompty/releases), because `embed.php` can't embed `Prompty.php` of the 2.x package |
| Downloads `Prompty.php` from the `main` branch | Download it from a [release](https://github.com/AlexSkrypnyk/prompty/releases), because `Prompty.php` in the repository doesn't work alone in 2.x |

The Composer package also leaves out `starter.php`, `docs/` and `playground/`. Download `starter.php` from a release, and find the documentation and the playground scripts [on GitHub](https://github.com/AlexSkrypnyk/prompty).

## Upgrade an embedded script

When you embed 2.x into a script that has 1.x, every widget and helper stays available. To upgrade the script:

1. Replace `embed.php` and `Prompty.php` with the files from the newest 2.x [release](https://github.com/AlexSkrypnyk/prompty/releases).
2. Embed the new version. `--no-verify` stops `embed.php` from [running your script](docs/embedding.md#verification-run) after it writes the file:

   ```bash
   php embed.php --no-verify my-script.php
   ```

3. If a CI job checks your embedded script against a release, replace the job with the one that `embed.php` prints. The check in 2.x also needs `Prompty.php`, which the 1.x job doesn't download.
4. Confirm that the output names a 2.x version and reports `OK`:

   ```bash
   php embed.php --check my-script.php
   ```

Optional: to make the script smaller, embed only the [modules](docs/embedding.md#modules) it calls.

## Check arguments passed by position

In 2.x, `text()`, `select()` and `multiselect()` have new arguments in the middle, both in `Prompty` and in `PromptyFlow`. These arguments move:

- In `text()`, `help` and every argument after it
- In `select()` and `multiselect()`, `scroll` and every argument after it

If your script passes any of these by position, pass them by name:

```php
// The fifth argument is 'help' in 1.x and 'editor' in 2.x.
Prompty::text('Dish name', 'pear tart', '', '', 'Name 1 dish.');

// This call works the same in 1.x and 2.x.
Prompty::text('Dish name', default: 'pear tart', help: 'Name 1 dish.');
```

## Check instructions about pasting

In 2.x, pasted text stays in the input as 1 line in a terminal that supports bracketed paste, as most do, and your user presses <kbd>Enter</kbd> to submit it. In 1.x, and in a terminal without bracketed paste, each pasted newline submits an answer. If your instructions tell people to paste several answers at once, change them to paste 1 answer at a time. [Text](docs/widgets.md#text) describes how each widget and terminal handles a paste.

## Check widgets that a step calls

A flow step can call a widget from one of its closures, such as a `default` closure or the action of a task. In 2.x, that widget works as it does outside a flow:

- <kbd>Ctrl+U</kbd>, or the key you set with `back_key`, does nothing in it. In 1.x, the key could reopen the previous step of the flow.
- A step that asks only through such a widget isn't one that <kbd>Ctrl+U</kbd> reopens.
- Answering such a widget doesn't run the conditions of later steps.

The widgets no longer have the internal `ctx` argument. If your script passes `ctx:` to `text()`, `select()`, `multiselect()`, `suggest()`, `confirm()` or `pause()`, remove it.

## Check flows that a step runs

A closure of a step can run a flow of its own, such as in the action of a task. In 2.x, the 2 flows don't affect each other. In 1.x, the inner flow cleared the answers of the outer one, so the outer flow returned the inner answers in place of its earlier ones. If your script stores the earlier answers elsewhere to work around that, you can remove the workaround.

## Check conditions that read a skipped step

A condition or a closure can read the answer of an earlier step that its own condition skipped. In 2.x, it reads `NULL`. In 1.x, the key could be missing, which gave an `Undefined array key` warning. A check such as `$results['sauce'] ?? NULL` works in both versions.

## Check classes that extend Prompty

`Prompty` and `PromptyFlow` are final in 2.x, so a class can't extend them. Replace each kind of class you have:

- For a class that extends `Prompty` to add helpers, remove the `extends` part and call `Prompty` by name from its methods.
- For a class that extends `PromptyFlow` to reuse steps, implement [`PromptyStepInterface`](docs/flows.md#step-providers) and add the step with `add()`.

## Check calls to is_callable()

In 2.x, `is_callable()` returns `TRUE` for any method name of `Prompty` or `PromptyFlow`, including a misspelled one. Calling a method that doesn't exist still throws an `Error`. If your script uses `is_callable()` to find out what Prompty can do, replace it:

- To check for a [module](docs/embedding.md#modules), call `Prompty::has('tasks')`.
- To check for a method, call `method_exists(Prompty::class, 'task')`. For a flow, pass the flow object in place of the class.

## Check nested flows with a custom indent

In 2.x, the `indent` that you set with `spacing` applies to every level of a flow. In 1.x, `indent` moved the top level only. If your script sets `indent` to anything other than 2 spaces, its nested steps move, so update any test that compares their output.

## Check tasks that run inside a callback

In 2.x, a task that you start with `Prompty::task()` inside a callback runs on its own. The callback can be the action of another task, or a `transform` or `validate` closure of a flow step. In 1.x, the outcome of the inner task could reach the conditions of the steps that follow. In 2.x, those conditions get only the answer of the step itself. A task inside the action of a streamed task still draws its lines in that stream.

`Prompty::task()` no longer has a `ctx` argument, which flows used internally. If your script passes `ctx`, remove it.

## Check your tests

If your tests use `PromptyTestTrait` from a downloaded file, replace `PromptyTestTrait.php` with the file from the same release as `Prompty.php`. The file from 1.x fails with the 2.x class. The methods and `KEY_*` constants that your tests use keep their names.

In 2.x, `KEY_ESCAPE` followed by another key reads as an <kbd>Alt</kbd> combination, and doesn't cancel the widget. If a test sends keys after `KEY_ESCAPE`, remove those keys. You can also cancel with `KEY_CTRL_C` in place of `KEY_ESCAPE`.

A test that reads or changes the internals of `Prompty` has to change. The protected methods and properties of 1.x, such as `isInFlow` and those that start with `cfg`, aren't in the 2.x class. This covers calls to `promptyCallProtected()`, `promptyGetProperty()`, `promptySetProperty()`, `promptyGetStatic()` and `promptySetStatic()` with one of those names. To set an option, pass it to `promptyRun()` or call `Prompty::configure()`.
