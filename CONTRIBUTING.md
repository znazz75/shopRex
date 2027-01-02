# Contributing to shopRex

Thanks for considering a contribution. shopRex is a plain-PHP starting point
meant to stay small and dependency-free, so the bar for new code is "does
this belong in a framework everyone extends" rather than "is this useful to
my shop specifically."

## Before you start

For anything beyond a small fix, open an issue first describing what you
want to change and why - it saves everyone a rewritten PR. Bug fixes,
docs corrections, and translations don't need this step.

## Development setup

1. Fork and clone the repo.
2. `php -S localhost:8000` from the project root, point it at a local MySQL/MariaDB instance, and run the installer (see [Setup](README.md#setup) in the README).
3. `sql/seed_demo.sql` (offered by the installer) gives you sample products/categories to work against.

## Guidelines

- **Libraries are the exception.** The project runs without Composer and npm.
  A library needs a good reason, no dependencies of its own, a license that
  allows commercial use, and is included in the repository, never loaded from
  another server. See [docs/LIBRARIES.md](docs/LIBRARIES.md).
- **Match the existing style**: small classes without a framework, prepared
  statements for all queries, `__()` for any user-facing string (see
  [Languages](README.md#languages) - the six files in `lang/` all
  need the new keys), CSRF protection on every state-changing form
  (`csrfField()` / `requireCsrf()`).
- **Write comments for somebody who is just starting**, in English: every class
  and function gets a sentence on what it does and what it is for. In a longer
  function, comments explain the steps and the reason for them.
  New to PHP, MySQL or JavaScript? [docs/CODE_GUIDE.md](docs/CODE_GUIDE.md)
  follows a page through the code and explains the techniques used.
- **Describe parameters and return values** with `@param` and `@return`
  (`@var` for properties and the variables of a view, JSDoc in JavaScript), so
  that editors like PhpStorm can complete code and warn about mistakes. Arrays
  need their content: `string[]`, `array<string, int>` or
  `array{name: string, price: float}`. `php tests/phpdoc.php` finds what is
  missing, descriptions included, and needs no database.
- **Security-sensitive areas** - authentication, file uploads, payment
  handling, admin access control - get extra scrutiny; explain your
  reasoning in the PR description.
- **Update the README** alongside any behavior change it documents, in all
  six languages (`README.md` and `README.de.md`, `.fr.md`, `.es.md`, `.nl.md`, `.pl.md`). This project treats the README as the spec.
- Lint your PHP before submitting: `php -l path/to/file.php` on every file
  you touched, and run the [tests](#tests).
- **Keep the command line complete**: a new function in the back office needs
  a command in `src/Cli/Commands/` too.

## Tests

```bash
SHOPREX_TEST_DB_USER=root SHOPREX_TEST_DB_PASS=secret php tests/cli.php
SHOPREX_TEST_DB_USER=root SHOPREX_TEST_DB_PASS=secret php tests/web.php
SHOPREX_TEST_DB_USER=root SHOPREX_TEST_DB_PASS=secret php tests/catalog.php
SHOPREX_TEST_DB_USER=root SHOPREX_TEST_DB_PASS=secret php tests/accessibility.php
SHOPREX_TEST_DB_USER=root SHOPREX_TEST_DB_PASS=secret php tests/parallel.php
SHOPREX_TEST_DB_USER=root SHOPREX_TEST_DB_PASS=secret php tests/business.php
```

`tests/cli.php` copies the project to a temporary folder, installs it into a
new database (`shoprex_test_<random>`), runs every command and removes both
again. Your own shop is not touched and no email is sent. The database user
must be allowed to create databases. The test also fails when a command is
not covered, the language files have different keys, the version numbers
differ or a database update doesn't lead to the same tables as a new
installation.

`tests/web.php` does the same over HTTP, the way visitors use the shop. It
starts [Mailpit](https://mailpit.axllent.org) and a stand-in for PayPal and
Stripe on free local ports and checks every email that arrives; set
`SHOPREX_TEST_MAILS=folder` to keep the emails and look at them.
`tests/catalog.php` covers search, filters, categories, options, images and the
product lists the same way, `tests/parallel.php` what several people do at the
same moment and double clicks, and `tests/accessibility.php` looks through the
HTML of about 100 pages. `tests/business.php` is about what a shop can switch
on: more payment methods, sales abroad, companies, newsletter and license keys.
All six can run at the same time.

## Accessibility

Everything has to work for people who can't see the page or don't use a mouse
(WCAG 2.2, level AA). `tests/accessibility.php` finds missing names, labels,
headings and references. Please try by hand what it can't see:

- Put the mouse away: reach and use the new function with Tab, Enter, Space,
  the arrow keys and Escape. You always see where you are.
- Zoom to 400 % or make the window 320 px wide: nothing is cut off.
- Dragging and hovering are fine as a second way, never as the only one.
- Color alone says nothing: add a word or a sign.

The helpers are described in
[claude_architecture.md](claude_architecture.md#accessibility).

## Adding a language

See [Languages](README.md#languages) - drop `lang/xx.php` with the
same keys as `en.php`, no code changes required. These are always welcome.

## Versioning

shopRex counts in steps of `0.01` instead of using semantic versioning:
**every release raises the version by `0.01`** (`3.18` → `3.19`), a
whole-number jump (3.00, 4.00, 5.00) marks a new architecture. Single changes
and pull requests don't raise it: they are collected under the next version in
the [changelog](CHANGELOG.md) until that version is published.

The number is in four places, and `tests/cli.php` fails if they differ:
[VERSION](VERSION), `SHOPREX_VERSION` in `config/config.php`, the newest
heading of the changelog, and the badge at the top of all six READMEs.

To publish a release:

1. Set the version in those places and date the changelog entry.
2. All seven tests pass on your computer. On GitHub they only run if you start them
   (Actions → Tests), e.g. to try the oldest PHP version and MariaDB.
3. Tag the commit `vX.XX` and push the tag, then create a
   [release](../../releases) from it with the notes.

**Databases:** from 5.00 on, a release that changes the tables ships
`sql/upgrade-X.XX.sql`, applied under Admin → Database update, and is otherwise
additive. Shops from before 5.00 can't be updated; neither their database nor
their folder structure is supported.

## Reporting security issues

Please don't open a public issue for a vulnerability, see [SECURITY.md](SECURITY.md).

## Pull requests

- Keep PRs focused - one feature/fix per PR.
- Describe what changed and why in the PR description; link the issue if
  there is one.
- Make sure `php -l` passes on every changed file, all six tests pass and the
  relevant flow still works end-to-end in a browser.
