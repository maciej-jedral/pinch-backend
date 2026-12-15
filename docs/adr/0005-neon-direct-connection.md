# 0005. Direct connection to Neon

- **Status:** Accepted (recorded retroactively on 2026-12-15)

## Context

Neon offers a direct connection string and a pooled one.

## Decision

The backend uses Neon's direct URI.

## Alternatives considered

- **Pooler** — not needed for short-lived connections from a single container, and migrations want a
  direct connection.

## Consequences

- One connection string for the app and for migrations.
