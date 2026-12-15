# 0004. TLS terminated in the app container

- **Status:** Accepted (recorded retroactively on 2026-12-15)

## Context

The API needs HTTPS. FrankenPHP is already a Caddy server.

## Decision

`SERVER_NAME=api.pinchapp.fyi` makes Caddy obtain a Let's Encrypt certificate and serve 80/443; certificates
live in the `caddy_data` volume. Port 8000 is closed in production.

## Alternatives considered

- **A separate reverse proxy** — one more moving part.
- **Cloudflare** — one more service and DNS dependency.
- **Keeping port 8000 open as a raw-IP fallback** — a second front door.

## Consequences

- One front door, one process.
- Losing the `caddy_data` volume means re-issuing certificates.
