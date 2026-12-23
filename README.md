# Azure DevOps Platform Lab

A small, production-oriented cloud platform on Microsoft Azure. It runs a containerized PHP REST API on **Azure Container Apps**, provisioned entirely with **Terraform**, delivered by **GitHub Actions** using **OIDC (no stored cloud credentials)**, secured with **Microsoft Entra ID** and **Azure Key Vault**, and observed through **Azure Monitor / Application Insights** via **OpenTelemetry**.

> **Status: Milestone 6 — release workflow to GitHub Container Registry.** Images are published from `main` after every CI check passes. The Terraform infrastructure (milestone 5) is written and tested offline, but **nothing has been provisioned in Azure**: no Azure login, no `plan`, no `apply`. Every step that creates a billable resource is gated behind an explicit human approval (see [cost management](docs/cost-management.md)).

## Why this project exists

Most portfolio "cloud projects" stop at `docker run` or a click-ops deployment. This lab is built to show the parts of platform engineering that matter in a real team:

| Concern | How it is demonstrated |
|---|---|
| Infrastructure as Code | Terraform modules, per-environment roots, remote state with locking, offline module tests (`terraform test` with mock providers) |
| Secure delivery | GitHub OIDC → Entra workload identity federation, three least-privilege pipeline identities (plan / apply / deploy), environment approvals, pinned actions |
| Supply-chain security | Semgrep (SAST), Gitleaks (secrets), Trivy (image CVEs + IaC misconfig), SBOM, signed build provenance |
| Runtime security | Managed identity, Key Vault references (no secrets in env files or Git), non-root read-only containers, Entra ID-protected API |
| Observability | Structured JSON logs, OpenTelemetry traces, Application Insights, actionable alerts, runbooks |
| Cost discipline | Scale-to-zero, free-grant-aware sizing, budgets, Azure Policy guardrails, cost review on every infra PR |
| Operability | Documented failure scenarios, rollback procedure, and rehearsed failure drills |

## Architecture at a glance

```text
 Developer ──PR──► GitHub ──► GitHub Actions ──────────────────────────────┐
                               │ CI: test, Semgrep, Gitleaks, Trivy, SBOM   │ OIDC (short-lived token,
                               │ Release: build → sign → push               │ no stored secret)
                               ▼                                            ▼
                     GitHub Container Registry                 Microsoft Entra ID
                               │  (image pull)                              │ federated identities
                               ▼                                            ▼
 Client ──HTTPS + Entra JWT──► Azure Container Apps (Consumption, scale 0..N)
                               │  ┌──────────────────────────────┐
                               │  │ nginx (edge) ─► php-fpm (API)│── managed identity ──► Key Vault
                               │  └──────────────────────────────┘                     └► Database (milestone 9)
                               │  OpenTelemetry + stdout logs
                               ▼
                 Log Analytics workspace ◄── Application Insights ──► Alerts ──► Action group (email)

 Terraform remote state: Azure Storage (Entra auth, versioning, soft delete, blob lease locking)
```

Full detail: [docs/architecture.md](docs/architecture.md).

## Documentation

| Document | Contents |
|---|---|
| [Architecture](docs/architecture.md) | Components and their roles, request/deploy flows, Terraform layout, CI/CD design, observability, failure scenarios, scaling path |
| [Security](docs/security.md) | Threat model, identity design, secrets, supply chain, network, risks and mitigations |
| [Cost management](docs/cost-management.md) | Cost per component, free tiers, hidden cost risks, guardrails, what is free to test locally |
| [Implementation roadmap](docs/implementation-roadmap.md) | Milestones with definition of done, cost and approval gates |
| [Architecture decisions](docs/decisions/architecture-decisions.md) | ADRs: what was chosen, what was rejected, and why |

## Technology stack

| Layer | Choice | Notes |
|---|---|---|
| Application | PHP 8.6, Slim 4, PHPUnit, PHPStan | Small REST API; framework kept thin on purpose |
| Web tier | nginx (minimal Alpine build, non-root) + php-fpm | Two containers in one Container App (sidecar pattern) |
| Containers | Docker, multi-stage builds, Docker Compose | Same images locally and in Azure |
| Compute | Azure Container Apps (Consumption) | No Kubernetes to operate; scale to zero |
| IaC | Terraform 1.17 (`azurerm` 5.16, `azapi` 2.14 for the managed OpenTelemetry agent), TFLint + azurerm ruleset, Trivy config scan, `terraform test` with mock providers | Remote state in Azure Storage (milestone 7) |
| CI/CD | GitHub Actions, GitHub Environments | OIDC federation to Entra ID |
| Registry | GitHub Container Registry (public package) → ACR later | See ADR-003 |
| Identity | Microsoft Entra ID, user-assigned managed identities | No client secrets anywhere |
| Secrets | Azure Key Vault (RBAC mode) | Referenced by Container Apps, never copied |
| Observability | OpenTelemetry, Log Analytics, Application Insights, Azure Monitor alerts | Vendor-neutral instrumentation |
| Security tooling | Semgrep, Trivy, Gitleaks, Dependabot | Results uploaded as SARIF to GitHub code scanning |

