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

### Added

- SMTP transport encryption with `encryption` argument (`SmtpEncryption` enum or string): `starttls` (mandatory
  STARTTLS, without plaintext fallback) and `tls` (implicit TLS)
- SMTP transport `context` argument, to give stream context or stream context options (e.g. `ssl.cafile`)
- SMTP transport `timeout` argument, now also applied to reads

### Deprecated

- Argument `$options` of `Smtp::__construct()`, use named argument `$timeout` instead; it will be removed in 4.0

### Security

- SMTP transport no longer discloses Bcc recipients in message headers, they are kept in the envelope only
  (GHSA-3cwp-w36j-c8j6)

## [3.3.2] - 2026-10-25

_No changes in this release._

## [3.3.1] - 2026-10-16

_No changes in this release._

## [3.3.0] - 2026-09-24

### Security

- Use cryptographically secure randomness for MIME boundaries and attachment Content-IDs, preserving their existing formats

## [3.2.1] - 2026-09-11

_No changes in this release._

## [3.2.0] - 2026-07-02

### Fixed

- Add explicit nullable types to parameters with `null` default to fix PHP 8.4 implicit nullable deprecation

### Security

- Reject CR/LF in subject, address display name and bulk headers to prevent email header injection
- Always encode MIME headers (subject, address display name) with a deterministic `UTF-8` charset instead of `mb_detect_encoding()`

## [3.1.1] - 2026-06-10

_No changes in this release._

## [3.1.0] - 2026-05-18

### Changed

- Make reserved headers check case-insensitive in `Mail::addHeader()` and `Mail::setHeaders()` (RFC 5322)

### Fixed

- Fix `Address::__toString()` TypeError when mail property is not set
- Fix null pointer error in `Smtp::send()` and `PhpMail::send()` when no sender address is defined
- Fix `Mail::getHtml()` minification having no effect due to `pcre.recursion_limit` being restored before `preg_replace`
- Fix Windows detection in `Mail::getHtml()` using `PHP_OS_FAMILY` instead of unreliable `PHP_OS == 'WIN'`
- Fix SMTP transport using `EHLO` instead of `HELO` for proper AUTH extension support (RFC 4954)
- Fix `Smtp::write()` treating zero-length writes as errors by using strict `=== false` check on `fwrite`
- Fix `Smtp::get()` not consuming multi-line SMTP responses, causing protocol desynchronization
- Fix `Smtp::__destruct()` potentially throwing an exception causing a fatal error
- Fix `PhpMail` leaking Bcc addresses in headers sent to recipients
- Fix MIME boundary generation including a spurious `--` prefix, producing malformed multipart messages
- Fix header injection vulnerability by rejecting CR/LF characters in `Mail::addHeader()`

## [3.0.0] - 2026-02-19

The version 3.0.0 marks the transition of the Berlioz Framework to a **Monorepo** structure.

Why this move?

- **Consistency:** Ensures all Berlioz components are tested and released together, preventing version mismatches.
- **Maintenance:** Simplifies the management of issues and pull requests by centralizing them in one place.
- **Better CI/CD:** Global testing ensures that a change in one package never breaks another.
