# Review rules: pinch-backend

Applied by the AI reviewer on top of the shared prompt. Keep each rule short and checkable.

- **Migrations are expand/contract.** Deploy runs migrations before the new containers start, and a
  rollback re-deploys old code without reverting the schema. A migration must work with both the previous
  and the new code: no dropping or renaming a column the previous release still uses.
- **Keep the database asleep.** `GET /api/health` and anything polled (healthchecks, monitors) must not
  touch the database: Neon's free compute has to scale to zero.
- **Routes** sit under the class-level `#[Route('/api')]` prefix.
- **New behaviour has a test** (PHPUnit), including the error paths a client can hit.
- **Deploy workflow:** a change to `.github/workflows/deploy.yml` must keep "re-run an older run's `deploy`
  job" working as the rollback, and must not print or move secrets out of the `production` environment.
