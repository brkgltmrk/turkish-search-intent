# Security Policy

## Supported versions

Only the latest `0.x` release receives fixes.

## Reporting a vulnerability

Please **do not** open a public issue. Use GitHub's private vulnerability reporting instead:
[Report a vulnerability](https://github.com/brkgltmrk/turkish-search-intent/security/advisories/new).

Include a description, the affected version and, if possible, a minimal reproduction. You should get a first reply within 7 days. Once a fix is released, the advisory will be published with credit to the reporter unless you prefer otherwise.

## Notes for users

- The parser only reads its own dictionaries and never evaluates input. Inputs longer than 1 000 characters or 32 words are rejected before any matching work.
- `IntentParser::fromDirectory()` trusts the directory you give it; do not point it at files that users can upload.
