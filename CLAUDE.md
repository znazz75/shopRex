# shopRex

Online shop in plain PHP and MySQL: storefront, back office and command line,
in English, German, French, Spanish, Dutch and Polish. No framework, no Composer, no npm, no build
step.

Claude Code loads this file in every session, and with it the two files below.
Other assistants: open and read both before changing anything.

- @claude_architecture.md - how the code is built and which rules apply
- @claude_takeover.md - local test shop, working steps, where a change goes,
  traps, and what never to do without asking

## Always

- `php -l` on every PHP file you touch, then `tests/phpdoc.php`, `tests/cli.php`,
  `tests/web.php`, `tests/catalog.php`, `tests/accessibility.php`,
  `tests/parallel.php`, `tests/business.php` and `tests/shops.php`. Look at layout and JavaScript in a browser, and use
  what you built with the keyboard only.
- New texts go into all six files in `lang/`.
- Every change goes into `CHANGELOG.md` under the version that isn't published
  yet. The version itself is only raised for a release (CONTRIBUTING.md).
- Never commit `config/installed.php`. Never work on a shop with real orders.

Keep this file short. Rules for the code belong in claude_architecture.md,
lessons learned in claude_takeover.md.
