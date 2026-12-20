# Implementation roadmap

Every milestone ends with a reviewable change. **Gate** = explicit owner approval required before starting.

| # | Milestone | Deliverables | Definition of done | Cost | Gate |
|---|---|---|---|---|---|
| 0 | Repository foundation | `git init`, `.gitignore`, `.editorconfig`, Gitleaks pre-commit, LICENSE, CODEOWNERS | Gitleaks blocks a test secret locally | $0 | Approve repo init + commits |
| 1 | Sample API (local) | Slim 4 API, health/readiness, items CRUD, PostgreSQL migrations, PHPUnit, PHPStan | `docker compose up` → tests green | $0 | — |
| 2 | Container hardening + CI | Multi-stage Dockerfiles (php-fpm, nginx), non-root, read-only rootfs, `ci.yml` with Semgrep, Gitleaks, Trivy, SBOM, SARIF | CI green on a PR; zero HIGH/CRITICAL fixable CVEs | $0 | Approve GitHub repo creation (public?) |
| 3 | Local observability | JSON logs, OTel traces, Collector + Jaeger in Compose | A request shows a full trace incl. DB span | $0 | — |
| 4 | Entra auth (offline) | JWT middleware, scopes/app roles, tests with local JWKS | 401/403/200 cases covered by tests | $0 | — |
| 5 | Terraform (offline) | Modules, `envs/dev`, `envs/prod`, `terraform test` with mocks, `infra-ci.yml` (no plan job yet) | fmt/validate/TFLint/Trivy/test green | $0 | — |
| 6 | Release to GHCR | `release.yml`, digest-pinned images, provenance attestation | Signed image visible in GHCR | $0 | Approve publishing a public image |
| 7 | Azure bootstrap | State storage, 3 pipeline identities + federated credentials, budget, Policy — **applied by the owner by hand** | `infra-ci` plan job runs via OIDC | < $0.20/mo | **Approve Azure resources** |
| 8 | Dev environment | `deploy-infra.yml`, `deploy-app.yml`; LA, App Insights, KV, MI, ACA env + app | Approved plan applied by pipeline; smoke test passes; Entra app registration protects API (v2.0 tokens, `idtyp` optional claim, no redirect URIs) | ≈ $0–3/mo | **Approve apply** |
| 9 | Database in Azure | `database` module, Entra-only auth, backups | Items persist; restore runbook tested | $0–20/mo | **Approve DB option** |
| 10 | Operations | Alerts, action group, runbooks, failure drills (bad deploy, DB down, KV RBAC removed) with evidence | Each drill documented with detection time and recovery | ≈ $0–2/mo | Approve alerts |
| 11 | Production design | `envs/prod` reviewed: multiple-revision canary, `minReplicas ≥ 1`, VNet + private endpoints, ACR — **documented and validated, not deployed** | ADRs + cost comparison | $0 | — |

## Teardown (owner-run)

1. Disable `deploy-*` workflows. 2. Owner runs `terraform destroy` in `infra/envs/dev` after reviewing the plan. 3. Delete bootstrap resources last (state storage). 4. Confirm zero spend in Cost Management next day. 5. Remove federated credentials and app registrations.