Kubernetes/AKS is intentionally **out of scope** (see ADR-001).

## Repository layout

```text
azure-devops-platform-lab/
├── app/                    # PHP REST API (php-fpm image)
├── edge/                   # nginx config + image (sidecar)
├── observability/          # local OpenTelemetry collector config
├── infra/
│   ├── bootstrap/          # state storage, pipeline identities, budget, policy (human-applied once)
│   ├── modules/            # reusable Terraform modules, each with offline tests
│   └── envs/{dev,prod}/    # thin root modules per environment
├── .github/workflows/      # ci, infra-ci, release, deploy-infra, deploy-app
├── docs/                   # architecture, security, cost, roadmap, ADRs, runbooks
├── scripts/                # local helper scripts (no cloud side effects)
└── compose.yaml            # local stack: nginx, php-fpm, PostgreSQL, OTel collector, Jaeger
```

The full tree with every file's purpose is in [docs/architecture.md § Terraform directory structure](docs/architecture.md#5-terraform-directory-structure).

## Working rules for this repository

1. Everything is developed and validated locally first, at zero cost.
2. `terraform apply` / `destroy` are never run by an AI assistant. Infrastructure changes are applied only by the pipeline after a human approves a reviewed plan, or by the owner by hand for the one-time bootstrap.
3. No billable resource is created without explicit approval and a cost estimate.
4. No secrets in Git — enforced by `.gitignore`, a Gitleaks pre-commit hook, and a Gitleaks CI job.
5. Every architectural decision is recorded as an ADR.

## Quick start (local, $0)

Requires Docker with Compose v2 and `make`.

```bash
make up      # build and start nginx + php-fpm + PostgreSQL + OTel Collector + Jaeger
             # (first run also creates a local signing key pair in .local/auth/)
make smoke   # end-to-end checks against the running stack (http://127.0.0.1:8080)
make trace-check  # a request's trace (server + database span) arrives in Jaeger
make test    # PHPUnit: unit + integration (real PostgreSQL, separate app_test database)
make stan    # PHPStan, level max
make down    # stop (make reset also deletes local data)
```

### API

| Method | Path | Description |
|---|---|---|
| Method | Path | Permission | Description |
|---|---|---|---|
| GET | `/healthz` | anonymous | Liveness — no dependencies |
| GET | `/readyz` | anonymous | Readiness — checks the database (503 when unavailable) |
| GET | `/v1/items?limit=20&cursor=…` | `Items.Read` | List, newest first, keyset pagination (`next_cursor`) |
| POST | `/v1/items` | `Items.Write` | Create `{"name": "…", "description": "…"}` → 201 + `Location` |
| GET | `/v1/items/{id}` | `Items.Read` | Fetch one |
| PATCH | `/v1/items/{id}` | `Items.Write` | Partial update (JSON merge-patch semantics) |
| DELETE | `/v1/items/{id}` | `Items.Write` | Delete → 204 |

Errors are RFC 9457 `application/problem+json` (400, 401, 403, 404, 405, 413, 415, 422, 500, 503); unknown fields are rejected.

### Authentication (Microsoft Entra ID)

`/v1` routes need an OAuth 2.0 bearer access token issued by Entra ID (v2.0). The API checks the RS256 signature against the tenant's published keys, then issuer, audience, expiry and not-before, and that it is an access token rather than an ID token (calling app in `azp`/`appid`, and the `idtyp` claim, which only access tokens carry). Each route then needs a permission, held as an **app role** (`roles`, client-credentials callers) or a **delegated scope** (`scp`, signed-in users). `Items.Write` does not imply `Items.Read`.

- **401** — missing, malformed or invalid token (`WWW-Authenticate: Bearer … error="invalid_token"`). The reason is logged, never returned, and the token is never logged.
- **403** — valid token without the permission (`error="insufficient_scope", scope="Items.Write"`).
- **503** — signing keys cannot be loaded at all (cached keys are used through a short Entra outage).

Locally there is no tenant: `scripts/dev-auth.py` plays Entra ID. It creates a key pair in the git-ignored `.local/auth/` (the API gets only the public JWKS in `.local/auth/public/`, mounted read-only) and signs test tokens:

```bash
TOKEN=$(make -s token)                       # Items.Read + Items.Write
curl -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8080/v1/items
READ=$(make -s token PERMS="Items.Read")     # read-only: POST/PATCH/DELETE give 403
```

Configuration: `AUTH_ISSUER`, `AUTH_AUDIENCE` (comma-separated), and `AUTH_JWKS_URI` (https, Entra) or `AUTH_JWKS_FILE` (only allowed when `APP_ENV` is `local`/`test`). There is no switch to turn authentication off.

