# 0003. Deploy with GitHub Actions over SSH

- **Status:** Accepted (recorded retroactively on 2026-12-15)

## Context

The backend runs as a container on a single EC2 box in a Free-plan AWS account. Deploys should need no AWS
resources or IAM setup beyond the box itself.

## Decision

`.github/workflows/deploy.yml` does everything. PR → `check` (php-cs-fixer, phpstan, PHPUnit against
Postgres 18). Push to `main` → `check` → `build` (arm64 `prod` image on an `ubuntu-24.04-arm` runner, pushed
to GHCR as `sha-<sha>` and `latest`) → `deploy` (SSH to the box, write `/opt/pinch/{compose.yml,.env}`,
pull, run migrations, `up -d`, smoke test). The box runs the pinned `sha-` tag. Secrets live in the GitHub
`production` environment; only `main` may deploy. SSH uses a dedicated `pinch-deploy` key, and the host key
is pinned in `KNOWN_HOSTS`. The hostname is hardcoded in the workflow.

## Alternatives considered

- **CodePipeline / CodeBuild, or an OIDC + SSM hybrid** — need AWS resources, IAM and console setup.
- **ECR** — the box would need an instance role to pull.
- **Deploying `latest`** — no clean rollback.
- **SSM Parameter Store for secrets** — needs an instance role.
- **Personal SSH key; `ssh-keyscan` at deploy time** — the personal key would leave the laptop; keyscan
  trusts on first use.
- **Hostname as a GitHub variable** — the repo is public with one environment; hardcoded is greppable.

## Consequences

- Rollback = re-run an older run's `deploy` job only. Re-running all jobs rebuilds from the unpinned base
  image and overwrites that `sha-` tag.
- Rollback is code-only: migrations must be expand/contract.
- The GHCR package is private; the deploy job pulls with the job token.
