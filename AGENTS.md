# pinch-backend — agent notes

Symfony 7.4 / PHP 8.4 on FrankenPHP. Read the meta repo's `AGENTS.md` first. Decisions and their reasons:
`docs/adr/` here and `../docs/adr/` in the meta repo. Ops how-to: `README.md` → *Operations*.

## Rules

- **Domain code is written test-first**: a failing test, the least code to pass it, then refactor.

## Current state

- **Layout** ([ADR 0007](docs/adr/0007-layers-inside-bounded-contexts.md)): `src/<Context>/{Domain,
  Application,Infrastructure,UI}`, namespaces `App\<Context>\<Layer>\…`. `Nutrition` is the domain model
  (`../docs/domain/domain-model.md`): aggregates `Food` (with `Measure`, `NutrientAmount`), `Meal` (with
  `Ingredient`, `Preparation`), `Nutrient`, and the `Nutrition` value object that does the calculations;
  a broken domain rule throws `RuleViolation`. `Platform` holds non-domain code, including the
  `IdGenerator` (UUID v7 via `symfony/uid`) and `Transaction` ports. Domain folders are per aggregate; use
  cases are plain classes with `__invoke`; Doctrine maps entities with attributes from
  `src/Nutrition/Domain`. `tests/` mirrors `src/`: Domain tests without the kernel, Infrastructure tests
  against the test DB, `UI/Http` tests with `WebTestCase`. One shared `migrations/`.
- **Ids** are UUID v7 strings passed into the Domain by the caller (`new Food($id, …)`); the Domain
  generates none, and tests use fixed ids. Mapped as Doctrine `guid` (Postgres `uuid`). The Domain can't
  use Doctrine Collections (deptrac), so to-many properties are `iterable` arrays that Doctrine wraps.
  Amounts are `numeric(10,3)`, held as strings and returned as `float`.
- **Schema**: migrations are its only source. They are hand-written, because the functional unique
  indexes, checks and composite foreign key can't be mapped. `doctrine:schema:validate` reports expected
  differences, and `migrations:diff` or `schema:create` would lose those constraints. Foreign keys use the default `NO ACTION`
  (DBAL reports it as a foreign-key violation; `RESTRICT` gives an unmapped SQLSTATE).
- **Routes** carry `#[Route('/api')]` at class level. `GET /api/hello` reports the database via
  `Platform\Application\DatabaseStatus` (a `SELECT 1`); `GET /api/health` is DB-free.
  `GET /api/meals` (id and name, by name) and `GET /api/meals/{id}` (calculated nutrition per serving and
  breakdown; `404 {"error":"Meal not found"}` for an unknown or malformed id) in
  `Nutrition\UI\Http\MealsController`.
- **CLI** (`UI/Cli`): `bin/console app:import-meals data/meals.json` fills a database with no Foods or
  Meals from the fixture file (throwaway seed data), in one transaction; it refuses a non-empty one.
- **Tooling** (inside the container): `composer test` (creates and migrates the test DB, then PHPUnit;
  Infrastructure and HTTP tests truncate Foods and Meals in `setUp`), `composer stan`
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
