# Contributing

Thanks for helping! The most valuable contributions here are **dictionary terms** and **real search phrases** that are parsed wrongly.

## Getting started

```bash
git clone https://github.com/brkgltmrk/turkish-search-intent.git
cd turkish-search-intent
composer install && npm install
composer test && npm test     # PHPUnit and node:test
composer lint && npm run lint # PHP-CS-Fixer (dry run) and ESLint
```

## Adding terms

1. Edit the JSON file in `data/` (write terms in natural Turkish; they are folded when loaded).
2. Add at least one case to `fixtures/cases.json`. Both the PHP and the JavaScript suites run every case, so the two ports stay identical.
3. If a term could reasonably mean two things, leave it out: this library prefers `null` to a wrong guess.

## Changing the parser

The algorithm exists twice: `src/IntentParser.php` and `js/src/core.js`. A change to one must be mirrored in the other in the same pull request. Add tests for edge cases: empty input, Turkish upper/lower case (`İ`, `I`, `ı`, `i`), emoji and very long text.

## Pull requests

- Open an issue first for anything bigger than a bug fix or new terms.
- Run both test suites and both linters; CI runs them on PHP 8.1–8.4 and Node.js 20, 22 and 24.
- Add a line to the `Unreleased` section of `CHANGELOG.md`.

Security issues: please see [SECURITY.md](SECURITY.md) instead of opening a public issue.
