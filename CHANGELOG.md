# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0] - 2026-12-14

### Added

- PHP `IntentParser` and `Intent`: turns Turkish searches into `{platform, genre, type, sort}`; returns `null` for unknown words or conflicting values.
- JavaScript port (`turkish-search-intent`, `turkish-search-intent/core`) with the same behaviour.
- Dictionaries in `data/`: 11 platforms, 19 genres, 2 types, 3 sort orders, filler words and per-field suffixes.
- `withTerms()` / `withFillers()` to extend a parser at runtime; conflicting terms are rejected when a parser is built.
- Shared `fixtures/cases.json` that both test suites run against.

[Unreleased]: https://github.com/brkgltmrk/turkish-search-intent/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/brkgltmrk/turkish-search-intent/releases/tag/v0.1.0
