# 0001. Plain Symfony controllers

- **Status:** Accepted (recorded retroactively on 2026-12-15)

## Context

The API needs an HTTP layer. API Platform generates one from Doctrine entities.

## Decision

HTTP endpoints are plain Symfony controllers. Routes carry `#[Route('/api')]` at class level.

## Alternatives considered

- **API Platform** — its resource = entity shortcut ties the HTTP API to persistence and fights a layered
  domain model.

## Consequences

- Every endpoint is written by hand: more code, full control over the API shape.
