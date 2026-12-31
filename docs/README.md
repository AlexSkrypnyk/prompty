# Prompty documentation

These pages are for PHP developers who write command-line scripts with Prompty. For a first script, start with the [quick start](../README.md#quick-start), then pick the page that matches your task.

## Get Prompty

- [Install Prompty](installation.md): the Composer package, the editions of the class file and the signed checksums
- [Upgrade from 1.x to 2.x](../UPGRADING.md): what to change in a script written for 1.x

## Build a script

- [Widgets](widgets.md): `text`, `textarea`, `password`, `number`, `select`, `multiselect`, `suggest`, `path`, `confirm`, `pause` and the arguments they share
- [Output](output.md): notes, tables, boxes, your own styled lines, tasks and progress bars
- [Flows](flows.md): wizards with nested steps, conditions, step numbers, sections and step back
- [Answers](answers.md): environment variables, defaults, non-interactive mode, timeouts, transforms and validation

## Adjust and look up

- [Configuration](configuration.md): every option of `Prompty::configure()`, the keys they accept and the output target
- [Display](display.md): Unicode and ASCII, ANSI colors, long lists, long lines and the key legend
- [Plain mode](plain-mode.md): questions answered line by line, for screen readers and basic terminals
- [Methods](methods.md): results, version, banners, text helpers and other static methods

## Ship and test

- [Embed Prompty in a script](embedding.md): 1-file scripts, modules, updates and the starter script
- [Verify an embedded script](verifying.md): checks against a release, for you, your users and your CI
- [Test a script](testing.md): the PHPUnit trait that types keystrokes and captures output

## Work on Prompty

- [Contributing](../CONTRIBUTING.md): local setup, tests, the playground and the layout of these pages
- [Security](../SECURITY.md): how to verify a release and report a vulnerability
