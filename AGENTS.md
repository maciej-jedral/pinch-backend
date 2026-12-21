# pinch-backend — agent notes

Symfony 7.4 / PHP 8.4 on FrankenPHP. Read the meta repo's `AGENTS.md` first. Decisions and their reasons:
`docs/adr/` here and `../docs/adr/` in the meta repo. Ops how-to: `README.md` → *Operations*.

## Rules

- **Domain code is written test-first**: a failing test, the least code to pass it, then refactor.

## Current state

- **Layout** ([ADR 0007](docs/adr/0007-layers-inside-bounded-contexts.md)): `src/<Context>/{Domain,
  Application,Infrastructure,UI}`, namespaces `App\<Context>\<Layer>\…`. Two contexts and `Platform`;
  a context reads another only from its Infrastructure, through the other's Application
  ([ADR 0008](docs/adr/0008-assistant-context.md)). `Nutrition` is the domain model
  (`../docs/domain/domain-model.md`): aggregates `Food` (with `Measure`, `NutrientAmount` and its
  `FoodCategory` set, stored as a JSON list of codes), `Meal` (with `Ingredient`, `Preparation`; `diet()`
  derives `Diet` from its Foods' Categories, never stored), `Nutrient`, and the `Nutrition` value object that does the calculations;
  a broken domain rule throws `RuleViolation`. `Platform` holds non-domain code, including the
  `IdGenerator` (UUID v7 via `symfony/uid`) and `Transaction` ports, and `Infrastructure/Groq/GroqApi`, the
  Groq client every context's adapters share ([ADR 0009](docs/adr/0009-ai-estimated-nutrition.md): key,
  timeouts, `429` → `GroqBusy`, other failures → `GroqUnavailable`, which each adapter maps to its own
  port's exceptions). Domain folders are per aggregate; use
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
  `GET /api/meals` (id, name and `diet`: `vegan`, `vegetarian` or null; by name; one query fetches the
  Ingredients and Foods) and `GET /api/meals/{id}` (the same `diet`, calculated nutrition per serving and
  breakdown; `404 {"error":"Meal not found"}` for an unknown or malformed id) in
  `Nutrition\UI\Http\MealsController`.
- **Adding** (spec 0007, open to anyone, per-IP day limits): `GET /api/foods` lists the catalog by name
  (`[{id, name, unit, categories, measures: [{id, name, amount}]}]`, categories in `FoodCategory` order). `POST /api/foods {"name"}` (1–80 chars, else
  `422`) runs `AddFood`: a Food of that name (ignoring case) → `200`, the chef not asked; otherwise
  `AddingPolicy` → port `NutrientEstimator` (`GroqNutrientEstimator`: the chat model, one `estimate` tool
  call, which also gives the Food Categories; null = not a food → `422 {"error":"notFood"}`) → bounds no real food breaks (amounts ≥ 0, energy ≤
  900, sugar ≤ carbohydrate, protein + carbohydrate + fat + fibre ≤ 100, Categories that are known codes, the Food's own rules; broken →
  `503`, logged; a Measure the Food refuses is left out, at most 3 kept) → the estimated name matched again (`200`) → stored (`201`; a Food of that name stored meanwhile, seen as
  `Platform\Application\UniqueViolation` from the `Transaction`, → `200`). The body
  adds `per100` by Nutrient code. Nutrient Amounts and Categories in a request are ignored. `POST /api/meals {name,
  servings, ingredients: [{foodId, amount, measureId?}], steps}` runs `AddMeal`: caps (name ≤ 120,
  servings 1–100, 1–40 Ingredients with amounts in (0, 100000], 1–30 steps of ≤ 1000 chars), Foods and
  Measures from the catalog, `new Meal`, then the policy (only a valid Meal counts) → `201 {id}`; a wrong shape or a broken rule → `422 {error}` with a
  message for people. `IpAddingPolicy`: 10 Meals and 10 Food estimates a day per IP (fixed windows in
  `config/packages/rate_limiter.yaml`, app cache) → `429`; estimator busy → `429`, unavailable → `503`.
- **Assistant** (the chef, `../docs/domain/domain-model.md` → Assistant): `POST /api/chef` in
  `Assistant\UI\Http\ChefController` takes multipart `audio` (WebM/MP4, ≤ 1 MB, else `413`) or JSON
  `{"text"}` (1–200 chars), else `400`; answers `{heard, actions: [{type: "searchMeals", mealIds}],
  message: null, language: null}`. With a `mealId` (and optional `history`: list of `{heard, message}`,
  ≤ 20, each ≤ 1000 chars, else `400`; in multipart a JSON string) the Ask is about that Meal (spec 0006):
  unknown Meal `404`, else `{heard, actions: [], message, language: "pl"|"en"}`. `POST /api/chef/meal-draft`
  (spec 0008) takes the same Ask (text 1–4000 chars for an empty draft, 1–300 otherwise) and a Meal Draft
  `draft` (`{name, servings, ingredients: [{food, amount, unit}], steps}`, the 0007 caps plus food 1–80 and
  unit ≤ 40 chars; in multipart a JSON string; read and written by `UI/Http/MealDraftJson`, else `400`);
  answers `{heard, message, draft}` where each Ingredient adds `foodId`, `measureId` and `metric`
  (`{amount, unit: g|ml}` or null). Use case `DraftMeal`: `Chef::draft` (one `draft` tool call with the
  form as JSON in the prompt; `changed: false` → the sent draft back), then port `FoodCatalog`
  (`NutritionFoodCatalog` over `Nutrition\Application\FindFoods`) matches names ignoring case and
  `DraftIngredient::matchedTo` resolves the unit (the Food's unit, a Measure by name, else `metric` in
  the Food's unit, else no amount); unmatched Ingredients stay as the chef wrote them. Use cases `AskChef`
  (search) and `AskChefAboutMeal` (sees the latest `chef.history_exchanges` Exchanges, a parameter in
  `services.yaml`, default 3) over ports `SpeechToText`, `Chef` (`ask`, `answer`, `draft`), `MealCatalog`
  (`outlines`, `recipe`); the controller checks `ChefUsagePolicy` first. Bindings in `config/services.yaml`: Groq adapters
  (`Infrastructure/Groq`, over Platform's `GroqApi`, mapping its failures to `ChefBusy` /
  `ChefUnavailable`), `NutritionMealCatalog` (calls `Nutrition\Application\ListMealOutlines` and `GetMeal`; each
  Meal's Diet comes from Nutrition as a value: a column in the search prompt, a `Diet:` line in the Meal
  prompt) and
  `NutritionFoodCatalog` (`FindFoods`), the only crossings; `IpRateLimitPolicy` (10 a minute sliding, 20 a day fixed, per client IP, in the app cache;
  `config/packages/rate_limiter.yaml`). Errors: `429` (our limit or Groq's), `503` (no key or Groq
  failed; the reason is logged, never returned). Env: `GROQ_API_KEY` (empty = chef off),
  `GROQ_CHAT_MODEL` (`openai/gpt-oss-120b`), `GROQ_TRANSCRIPTION_MODEL` (`whisper-large-v3-turbo`).
  Groq's free tier: 100 requests a day and 8k tokens a minute per model for the whole account. Tests bind
  `FakeChef`, `FakeSpeechToText` and `FakeNutrientEstimator` (`when@test` in `services.yaml`) and an
  in-memory limiter store; no test calls Groq. Use-case tests for adding use the in-memory fakes in
  `tests/Nutrition/Application/Fakes/`.
- **CLI** (`UI/Cli`): `bin/console app:import-meals data/meals.json` fills a database with no Foods or
  Meals from the fixture file (throwaway seed data, each Food with its `categories`), in one transaction; it
  refuses a non-empty one. Migration `Version20261221120000` backfilled the seed Foods' Categories by name
  and stops on any other Food, naming it.
- **Tooling** (inside the container): `composer test` (creates and migrates the test DB, then PHPUnit;
  Infrastructure and HTTP tests truncate Foods and Meals in `setUp`), `composer stan`
  (phpstan level 8), `composer deptrac` (layer, library and context rules in `deptrac.yaml`; a library is
  usable only once a layer collects it and a rule allows it; HTTP client, rate limiter and mime are
  Infrastructure only, in every context and Platform), `composer cs-check` / `cs-fix`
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
