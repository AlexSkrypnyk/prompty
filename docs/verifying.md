# Verify an embedded script

Use this page to check the Prompty code in a script against a release. It also has the snippets that set up the check for your users and your CI. To embed the code first, see [Embed Prompty in a script](embedding.md).

## The start marker

Embedded code is too long to review in a diff, so `embed.php` can check it for you. Embedding records what it wrote as 6 attributes on the start marker line:

```php
// @embed-start class=Prompty version=2.0.0 mode=min modules=base,tasks,table-box sha256=f9a6c847...d278f embedder=46232669...8a747
```

| Attribute  | Value                                                                                                 |
|------------|-------------------------------------------------------------------------------------------------------|
| `class`    | The name of the embedded class.                                                                       |
| `version`  | The class's `VERSION` constant: a release tag, `development` for an unreleased copy, or `unknown` when the class has none. |
| `mode`     | `min`, or `compact` for an embed made with `--compact`.                                               |
| `modules`  | The embedded [modules](embedding.md#modules), separated by commas.                                                |
| `sha256`   | The SHA-256 of the code between the start marker line and the end marker line.                       |
| `embedder` | The SHA-256 of the `embed.php` that did the embedding.                                                |

Re-embedding rewrites the whole line. The same `Prompty.php`, `embed.php`, mode and modules always produce the same code, so `--check` can build the code again and compare it.

## Check a script

To check that the embedded code still matches its marker:

```bash
php embed.php --check my-script.php
```

To also check the code against a release, download `embed.php`, `Prompty.php` and `SHA256SUMS` from the release the marker names into 1 directory. `--check` trusts `SHA256SUMS` as given, so verify its signature first, as in [Verify a download](installation.md#verify-a-download). Then run the downloaded `embed.php`:

```bash
php embed.php --check my-script.php --sums SHA256SUMS
```

`--check` compares `embed.php` and `Prompty.php` with `SHA256SUMS`. When both match, it builds the code again from the mode and the modules in the marker, and compares it with the embedded code byte by byte. A rebuild works for any set of modules. If `Prompty.php` is in another directory, point `--source` at it.

`--check` prints `OK` or `FAIL` for each comparison. It exits with `0` when all of them pass and with `1` when any fails. Without `--sums`, it also prints `NOT VERIFIED AGAINST A RELEASE`. It reads Windows line endings as Unix ones.

## Snippets for your repository

After every embed into a script, `embed.php` prints 3 snippets for the script's repository. It fills in the script's path and the repository's GitHub remote, and lists any placeholder it couldn't fill. The `--stdout`, `--payload` and `--check` modes print no snippets. For `my-script.php` outside a git repository, the snippets look like the following ones.

### README section

A README section that shows your users how to verify the script:

````markdown
## Verifying my-script.php

`my-script.php` runs on your machine with your permissions, so check that the file you downloaded is the one this repository built. Each release includes a build attestation for `my-script.php`. GitHub Actions signs it and ties it to the commit and workflow run that built the file.

To verify the file with the [GitHub CLI](https://cli.github.com):

```bash
curl -fsSL https://github.com/<owner>/<repo>/releases/latest/download/my-script.php -o my-script.php
gh attestation verify my-script.php --repo <owner>/<repo> && php my-script.php
```

`gh attestation verify` fails when the file changed after the build or came from another repository's workflows. The script then doesn't run.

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

### Publish workflow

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

### Pull request check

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

The job passes only for a script embedded from a release. Re-embed from the release you want to pin, and commit the new marker line with it. If you copied this job before 2.0, copy it again. The older job doesn't download `Prompty.php`, which the check needs.
