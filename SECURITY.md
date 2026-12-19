# Security Policy

## Reporting a vulnerability

Please do **not** open a public issue for security reports.

Use [GitHub private vulnerability reporting](https://github.com/Goopil/laravel-redis-sentinel/security/advisories/new)
to submit a report confidentially. You will receive an acknowledgment within **5 business days**,
followed by an assessment and, when applicable, a fix and a coordinated advisory.

When reporting, please include:

- Package version and the Laravel / PHP / phpredis versions in use
- Redis or Valkey server version
- A minimal reproduction (config excerpt and code path) if possible
- Any known workaround

## Scope

Of particular interest for this package:

- Credential or TLS configuration leakage (logs, exceptions, events)
- Weakened TLS verification for Sentinel or data connections
- Cache poisoning or key-prefix confusion through node address caching
- Retry/replay of non-idempotent commands in a way that corrupts data

Issues in Laravel framework internals or in the phpredis extension itself should be
reported upstream; we will help route and track them.

## Supported versions

Only the latest `1.x` release receives security fixes.

| Laravel | PHP            | Security fixes until |
| ------- | -------------- | -------------------- |
| 13.x    | 8.3 – 8.6      | March 2028           |
| 12.x    | 8.2 – 8.5      | February 2027        |
| ≤ 11.x  | ≤ 8.4          | End of life, not supported |
