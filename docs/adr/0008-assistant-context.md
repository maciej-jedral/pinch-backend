# 0008. Assistant as a bounded context

- **Status:** Proposed
- **Date:** 2026-12-17

## Context

Pinch gets an AI chef (meta spec `../../../docs/specs/0005-ask-the-chef.md`): `POST /api/chef` takes a
spoken or typed request and returns a Chef Reply, a list of Actions; searching Meals is the first one.
The chef's vocabulary is not Nutrition's: it talks about requests, replies, Actions and callers, and it
will grow its own concepts (conversation, quotas per user). It also depends on outside AI providers
(Groq today; Claude, OpenAI or Deepgram later), which the Nutrition domain never should.

[ADR 0007](0007-layers-inside-bounded-contexts.md) defines contexts and their layers, but its only rule
between contexts is that each may use `Platform`. It says nothing about one domain context using another.

## Decision

**`Assistant` is a second bounded context**, `src/Assistant/`, with the four layers of ADR 0007.

- **Domain**: `ChefReply`, the `Action` interface and its kinds (`SearchMeals` today). Plain PHP.
- **Application**: the use case `AskChef` and the ports it needs: `SpeechToText`, `Chef`, `MealCatalog`,
  `ChefUsagePolicy`. Providers are separate ports so each can move on its own.
- **Infrastructure**: the provider adapters (`GroqSpeechToText`, `GroqChef`), the rate limit
  (`IpRateLimitPolicy`) and `NutritionMealCatalog`.
- **UI**: `UI/Http/ChefController`.

**Between domain contexts**, added to ADR 0007:

- A context reads another only from its **Infrastructure**, through a port of its own Application,
  implemented by calling the other context's **Application** (a use case and the plain data it returns).
  Here: `Assistant\Application\MealCatalog` is implemented by `NutritionMealCatalog`, which calls
  `Nutrition\Application\ListMealOutlines`.
- A context never uses another's Domain, Infrastructure or UI, and its Domain, Application and UI never
  touch another context at all.
- `Nutrition` never uses `Assistant`: the core domain does not know the chef exists.
- deptrac enforces this: `AssistantInfrastructure` may depend on `NutritionApplication`; no other rule
  crosses contexts.

**Libraries**: HTTP clients and rate limiting (`symfony/http-client`, `symfony/rate-limiter`) are allowed
in Infrastructure only, as every library is.

## Alternatives considered

- **Inside `Nutrition`** (`Nutrition/Application/AskChef`) — smaller now, but the chef's words and its
  providers would leak into the core domain, and its own concepts (conversation, quotas) would grow there.
- **Assistant reads Nutrition's Domain or repositories directly** — fewer classes, but the two contexts
  would be tied by entities and Doctrine, and a change to Meal would ripple into the chef.
- **Events or messages between contexts** — no async work and no writes across contexts justify a bus
  (as in ADR 0007, which rejected Messenger for use cases).

## Consequences

- One port and one adapter per thing Assistant needs from Nutrition; Nutrition gains read use cases
  shaped for the chef (`ListMealOutlines` first).
- Changing an AI provider is a new Infrastructure adapter and one service binding; the Domain and the use
  case stay.
- The same rule applies to any later split of `Nutrition` (Catalog, Cookbook, Diary, ADR 0007).
- Assistant needs its own deptrac layers and its own test folders (`tests/Assistant/…`).
