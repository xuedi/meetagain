# Developer Tooling

`bin/tools/` holds small Rust programs: guards that run on every commit, CLIs for talking to
services a deployment depends on, and `output-filter`, which turns the output of a `just` recipe
into one status line per task. They are built from source on your machine - no binaries are
committed.

```bash
just buildTools   # compile everything into bin/tools/bin/
just testTools    # run their test suite
```

`just install` already runs `just buildTools`, so a fresh clone that follows
[Getting Started](../getting-started.md) ends up with working guards.

!!! note "No Rust toolchain?"
    You can still work on the project. The hook scripts print a warning to stderr and let the
    commit through when a binary is missing - they never block you.

    If you would rather not see the warnings, delete the scripts you don't want from
    `bin/commit-hooks/`, or just `chmod -x` them - the dispatcher skips anything that isn't
    executable. That directory is gitignored and every file in it is a copy of
    `tests/config/commit-hooks/`, so nothing is lost and `just install` puts them back.

    Both routes also remove the check from `just test`, which runs the same chain. CI runs the
    guards regardless, so a deleted hook postpones the failure rather than avoiding it. Install
    [rustup](https://rustup.rs/) when you want them locally.

---

## The guards

Each runs as a numbered script in `bin/commit-hooks/`, which `bin/commit-hooks.sh` executes for
both the git pre-commit hook and `just test`. They scan the **whole tree** rather than just
the staged files, so a violation that arrived through a merge or a `--no-verify` commit is still
caught. A full scan takes single-digit milliseconds; `code-drift` takes a fraction of a second.

### `leak-guard` (slot 01)

Refuses to let three kinds of string leave the repository. It reads every text file in the tree,
whatever its name, and skips binary files and whatever `.gitignore` ignores.

**Credentials.** Regexes for shapes this project issues or consumes: its own access tokens,
payment-provider keys, PEM private-key headers, AWS access key ids, SendGrid and Mailgun keys,
GitHub tokens, `APP_SECRET` assignments, and connection DSNs carrying an inline password.

A finding prints the pattern name and the location and **never the matched text**:

```
config/Services.php:41: [aws-access-key-id] credential-shaped value (content withheld)
```

Echoing the value would put the key into your terminal, your scrollback and possibly a CI log.
When you hit one: remove the string **and rotate the key**. Anything that reached the working
tree has to be treated as compromised.

Test doubles sometimes have to be credential-shaped, because the client library validates the
shape before it will instantiate. For those, add one `ALLOW=path::pattern-name` entry in
`config/tools/leak-guard.dist` - it suppresses a single pattern at a single path, so every other
pattern still applies to that file. Do not exclude the file.

**Native dialogs.** The `native-dialog` pattern rejects a browser `confirm`, `alert` or `prompt` call in any file:
a confirmation is the confirm modal (see the frontend guide). Test fixtures whose script payloads call one carry an
`ALLOW` entry like a credential-shaped test double.

**Vocabulary.** A substring list a deployment can decide not to publish. The core repository
ships no such list; it comes from the private overlay described below.

`leak-guard --stdin` applies the same rules and exit codes to the text on stdin instead of the tree, so a
release text is checked with the word list that guards the code.

### `release-notes`

Not a guard: it turns commit subjects into the next version and the release text. `release-notes notes` reads
subjects from stdin plus the pull requests' labels and prints the version, then the body, sorted under headings by
the prefix of each subject (see [Contributing](../contributing.md), "Commit messages"). The opening paragraph per level and the size at which a
maintenance section folds are set in `config/tools/release-notes.dist`.

### `mermaid-guard` (slot 05)

Lints mermaid code blocks in markdown for syntax GitHub silently fails to render: unquoted
labels containing `"`, unknown diagram types, unclosed fences, empty blocks. Scans the roots in
`config/tools/mermaid-guard.dist`.

### `comment-guard` (slot 06)

Enforces the project's comment policy over PHP: comments are scarce by default, and one that is
not allowed by shape must be justified by a line in that repository's
`tests/importantCodeComments.txt`. Run `comment-guard --suggest` for ready-to-fill lines.
Twig, JavaScript and SCSS are out of its scope.

### `code-drift` (slot 06)

Reports PHP that has drifted from the [best practices](best-practices.md): classes too small to
have earned their file, the longest classes and methods, repositories injected into controllers,
services that are not `readonly`, inline fully-qualified class names, static methods, catch
blocks that log and rethrow, native SQL in repositories, class names that repeat their folder,
and logic folded into one `return`, arrow function body or array value. Production code only: `src/`, `plugins/*/src/` and `modules/*/src/`.

```bash
bin/tools/bin/code-drift              # every detector, top 10 rows each
bin/tools/bin/code-drift static 25    # one detector, top 25 rows
bin/tools/bin/code-drift --check      # what the commit hook runs
```

The hook fails on any finding, except the two informational lists (the longest code, and small
classes that inject something). A finding that is right in its context is kept with one line in
that repository's `tests/codeDriftAllow.txt`:

```text
raw-sql src/Repository/ImageLocationRepository.php::insertForType // DQL has no INSERT IGNORE
```

The path names one file; the optional symbol narrows the entry to the enclosing method, or the
injected repository for `repo-in-controller`. An entry that no longer matches anything fails the
hook too, so a renamed file takes its entry with it. Rules that cover a whole kind of class, such
as the name families of the filter and provider chains, live in `config/tools/code-drift.dist`.

---

## Skipping tests that already passed: `test-stamp`

A green `just test` records the working tree in `testPassing.lock` (gitignored, repo root). When
you commit afterwards, the pre-commit hook asks `test-stamp check` first. If no file has changed
since, it runs only the four guards and skips static checks and the test suites:

```text
Tests skipped - the tree matches testPassing.lock (just test to force)
Leak guard ...................................... OK
```

- **Content, not timestamps.** Every file is hashed with BLAKE3 together with its path and its
  executable bit. `touch`, staging and committing change nothing; editing a byte or losing a `+x`
  does. `.git/` is never read, so a partial commit leaves the stamp valid for the next one.
- **Which files count** is set in `config/tools/test-stamp.dist`. `SCAN_ROOTS` are walked with
  their repository's git ignore rules, `INCLUDE_IGNORED` pulls back ignored files that still
  change a result (the installed hooks, `.env.local`, the enabled-plugin lists), `EXCLUDE` drops
  prefixes only an always-running guard checks. `test-stamp files` prints the full list.
- **The guards always run.** `docs-guard` and `mermaid-guard` look at staged markdown only, which a
  green `just test` says nothing about. `ALWAYS_RUN` names the hooks that run on a fresh stamp.
- **A stale stamp says why:** the hook lists up to ten changed, added or removed paths, runs the
  whole chain and, when it passes, writes a new stamp.
- **Edits during a run are never stamped.** The fingerprint is taken before the first hook and
  compared again after the last one; if they differ, no stamp is written.
- **`just test` always runs everything**, and so does a clone without the built binary.
- **A second stamp** (`test-stamp --config test-stamp-modules`) fingerprints only what shapes the module
  test database, narrowed by the `ONLY` globs in `config/tools/test-stamp-modules.dist`. `just testModules`
  rebuilds that database when it goes stale and skips the build otherwise.

The stamp proves what the hooks always proved: that the *working tree* passed. Neither checks the
staged snapshot on its own.

### Turning a green tree into a record of committed content

The stamp describes a working tree, which keeps changing. The post-commit hook (`.githooks/post-commit`) runs
`test-stamp record`: when the stamp still matches and every `SCAN_ROOTS` entry is clean against its `HEAD`, it
writes a record into `RECORDS_DIR`, named after the git tree id of each root. A partial commit, or green files left
uncommitted, records nothing. A tree id hashes content only, so a merge that leaves the files as they were has the
same one, and `test-stamp passed <checkout>` finds the record from any checkout of that content - a build that wants
to skip a test run asks it. `RECORDS_KEEP` bounds the folder. A tree id cannot see ignored files such as
`vendor/`, so `just test` also fails when `composer install --dry-run` would change anything: a green run is a run
on exactly the packages `composer.lock` names.

---

## Quieter recipes with `output-filter`

Every recipe line runs through `output-filter`: the justfile's `set shell` points at
`bin/just-shell`, which falls back to a plain shell until the binary is built. Commands that have
a label print one line per task instead of the command and its output:

```text
Install Composer packages ....................... OK   3s
Compile assets .................................. OK   3s
Run migrations .................................. FAILED

the full log of what failed can be found here: justFail.log
```

- **Everything without a label runs untouched**, so recipes whose output is the point - the
  tests, `just app ...`, a database query - look as they always did. A command with no rule gets a
  `$ command` heading and is recorded in the gitignored `output-filter.unknown.json`, ready to be
  labelled.
- **Rules live in `config/tools/output-filter.dist.json`.** `rules` give a `label` to a list of
  `commands`, `fold` merges a command silently into the line before it, `ignore` runs a command
  untouched without a heading, and `aliases` shorten the expanded `PHP` and `DOCKER` prefixes the
  patterns are written in. `*` matches anything and the longest matching pattern wins. A gitignored
  `output-filter.local.json` next to it can add your own. `output-filter --check` validates both.
- **`just test` and the pre-commit hook print one line per hook.** `bin/commit-hooks.sh` runs each
  script in `bin/commit-hooks/` through the same shim. `just check` and `just testUnit` still show
  their full output when you run them directly.
- **When a step fails**, the run stops where just stops, and `justFail.log` in the repo root holds
  the failed command and its full output.
- **`just debug=1 <recipe>`** shows every command and its full output again.

---

## Configuration

Every tool reads config from the repo root, in two layers:

| File                          | Committed | Holds                                                |
|-------------------------------|-----------|------------------------------------------------------|
| `config/tools/<name>.dist`    | yes       | Rules and non-secret defaults. **Required.**         |
| `config/tools/<name>.local`   | no        | Optional overlay: credentials and private rules      |

The merge rule: **list keys concatenate `.dist` then `.local`; scalar keys take `.local` and
fall back to `.dist`.** So an overlay adds a scan root or a pattern instead of replacing the
public set, while still being able to override a single number or URL.

A missing `.dist` is an error (exit code 2). A missing `.local` is normal - every tool runs on
its `.dist` alone, and the operator CLIs simply report which credential key is unset.

Never put a credential in a `.dist`. That is what the overlay is for.

### Masked output

`api` and `bugsink` read from a live deployment, so their answers can contain personal data. By default they print
`(masked)` in its place:

- **`bugsink`** keeps the exception, files, lines and source, and masks every variable value plus the quoted values,
  addresses, IPs, query strings and long tokens in a message.
- **`api`** prints public and technical endpoints in full. From any other endpoint it prints only the fields listed in
  `bin/tools/api/src/masking.rs`, so a new endpoint or field stays masked until somebody adds it. Requests are sent
  unchanged.

`MASKED=0` in the tool's `.local` prints everything. The environment variable `TOOLS_MASKED=1` wins over that setting
and can only turn masking on; set it wherever output is recorded or passed on. One line on stderr says which version
was printed, and stdout stays clean for a pipe.

!!! warning "`.local` files are hand-maintained and unbacked"
    Nothing generates them and nothing else holds their values, so anything you put in one
    belongs in a password manager as well. To set one up, copy the `.dist` and fill in the keys
    you need - or write only the lines that differ, since the rest falls back to the `.dist`.
    `output-filter` keeps the same two layers as JSON: `output-filter.dist.json` and the
    gitignored `output-filter.local.json`.

---

## Adding a tool

1. Create `bin/tools/<name>/` with a `Cargo.toml` that inherits `version` and `edition` from the
   workspace, and depends on `toolconfig.workspace = true` if it needs config.
2. Add the crate to `members` in `bin/tools/Cargo.toml`.
3. Add `config/tools/<name>.dist`, documenting every key; leave credential keys empty.
4. `just buildTools` picks it up - the recipe installs every crate that has a
   `bin/tools/<name>/src/main.rs`.

A new guard also needs a script in `tests/config/commit-hooks/`; copy
`01-leak-guard.bash` for the missing-binary warning and the failure banner.
