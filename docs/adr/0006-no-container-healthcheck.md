# 0006. No container healthcheck

- **Status:** Accepted (recorded retroactively on 2026-12-15)

## Context

Neon's free compute (100 CU-hours/month) scales to zero only when the database is idle
([meta ADR 0005](../../../docs/adr/0005-neon-free-tier-postgres.md)).

## Decision

The production container has no `HEALTHCHECK`. The deploy smoke test is the gate. `GET /api/health` is a
database-free liveness probe, safe to poll.

## Alternatives considered

- **`curl /api/hello` every 30 s** — it runs `SELECT 1` around the clock, so Neon never scales to zero and
  the monthly compute runs out mid-month.

## Consequences

- Nothing restarts an unhealthy container automatically.
- Anything that polls must use `/api/health`, never an endpoint that touches the database.
