# pinch-backend — agent notes

Symfony 7.4 / PHP 8.4 on FrankenPHP. Read the meta repo's `AGENTS.md` first. Decisions and their reasons:
`docs/adr/` here and `../docs/adr/` in the meta repo. What each endpoint does: the controllers and the
specs in `../docs/specs/`. Ops how-to: `README.md` → *Operations*.

## Rules

- **Domain code is written test-first**: a failing test, the least code to pass it, then refactor.

## Current state

- **Layout** ([ADR 0007](docs/adr/0007-layers-inside-bounded-contexts.md)): `src/<Context>/{Domain,
  Application,Infrastructure,UI}`, namespaces `App\<Context>\<Layer>\…`; `tests/` mirrors `src/`.
  Contexts: `Nutrition` (the domain model, `../docs/domain/domain-model.md`: Foods, Meals, the
  calculations) and `Assistant` (the chef). `Platform` holds non-domain code: the `IdGenerator` and
  `Transaction` ports and `Infrastructure/Groq/GroqApi`, the Groq client every context's adapters share
  ([ADR 0009](docs/adr/0009-ai-estimated-nutrition.md)). A context reads another only from its
  Infrastructure, through the other's Application ([ADR 0008](docs/adr/0008-assistant-context.md)), e.g.
  `Assistant\Infrastructure\Nutrition`. Domain folders are per aggregate; use cases are plain classes with
  `__invoke`; ports are bound in `config/services.yaml`. A broken domain rule throws `RuleViolation`.
- **Domain** — ids are UUID v7 strings passed in by the caller (`new Food($id, …)`); the Domain generates
  none and tests use fixed ids. The Domain can't use Doctrine Collections (deptrac), so to-many
  properties are `iterable` arrays that Doctrine wraps. Amounts are `numeric(10,3)`, held as strings and
  returned as `float`. A Meal's `Diet` is derived from its Foods' Categories, never stored.
- **Schema**: migrations are its only source. They are hand-written, because the functional unique
  indexes, checks and composite foreign key can't be mapped. `doctrine:schema:validate` reports expected
  differences, and `migrations:diff` or `schema:create` would lose those constraints. Foreign keys use the
  default `NO ACTION` (DBAL reports it as a foreign-key violation; `RESTRICT` gives an unmapped SQLSTATE).
  One shared `migrations/`.
- **HTTP**: routes carry `#[Route('/api')]` at class level. Errors are `{"error": …}`; a reason from Groq
  or the server is logged, never returned. Every `POST` is limited per client IP in the app cache
  (`config/packages/rate_limiter.yaml`; `429`). `GET /api/health` is DB-free; `GET /api/hello` runs a
  `SELECT 1`.
- **Groq** (the chef, speech to text, nutrition estimates): `GroqApi` maps `429` → `GroqBusy` and other
  failures → `GroqUnavailable`; each adapter maps those to its own port's exceptions. Env: `GROQ_API_KEY`
  (empty = chef off), `GROQ_CHAT_MODEL`, `GROQ_TRANSCRIPTION_MODEL`. The free tier is 100 requests a day
  and 8k tokens a minute per model for the whole account. No test calls Groq: `when@test` in
  `services.yaml` binds the fakes (`FakeChef`, `FakeSpeechToText`, `FakeNutrientEstimator`); use-case tests
  use the in-memory fakes in `tests/Nutrition/Application/Fakes/`.
- **Seed data**: `bin/console app:import-meals data/meals.json` fills a database with no Foods or Meals
  (throwaway fixtures) and refuses a non-empty one.
- **Tooling** (inside the container): `composer test` (creates and migrates the test DB, then PHPUnit;
  Infrastructure and HTTP tests truncate Foods and Meals in `setUp`), `composer stan` (phpstan level 8),
  `composer deptrac` (layer, library and context rules in `deptrac.yaml`; a library is usable only once a
  layer collects it and a rule allows it; HTTP client, rate limiter and mime are Infrastructure only),
  `composer cs-check` / `cs-fix` (php-cs-fixer).
- **Pipeline** — `.github/workflows/deploy.yml`: PR → `check` (cs-check, stan, deptrac, test); push to
  `main` → `check` → `build` (arm64 `prod` image → GHCR `sha-<sha>` + `latest`) → `deploy` (SSH as
  `ubuntu`, write `/opt/pinch/{compose.yml,.env}`, `pull`, `doctrine:migrations:migrate`, `up -d`, smoke
  test). Secrets in the GitHub `production` environment. `main` has a GitHub ruleset (no bypass): PR
  required, `Lint, analyse, test` must pass. AI review rules for this repo: `.github/review-rules.md`.
- **E2E** — `.github/workflows/e2e.yml` runs pinch-frontend's reusable `e2e.yml` (check **E2E / Add a
  Meal**) on non-draft PRs: this PR's `prod` image, migrated and loaded with `data/meals.json`, against
  frontend `main`. The test uses seed Foods by name, so renaming or removing them breaks it.
- **Rollback** = re-run an older run's `deploy` job only, never all jobs. Code only: write
  expand/contract migrations.
- **Production** — TLS by Caddy in the container (`SERVER_NAME=api.pinchapp.fyi`, certs in `caddy_data`),
  80/443 only. Database is Neon via its direct URI. No container healthcheck: never poll an endpoint that
  touches the database (Neon free compute must scale to zero).
