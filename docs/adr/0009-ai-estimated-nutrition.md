# 0009. AI-estimated nutrition for new Foods

- **Status:** Accepted
- **Date:** 2026-12-18

## Context

Anyone visiting Pinch can now add a Meal (meta spec `../../../docs/specs/0007-add-a-meal.md`). Its
Ingredients come from the Food catalog, and a Food that is missing can be added by name. The catalog is
shared across Meals, so its Nutrient Amounts must not come from whoever types the name: Pinch has to
supply them. There is no nutrition database behind Pinch; the chat model the chef already uses (Groq,
[ADR 0008](0008-assistant-context.md)) can estimate typical values per 100 g or 100 ml.

ADR 0008 put the Groq client in `Assistant/Infrastructure` and ruled that the Assistant only reads
Nutrition. Estimating a Food is a write to Nutrition's catalog, done by Nutrition itself.

## Decision

- **Nutrition depends on an AI estimate for new Foods**, through its own port
  `Nutrition\Application\AddFood\NutrientEstimator` (null = not a food; failures as
  `EstimatorUnavailable` / `EstimatorBusy`). The adapter `Nutrition\Infrastructure\Groq\GroqNutrientEstimator`
  asks the chat model for one tool call. An estimate is checked against physical bounds before it is stored.
- **The Groq client is shared through `Platform`**: `Platform\Infrastructure\Groq\GroqApi` holds the key,
  the timeouts and the failures (`GroqUnavailable`, `GroqBusy`); each context's adapters map those to
  their own port's exceptions. Platform still depends on no context.
- **The Assistant still never changes Nutrition** (ADR 0008 holds): no context calls another to add
  Foods; deptrac rules between contexts are unchanged. HTTP clients and rate limiting are now also allowed
  in `NutritionInfrastructure` and `PlatformInfrastructure`, as in every Infrastructure layer.

## Alternatives considered

- **Hand-entered Nutrient Amounts** — anyone could set the numbers of a Food every Meal reuses.
- **The Assistant creates Foods** — the chef would write to Nutrition, breaking ADR 0008.
- **A copy of the Groq client in Nutrition** — two places for the key, timeouts and error mapping.
- **A nutrition database (USDA, Open Food Facts)** — better numbers, but an import and matching job much
  larger than this change; the port lets it replace the estimator later.

## Consequences

- Catalog numbers added through the app are estimates; nothing marks them apart from imported ones.
- Adding a Food spends the account's Groq quota (shared with the chef); a per-IP day limit guards it.
- Changing the estimator's provider is one adapter and one binding in `config/services.yaml`.
