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

Prompty asks questions in the terminal for PHP command-line scripts, from a single text prompt to a multi-step wizard. It's 1 file with no dependencies. Install it with Composer, download it or embed it in your script. This README is for PHP developers and covers installing Prompty, asking the first questions and embedding it. The [documentation](docs/README.md) covers everything else.

## Features

- 📦 [**Zero dependencies**](docs/installation.md) - 1 file for PHP 8.3 or later
- 🧩 [**Widgets**](docs/widgets.md) - `text`, `textarea`, `password`, `number`, `select`, `multiselect`, `suggest`, `path`, `confirm` and `pause`, with descriptions, hints and help
- 📣 [**Output**](docs/output.md) - notes, tables, boxes, progress bars and tasks that run work behind a spinner or stream its output
- 🔀 [**Flows**](docs/flows.md) - wizards with nested conditional steps, step numbers, sections and step back
- 🌍 [**Answers**](docs/answers.md) - answers from environment variables, script values or defaults for CI, transformed and validated
- ⚙️ [**Configuration**](docs/configuration.md) - Unicode or ASCII, colors, labels, symbols, a key legend and the output target
- ♿ [**Plain mode**](docs/plain-mode.md) - questions answered line by line, for screen readers and basic terminals
- 🚀 [**Embedding**](docs/embedding.md) - a script that ships as 1 file, with only the modules it uses
- 🧪 [**Test harness**](docs/testing.md) - a PHPUnit trait that types keystrokes and captures output

## Installation

Prompty requires PHP 8.3 or later. To install it with Composer:

```bash
composer require alexskrypnyk/prompty
```

To use it without Composer, download `Prompty.php` from the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest). [Install Prompty](docs/installation.md) lists the smaller editions and shows how to verify a download.

To move a script from 1.x, follow [Upgrade from 1.x to 2.x](UPGRADING.md).

## Quick start

Require the file and call a *widget*, a method that asks 1 question and returns the answer:

```php
require_once __DIR__ . '/Prompty.php';

use AlexSkrypnyk\Prompty\Prompty;

$dish = Prompty::text('Dish name');
```

With Composer, require `vendor/autoload.php` in place of `Prompty.php`.

To ask a series of questions as 1 wizard, chain them into a flow and give each one a key. `run()` returns the answers under those keys, or `null` when the flow is canceled:

```php
$order = Prompty::flow()
  ->text('dish', 'Dish name')
  ->select('course', 'Course', options: ['main' => 'Main', 'dessert' => 'Dessert'])
  ->confirm('send', 'Send order?', cancel_on_no: TRUE)
  ->run(intro: 'Compose an order', outro: 'Order sent!');
```

## Embedding

`embed.php` writes a minified copy of Prompty into your script, so the script ships as 1 file. To embed Prompty in `my-script.php`:

1. Download `embed.php` and `Prompty.php` from the [latest release](https://github.com/AlexSkrypnyk/prompty/releases/latest) into the directory of your script.
2. In your script, put the markers around the `require_once` line and the `use` import:

   ```php
   // @embed-start
   require_once __DIR__ . '/Prompty.php';
   use AlexSkrypnyk\Prompty\Prompty;
   // @embed-end
   ```

3. Run `embed.php` on your script:

   ```bash
   php embed.php --no-killswitch my-script.php
   ```

   Without `--no-killswitch`, `embed.php` adds a [kill switch](docs/embedding.md#kill-switch), a block that stops the script under tests.

4. Confirm that the script asks its questions:

   ```bash
   php my-script.php
   ```

[Embed Prompty in a script](docs/embedding.md) shows how to embed only the modules you use, update an embedded script and start from a template.

## Documentation

The [documentation index](docs/README.md) lists every page by task:

- **Get Prompty**: [Install](docs/installation.md), [Upgrade from 1.x](UPGRADING.md)
- **Build a script**: [Widgets](docs/widgets.md), [Output](docs/output.md), [Flows](docs/flows.md), [Answers](docs/answers.md)
- **Adjust and look up**: [Configuration](docs/configuration.md), [Display](docs/display.md), [Plain mode](docs/plain-mode.md), [Methods](docs/methods.md)
- **Ship and test**: [Embed](docs/embedding.md), [Verify](docs/verifying.md), [Test](docs/testing.md)

## Contributing

For local setup, the lint and test commands, the playground scripts and the release process, see [`CONTRIBUTING.md`](CONTRIBUTING.md).

## Security

Prompty reads keystrokes from a stream and writes ANSI escape sequences to stdout. It opens no network connections and runs no input as code. It runs `stty` through the shell to switch the terminal into raw mode and back.

Prompty writes a file and runs another command only for a widget with [`editor: TRUE`](docs/widgets.md#your-own-editor). When the user presses <kbd>Ctrl+G</kbd>, it writes the typed text to a private temporary file, opens the file in `$VISUAL` or `$EDITOR`, and then removes it.

Only the [`path`](docs/widgets.md#path) widget lists directories, and it opens no file. The operating system contacts a server when the path is on a network drive or goes through a link to one. On macOS and Linux, it can also do so when the listed directory holds such a link.

`embed.php` is a build-time tool. It runs `php -l` and `git`, and runs the embedded script only when the script has a [kill switch](docs/embedding.md#kill-switch).

To report a vulnerability, verify a downloaded release or read the full scope, see [`SECURITY.md`](SECURITY.md).

---
_This repository was created using the [Scaffold](https://getscaffold.dev/) project template_