### Observability (local)

- **Traces:** open Jaeger at http://127.0.0.1:16686 and pick the `adpl-api` service. Each API request is one server span (`GET /v1/items/{id}`), with a child span per database call (`SELECT items`). Send a W3C `traceparent` header and the API continues your trace. Health probes are not traced.
- **Logs:** every line is JSON. `docker compose logs api` shows application logs carrying `trace_id` / `span_id`; `docker compose logs edge` shows one JSON access-log line per request including the incoming `traceparent`.
- Path: API → OTLP/HTTP (JSON) → OpenTelemetry Collector (scrubs sensitive attributes, batches) → Jaeger. In Azure, the Container Apps managed OpenTelemetry agent replaces the Collector and sends to Application Insights; the app is unchanged.

### Infrastructure (offline, $0)

```bash
make infra        # terraform fmt, validate, TFLint and terraform test, all offline
```

`infra/` holds six modules and two environments:

| Path | What it builds |
|---|---|
| `modules/conventions` | Names (CAF abbreviations) and mandatory tags. No resources; the rules are unit-tested |
| `modules/observability` | Log Analytics (daily cap, 30-day retention, no shared-key ingestion) and workspace-based Application Insights |
| `modules/key-vault` | Key Vault in RBAC mode, soft delete, purge protection (prod), audit logs |
| `modules/identity` | The app's user-assigned managed identity; only reader roles on single resources can be granted |
| `modules/container-apps` | Container Apps environment, the managed OpenTelemetry agent, and the API app (`edge` + `api` containers, probes, scale rule, Key Vault references) |
| `modules/platform` | Wires the modules into one environment |
| `envs/dev`, `envs/prod` | Root configurations: backend, providers, settings. Dev scales to zero; prod is designed, not deployed |

The checks never reach Azure: `init -backend=false`, mock providers in every test, and `scripts/terraform-check.sh` removes `ARM_*` credentials before running. 40 tests cover naming, tags, cost limits, secure defaults, and that bad input (mutable image tags, broad roles, plain-text secrets, unlimited log ingestion) is rejected.

### Releases (GitHub Container Registry)

Every push to `main` that passes all CI jobs runs [`release.yml`](.github/workflows/release.yml):

1. Rebuild both images and gate them with Trivy again (`make scan-images`), producing CycloneDX SBOMs.
2. Push the **same images that were scanned** (retagged, never rebuilt) to `ghcr.io/<owner>/adpl-api` and `adpl-edge` under an immutable tag `sha-<commit>`. No `latest` tag. Each push is attempted up to 3 times, with a growing pause between attempts (GHCR occasionally returns transient errors such as `unknown blob`); if it still fails, nothing more is pushed and the job fails.
3. Report the digests (`…@sha256:…`), the form Terraform's `initial_images` and the deploy workflow use.
4. Attest signed build provenance and the SBOM for each image (on GitHub Free, attestations need a public repository; this one is public).

Publishing runs only in this repository, never in a fork. Each image carries the project licence at `/usr/share/licenses/adpl/LICENSE`. To report a vulnerability, see [SECURITY.md](SECURITY.md).

Check an image before using it (needs `gh auth login`; the digest is in the release job summary):

```bash
DIGEST='paste-the-sha256-hex-from-the-release-summary'
```

```bash
gh attestation verify "oci://ghcr.io/masa0520/adpl-api@sha256:${DIGEST}" --repo masa0520/azure-devops-platform-lab
```

The push step can be tried against a throwaway local registry ($0):

```bash
docker run -d --rm --name adpl-test-registry -p 127.0.0.1:5055:5000 registry:3
make scan-images && ./scripts/publish-images.sh 127.0.0.1:5055/test sha-local
docker stop adpl-test-registry
```

### Security scans (local, same as CI)

```bash
make tools   # install pinned, checksum-verified tools into .tools/ (once)
make scan    # Gitleaks, Semgrep (+ custom rules), Trivy config + image CVEs, SBOMs, hadolint, actionlint
```

Reports (SARIF, CycloneDX SBOMs) are written to `reports/`. CI runs the same targets on every pull request: see [.github/workflows/ci.yml](.github/workflows/ci.yml).

## Local setup

```bash
./scripts/setup-dev.sh   # enables the Gitleaks pre-commit hook (.githooks/)
```

The hook fails closed: if Gitleaks is not installed, commits are blocked. Install a release binary from [gitleaks/gitleaks](https://github.com/gitleaks/gitleaks/releases), verify it against the published checksums, and put it on your `PATH` (e.g. `~/.local/bin`).

## Local prerequisites (planned)

Docker + Compose (PHP 8.6 and Composer run inside the containers), Terraform ≥ 1.9, TFLint, Trivy, Semgrep, Gitleaks, GitHub CLI. Azure CLI is needed only from the bootstrap milestone onward.
