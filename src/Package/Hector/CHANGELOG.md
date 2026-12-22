# Change Log

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Invalidate the ORM schema cache after each successful migration or rollback, except during dry runs.

## [3.5.1] - 2026-12-12

_No changes in this release._

## [3.5.0] - 2026-12-01

_No changes in this release._

## [3.4.0] - 2026-11-24

### Changed

- Require HectorORM 1.5 or later, the first version supporting PDO connection options

### Added

- Support constant names (e.g. `PDO::ATTR_TIMEOUT`) as attributes of `hector.options`
- Support list format `[{attribute, value}]` for `hector.options`
- Declare `username`, `password` and `options` in default configuration

## [3.3.2] - 2026-10-25

_No changes in this release._

## [3.3.1] - 2026-10-16

_No changes in this release._

## [3.3.0] - 2026-09-24

_No changes in this release._

## [3.2.1] - 2026-09-11

_No changes in this release._

## [3.2.0] - 2026-07-02

### Added

- Copy-to-clipboard buttons on debug console SQL queries (raw and with interpolated values)
- Detection and highlighting of duplicate SQL queries in the debug console
- Configurable debug thresholds via `hector.debug` (`slow_query`, `very_slow_query`, `duplicate_threshold`)
- Database migrations support with `hector:migrate`, `hector:migrate:down` and `hector:migrate:status` commands

### Changed

- Slow-query detection now uses absolute, configurable thresholds instead of a per-request average
- `HectorSection` now accepts a single `Logger` (the variadic constructor argument has been removed)
- Bumped `hectororm/hectororm` requirement to `^1.4`

## [3.1.1] - 2026-06-10

_No changes in this release._

## [3.1.0] - 2026-05-18

### Fixed

- Fixed restoration of internal loggers in `HectorSection::__unserialize()`
- Updated `HectorException::typesConfig()` to use a safe non-late-static constructor return

## [3.0.0] - 2026-02-19

The version 3.0.0 marks the transition of the Berlioz Framework to a **Monorepo** structure.

Why this move?

- **Consistency:** Ensures all Berlioz components are tested and released together, preventing version mismatches.
- **Maintenance:** Simplifies the management of issues and pull requests by centralizing them in one place.
- **Better CI/CD:** Global testing ensures that a change in one package never breaks another.
