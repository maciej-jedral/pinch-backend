# 0007. Layers inside bounded contexts

- **Status:** Accepted
- **Date:** 2026-12-16

## Context

The backend is about to get its first domain code (Food). `src/` is still the Symfony default:
`Controller/`, `Entity/`, `Repository/`. The domain model (`../../../docs/domain/domain-model.md`) is
one ubiquitous language, and its nutrition calculation runs across all of it (Portion → Meal → Ingredient →
Food → Nutrient Amount). [ADR 0001](0001-plain-symfony-controllers.md) rejected API Platform because it
fights a layered domain model; this ADR defines the layers.

## Decision

**Bounded context first, layers inside.** Each context is a top-level folder under `src/` with four
layers: `Domain`, `Application`, `Infrastructure`, `UI`. Namespaces keep the `App\` prefix
(`App\Nutrition\Domain\Food\Food`).

- **`Nutrition`** — the core domain: everything in the domain model, as one context.
- **`Platform`** — technical code that is no domain: endpoints about the running app (health), and
  generic technical pieces contexts use (clock, logging handlers, Doctrine types). It holds only the layers
  it needs.

**Layers**, dependencies pointing inward only:

| Layer | Holds | May depend on |
|---|---|---|
| `Domain` | entities, value objects, repository interfaces; folders per aggregate (`Domain/Food/`) | plain PHP, Doctrine mapping attributes (`Doctrine\ORM\Mapping`) |
| `Application` | use cases as plain classes with `__invoke`; interfaces for what they need from outside | `Domain` |
| `Infrastructure` | implementations: Doctrine repositories, outside services | `Domain`, `Application`, any library |
| `UI` | entry points: `UI/Http` controllers, later `UI/Cli` | `Application`, `Domain`, any library |

**Between contexts:** a context may use `Platform`, layer for layer (its `Domain` only `Platform\Domain`,
its `Infrastructure` also `Platform\Infrastructure`, and so on); `Platform` never uses a context.

**Doctrine** maps entities with attributes on the domain classes. **Migrations** stay in one `migrations/`
folder: one database, one schema.

**Tests** mirror `src/`: `tests/Nutrition/Domain/…` are unit tests without the kernel,
`tests/…/Infrastructure/…` integration tests against the test database, `tests/…/UI/Http/…`
`WebTestCase` tests.

**Enforcement:** deptrac checks the layer, library and context rules in CI and in the Claude Code Stop hook
(`.claude/hooks/backend-deptrac.sh` in the meta repo).

## Alternatives considered

- **Layers first** (`src/Domain/Food/…`) — flatter, but a context's code is spread over four trees,
  context boundaries are invisible, and it needs a restructure when a second context arrives.
- **Several contexts now** (Catalog, Cookbook, Diary) — the model is one vocabulary and one calculation
  today; boundaries now would cut through it.
- **`Shared` for non-domain code** — in DDD, a shared kernel is domain code that contexts agree to share;
  the name would be wrong for technical code and taken if a real shared kernel appears. `System` fits
  only the endpoints, not shared technical code.
- **XML mapping in Infrastructure** — keeps the Domain free of Doctrine, but splits each entity over two
  files; attributes show the column types next to the properties.
- **Use cases through Symfony Messenger** — a bus adds indirection with no async work to justify it.

## Consequences

- A context can be moved or extracted as one folder.
- The Domain imports nothing from Doctrine except the mapping attributes; deptrac allows exactly that.
- Every endpoint that needs data goes through an interface, even trivial ones (`/api/hello` included).
- **Revisit the single `Nutrition` context** when one of these appears: a term starts meaning different
  things in different parts of the model; one part changes at its own pace or for its own reasons; a part
  can work with only IDs of the others. Likely seams: Catalog (Food, Measure, Nutrient, Nutrient Amount),
  Cookbook (Meal, Ingredient), Diary (Portion, daily totals).
