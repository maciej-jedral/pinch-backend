# pinch-backend — agent notes

Symfony 7.4 / PHP 8.4 on FrankenPHP. Read the meta repo's `AGENTS.md` first. Decisions and their reasons:
`docs/adr/` here and `../docs/adr/` in the meta repo. Ops how-to: `README.md` → *Operations*.

## Current state

- **Routes** carry `#[Route('/api')]` at class level. `GET /api/hello` runs `SELECT 1`; `GET /api/health`
  is DB-free.
- **Tooling** (inside the container): `composer test` (PHPUnit, creates the test DB), `composer stan`
  (phpstan level 8), `composer cs-check` / `cs-fix` (php-cs-fixer).
- **Pipeline** — `.github/workflows/deploy.yml`: PR → `check`; push to `main` → `check` → `build` (arm64
  `prod` image → GHCR `sha-<sha>` + `latest`) → `deploy` (SSH as `ubuntu`, write
  `/opt/pinch/{compose.yml,.env}`, `pull`, `doctrine:migrations:migrate`, `up -d`, smoke test). Secrets in
  the GitHub `production` environment, except the repository secrets `DOCKERHUB_USERNAME`/`DOCKERHUB_TOKEN`:
  CI pulls Docker Hub images (test Postgres, Dockerfile bases) logged in as the user. `main` has a GitHub
  ruleset (no bypass): PR required, `Lint, analyse, test` must pass. `.github/workflows/code-review.yml`
  runs the AI reviewer (meta `AGENTS.md`); its rules for this repo: `.github/review-rules.md`.
- **Rollback** = re-run an older run's `deploy` job only, never all jobs. Code only: write
  expand/contract migrations.
- **Production** — TLS by Caddy in the container (`SERVER_NAME=api.pinchapp.fyi`, certs in `caddy_data`),
  80/443 only. Database is Neon via its direct URI. No container healthcheck: never poll an endpoint that
  touches the database (Neon free compute must scale to zero).
