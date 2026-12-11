# Changelog

## v0.1.0 — 2026-12-10

- Add `Rawdog\rawdog()` to construct native Laravel expressions without facade dispatch or connection resolution.
- Reject additional binding arguments instead of silently discarding them.
- Add SQL/binding compatibility tests, an isolated benchmark, and Laravel 12/13 CI coverage.
