# Change Log

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.5.1] - 2026-12-12

_No changes in this release._

## [3.5.0] - 2026-12-01

_No changes in this release._

## [3.4.0] - 2026-11-24

### Security

- `nl2p` filter escapes its input before adding paragraph and line break markup, like Twig `nl2br`
  (GHSA-543h-rf5x-cc4g); HTML passed to the filter is now escaped unless marked safe upstream (e.g. `|raw`)

### Fixed

- Twig debug console template no longer uses the `spaceless` filter, deprecated since Twig 3.12
- `date_format` filter accepts any `DateTimeInterface`, `DateTimeImmutable` no longer throws a `TypeError`
- `path()` keeps the routing exception as previous exception of the Twig `RuntimeError`
- `path_exists()` accepts a `RouteAttributes` object, like `path()`
- `entrypoints()` with the `preload` option now preloads every rendered file, not only the first one
- `entrypoints()` no longer preloads files when the `preload` option is `false`
- `preload()` always sends the `Link` preload header (once per link and response) and no longer sets
  `h2pushes[...]` cookies, the HTTP/2 Server Push cache is removed
- `asset()` reports `No manifest file` instead of `No entry points file` when no manifest is configured

### Deprecated

- `preload()` parameter `nopush`, HTTP/2 Server Push is no longer supported by browsers
- `AssetRuntimeExtension::H2PUSH_CACHE_COOKIE` constant and `AssetRuntimeExtension::setCookie()` method, no longer used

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

- Copy-to-clipboard buttons on template and name values in debug console Twig page

### Fixed

- Twig profile detail modal now reuses the shared debug console detail mechanism, restoring interactive components (copy buttons) in the modal
- Removed a leftover `console.log` from the Twig debug console template

## [3.1.1] - 2026-06-10

_No changes in this release._

## [3.1.0] - 2026-05-18

### Fixed

- Updated `TwigException` factories to use safe non-late-static constructor returns

## [3.0.0] - 2026-02-19

The version 3.0.0 marks the transition of the Berlioz Framework to a **Monorepo** structure.

Why this move?

- **Consistency:** Ensures all Berlioz components are tested and released together, preventing version mismatches.
- **Maintenance:** Simplifies the management of issues and pull requests by centralizing them in one place.
- **Better CI/CD:** Global testing ensures that a change in one package never breaks another.
