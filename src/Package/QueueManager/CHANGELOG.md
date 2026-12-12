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

- `max_attempts` option for AWS SQS queues
- Deferred queues consumed on application terminate (after the HTTP response is sent, or at the end of a CLI command), configured with `berlioz.queues.deferred.queues` and `berlioz.queues.deferred.time_limit`; memory queues are purged afterwards
- Debug activities for deferred queues and jobs (`Terminate` group)
- Queue factories for Redis, AMQP (DSN and/or explicit connection parameters), RabbitMQ and Null queues, registered by default; an `amqps://` DSN requires verified TLS (CA certificate and verification enabled) and fails before connecting otherwise; the RabbitMQ `management` options (`base_url`, `username`, `password`, `context`) require explicit credentials (broker credentials are never reused) and are validated before connecting

## [3.3.2] - 2026-10-25

_No changes in this release._

## [3.3.1] - 2026-10-16

_No changes in this release._

## [3.3.0] - 2026-09-24

### Fixed

- Resolve the queue manager only when collecting HTTP metrics, allowing applications without configured queues to handle requests while metrics are disabled or not requested

## [3.2.1] - 2026-09-11

_No changes in this release._

## [3.2.0] - 2026-07-02

### Added

- HTTP endpoint exposing queue metrics (`berlioz.queues.metrics`), opt-in and served by `QueueMetricsMiddleware` on a configurable path (default `/metrics/queues`), gated by a client IP allow-list and an optional bearer token, supporting `prometheus` and `json` formats; it never overrides an existing application route
- Reusable `QueueMetricsExporter` shared by the `queue:size` command and the HTTP endpoint; monitorable queues always expose `wait_time_seconds` / `delayed` (defaulting to `0` when the backend returns no value, e.g. an empty queue) so known series never disappear, while non-monitorable queues omit them

### Changed

- `berlioz:system` job handler is now opt-in via configuration
- The `prometheus` output of `queue:size` now includes `# HELP` / `# TYPE` metadata lines

### Fixed

- Escape queue name label values in the Prometheus output

### Security

- Disable the `berlioz:system` job handler by default and remove shell-string construction from job payloads (RCE)

## [3.1.1] - 2026-06-10

_No changes in this release._

## [3.1.0] - 2026-05-18

### Fixed

- Added a clear exception when no queue is configured to avoid runtime constructor crashes
- Fixed SQS queue factory handling when queue entries are arrays without explicit `name`
- Added explicit validation for required SQS queue URLs in queue factory configuration

## [3.0.0] - 2026-02-19

The version 3.0.0 marks the transition of the Berlioz Framework to a **Monorepo** structure.

Why this move?

- **Consistency:** Ensures all Berlioz components are tested and released together, preventing version mismatches.
- **Maintenance:** Simplifies the management of issues and pull requests by centralizing them in one place.
- **Better CI/CD:** Global testing ensures that a change in one package never breaks another.
