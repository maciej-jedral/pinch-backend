# pinch-backend — agent notes

Symfony 7.4 / PHP 8.4 on FrankenPHP. Read the meta repo's `AGENTS.md` first. Decisions and their reasons:
`docs/adr/` here and `../docs/adr/` in the meta repo. Ops how-to: `README.md` → *Operations*.

## Rules

- **Domain code is written test-first**: a failing test, the least code to pass it, then refactor.

## Current state

- **Layout** ([ADR 0007](docs/adr/0007-layers-inside-bounded-contexts.md)): `src/<Context>/{Domain,
  Application,Infrastructure,UI}`, namespaces `App\<Context>\<Layer>\…`. `Nutrition` is the domain model
  (`../docs/domain/domain-model.md`), still empty; `Platform` holds non-domain code. Domain folders are per
  aggregate; use cases are plain classes with `__invoke`; Doctrine maps entities with attributes from
  `src/Nutrition/Domain`. `tests/` mirrors `src/`: Domain tests without the kernel, Infrastructure tests
  against the test DB, `UI/Http` tests with `WebTestCase`. One shared `migrations/`.
- **Routes** carry `#[Route('/api')]` at class level. `GET /api/hello` reports the database via
  `Platform\Application\DatabaseStatus` (a `SELECT 1`); `GET /api/health` is DB-free.
- **Tooling** (inside the container): `composer test` (PHPUnit, creates the test DB), `composer stan`
  (phpstan level 8), `composer deptrac` (layer, library and context rules in `deptrac.yaml`; a library is
  usable only once a layer collects it and a rule allows it), `composer cs-check` / `cs-fix`
  (php-cs-fixer).
- **Pipeline** — `.github/workflows/deploy.yml`: PR → `check` (cs-check, stan, deptrac, test); push to
  `main` → `check` → `build` (arm64 `prod` image → GHCR `sha-<sha>` + `latest`) → `deploy` (SSH as `ubuntu`, write
  `/opt/pinch/{compose.yml,.env}`, `pull`, `doctrine:migrations:migrate`, `up -d`, smoke test). Secrets in
  the GitHub `production` environment. `main` has a GitHub ruleset (no bypass): PR required, `Lint,
  analyse, test` must pass. `.github/workflows/code-review.yml` runs the AI reviewer (meta
  `AGENTS.md`); its rules for this repo: `.github/review-rules.md`.
- **Rollback** = re-run an older run's `deploy` job only, never all jobs. Code only: write
  expand/contract migrations.
- **Production** — TLS by Caddy in the container (`SERVER_NAME=api.pinchapp.fyi`, certs in `caddy_data`),
  80/443 only. Database is Neon via its direct URI. No container healthcheck: never poll an endpoint that
  touches the database (Neon free compute must scale to zero).
