# 0002. FrankenPHP with a hand-rolled multi-stage Dockerfile

- **Status:** Accepted (recorded retroactively on 2026-12-15)

## Context

The backend needs one image definition for local development and production.

## Decision

The app runs on FrankenPHP. One hand-written `Dockerfile` with stages `base → dev → prod`.

## Alternatives considered

- **`dunglas/symfony-docker` starter** — ships pre-wired Xdebug and devcontainer tooling that is not needed.
- **Separate `Dockerfile.prod`** — two files drift.

## Consequences

- Dev and prod share the `base` stage.
- The `dev` stage does not bake in `vendor/`; it comes from the bind mount
  ([meta ADR 0002](../../../docs/adr/0002-docker-only-local-development.md)).
