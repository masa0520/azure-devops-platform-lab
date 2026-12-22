# Architecture

Status: **Proposed** (awaiting owner approval). Nothing here is provisioned yet.

## 1. Goals and non-goals

**Goals:** a deployable, secure, observable, cheap platform for one containerized REST API, built the way a small platform team would build it: IaC-only, pipeline-delivered, least privilege, documented failure handling.

**Non-goals (initial):** Kubernetes/AKS, multi-region active-active, private networking in dev, a front-end, a service mesh.

## 2. System overview

```mermaid
flowchart LR
  dev[Developer] -->|PR| gh[GitHub repo]
  gh --> gha[GitHub Actions]
  gha -->|push signed image| ghcr[(GHCR)]
  gha -->|OIDC token exchange| entra[Microsoft Entra ID]
  gha -->|terraform plan/apply| arm[Azure Resource Manager]
  gha -->|deploy new revision| aca

  client[API client] -->|HTTPS + Entra JWT| aca
  subgraph rg[Resource group rg-adpl-dev-jpe]
    subgraph cae[Container Apps environment]
      aca[Container App: nginx + php-fpm]
    end
    kv[(Key Vault)]
    log[(Log Analytics)]
    appi[Application Insights]
    db[(Database - milestone 9)]
    mi[User-assigned managed identity]
  end
  aca -->|pull| ghcr
  aca -. uses .-> mi
  mi -->|Key Vault Secrets User| kv
  mi -->|Entra auth| db
  aca -->|stdout logs| log
  aca -->|OTel traces/logs| appi
  appi --> log
  log --> alerts[Alert rules] --> ag[Action group: email]

  subgraph tfstate[rg-adpl-tfstate]
    st[(Storage account: tfstate)]
  end
  gha --> st
```

## 3. Components and their roles

| Component | Role | Why it is here |
|---|---|---|
| **Sample PHP API** (Slim 4 on php-fpm) | `GET /healthz`, `GET /readyz`, `GET/POST /v1/items`. JSON logs to stdout, OTel traces | Realistic workload with a DB dependency and auth, small enough to stay focused on the platform |
| **nginx sidecar** (Alpine `nginx` package only, fixed non-root uid) | TLS-terminated traffic arrives from ACA ingress; nginx adds security headers, request limits, access logs and FastCGI to `127.0.0.1:9000` | One process per container; nginx config reviewed and scanned like code |
| **Azure Container Apps (Consumption)** | Runs the app, HTTPS ingress with managed certificate, revisions, health probes, HTTP-concurrency autoscaling (0..N) | Serverless containers without operating Kubernetes; free monthly grant |
| **Container Apps environment** | Shared boundary for apps; sends console/system logs to Log Analytics; hosts the managed OpenTelemetry agent, whose Application Insights destination is configured **at environment level** (it accepts logs and traces, not metrics) | One env per environment (dev/prod) |
| **GHCR** | Stores images built by CI (public package) | Free, no pull credential needed for a public image (ADR-003) |
| **Microsoft Entra ID** | (1) Federated credentials for GitHub OIDC, (2) app registration protecting the API (scopes/app roles), (3) managed identities | Identity-first security; no secrets |
| **User-assigned managed identity** (`id-adpl-app-dev`) | Runtime identity of the Container App | Lifecycle independent of the app; role assignments exist before first revision |
| **Azure Key Vault** (RBAC mode) | Holds the few remaining secrets; Container Apps reference them via managed identity | Secrets never in Git, tfvars or pipeline logs |
| **Log Analytics workspace** | Single sink for ACA logs, App Insights telemetry, Key Vault diagnostics | One place to query (KQL); daily cap protects cost |
| **Application Insights** (workspace-based) | Distributed traces, request/dependency/failure views, availability | Standard APM UI on top of OTel data |
| **Azure Monitor alerts + action group** | 5xx rate, latency, restarts, auth failures, budget | Alerts tied to runbooks, not dashboards nobody watches |
| **Terraform state storage** | Azure Storage blob, Entra auth only (no access keys), versioning, soft delete, lease-based locking | Shared, recoverable, auditable state |
| **Database** (milestone 9, choice pending) | Persistent store for `/v1/items` | Deferred: the only component with a meaningful fixed monthly cost |

## 4. Key flows

**Request flow:** client obtains an Entra access token (client-credentials flow) → HTTPS to ACA ingress → nginx → php-fpm → JWT middleware validates signature (JWKS, cached), issuer, audience, expiry and app role → handler → DB via managed-identity token → JSON response. Trace context (W3C `traceparent`) propagates end to end.

**Delivery flow:** PR → CI (tests + security scans) → merge to `main` → release workflow builds once, scans, signs provenance, pushes `ghcr.io/<owner>/adpl-api@sha256:…` → deploy-app workflow (environment `dev`, approval required) creates a new revision pinned **by digest** → readiness probe gates traffic → smoke test → done or automatic rollback.

**Infra flow:** PR touching `infra/` → fmt/validate/TFLint/Trivy config/`terraform test` → `terraform plan` with read-only identity, plan posted to PR → merge → deploy-infra workflow re-plans, waits for human approval on environment `dev-infra`, applies the **exact saved plan file**.

## 5. Terraform directory structure

```text
infra/
├── bootstrap/                  # applied ONCE by the owner, by hand, after approval
│   ├── main.tf                 # rg-adpl-tfstate, storage account + container, versioning, soft delete
│   ├── identities.tf           # 3 pipeline identities + GitHub federated credentials
│   ├── governance.tf           # budget + alerts, Azure Policy assignments (allowed regions/SKUs, required tags)
│   ├── variables.tf / outputs.tf / versions.tf
│   └── README.md               # exact manual procedure, state migration to remote backend
├── modules/
│   ├── conventions/            # names (CAF) + mandatory tags; no resources, unit-tested rules
│   ├── observability/          # Log Analytics (daily cap, 30d retention), App Insights; alerts in milestone 10
│   ├── key-vault/              # RBAC-mode vault, soft delete, purge protection (prod), audit logs
│   ├── identity/               # user-assigned MI for the app + allow-listed role assignments
│   ├── container-apps/         # environment, managed OTel agent (azapi), app: containers, probes, scale, ingress, KV refs
│   ├── platform/               # composes the modules into one environment (used by envs/dev and envs/prod)
│   └── database/               # milestone 9; Entra-only auth, backups, stop/auto-pause where supported
│   (each module: main.tf, variables.tf, outputs.tf, versions.tf, README.md, tests/*.tftest.hcl)
└── envs/
    ├── dev/                    # root module: backend.tf, providers.tf, versions.tf, main.tf (calls platform),
    │                           # variables.tf, dev.auto.tfvars (non-secret only), outputs.tf, tests/, lock file
    └── prod/                   # same shape; designed and validated, NOT deployed in this lab
```

Conventions:

- **Directory per environment** (not workspaces) — explicit backends, separate identities and blast radius (ADR-005).
- **Modules are small and composable**; no module wraps a single resource without adding policy (naming, tags, diagnostics, secure defaults).
- **Naming** follows Cloud Adoption Framework abbreviations: `rg-adpl-dev-jpe`, `cae-…`, `ca-adpl-api-dev`, `kv-adpl-dev-<suffix>`, `log-…`, `appi-…`, `id-…`.
- **Mandatory tags:** `project`, `env`, `owner`, `cost-center`, `managed-by=terraform`, `expires-on` (dev).
- **Versions pinned:** Terraform `~> 1.17`, `azurerm ~> 5.16`, `azapi ~> 2.14` (only for the environment's managed OpenTelemetry agent, which `azurerm` does not expose; API `Microsoft.App/managedEnvironments@2026-07-01`). `.terraform.lock.hcl` is committed for `envs/*` with hashes for Linux, macOS and Windows.
- **Image tags are not owned by Terraform:** `lifecycle { ignore_changes = [template[0].container[0].image, template[0].container[1].image] }` — one path per container (`edge` and `api`), and a `terraform test` asserts the list matches the container count. The deploy-app workflow deploys **both** images by digest (ADR-006). Terraform owns everything else. The paths and the two-container order are asserted by `terraform test` (milestone 5).
- **Offline testing:** `terraform test` with `mock_provider "azurerm"` verifies module logic (naming, tags, probes, scale limits, no public-blob settings) with zero credentials and zero cost.

## 6. GitHub Actions design

| Workflow | Trigger | Jobs | Azure identity |
|---|---|---|---|
| `ci.yml` | PR, push to `main` | PHP lint/PHPStan/PHPUnit, Compose integration test (API + PostgreSQL), Semgrep, Gitleaks, `composer audit`, Docker build, Trivy image scan (fail on HIGH/CRITICAL with fix), SBOM (CycloneDX) artifact, SARIF upload | none |
| `infra-ci.yml` | PR / push touching `infra/**` | `terraform fmt -check`, `init -backend=false`, `validate`, TFLint, Trivy config, `terraform test`; then (same-repo PRs only) `plan` posted as PR comment | `id-gh-plan` (read-only) |
| `release.yml` | called by `ci.yml` on push to `main` after **all** CI jobs pass; manual on `main` | rebuild → Trivy gate → push the scanned images under `sha-<commit>` → digests → `actions/attest` provenance + SBOM (public repository only, see ADR-003) | none (uses `GITHUB_TOKEN` `packages: write`) |
| `deploy-infra.yml` | push to `main` touching `infra/envs/dev/**`, manual | plan → upload plan artifact → **environment `dev-infra` approval** → apply saved plan | `id-gh-apply` |
| `deploy-app.yml` | after `release.yml` succeeds, manual (with digest input for rollback) | **environment `dev` approval** → new revision by digest → wait for healthy → smoke test → on failure re-activate previous digest | `id-gh-deploy` |

Pipeline hardening applied to every workflow:

- Top-level `permissions: {}`; each job requests only what it needs (`id-token: write` only on jobs that log in to Azure).
- Third-party actions pinned to a full commit SHA; Dependabot updates them.
- OIDC subjects are tightly scoped: plan = `…:pull_request`, apply = `…:environment:dev-infra`, deploy = `…:environment:dev`. A token from any other workflow context cannot assume those identities. The subject prefix is shown here in the classic `repo:<owner>/<repo>` form; GitHub now issues **immutable, ID-based subjects** by default for newly created repositories (and older ones can opt in), so the exact format is read from a real token (or the repo's OIDC settings) before the federated credentials are created in milestone 7.
- `concurrency` groups per environment (no parallel applies; state lease lock is the second line of defence).
- Fork PRs never receive OIDC tokens or secrets; they run only credential-free jobs.
- Required status checks + branch protection on `main`; CODEOWNERS on `infra/` and `.github/`.

## 7. Monitoring and logging

| Signal | Source | Destination | Use |
|---|---|---|---|
| Application logs | JSON to stdout (Monolog): `timestamp, level, message, trace_id, span_id, route, status, duration_ms` — **no tokens, no PII** | `ContainerAppConsoleLogs` in Log Analytics | Debugging, log-based alerts |
| nginx access logs | JSON to stdout | same | Traffic, latency, 4xx/5xx |
| Platform logs | ACA system logs (revision provisioning, probe failures, scaling, image pull errors) | `ContainerAppSystemLogs` | Deployment and cold-start diagnosis |
| Traces (and OTel logs) | OpenTelemetry PHP SDK → ACA managed OTel agent (or a collector) | Application Insights | Request/dependency maps, failures |
| Application metrics (optional) | OTel metrics | Not to Application Insights via the managed agent (unsupported); use platform metrics, or a self-run collector with the Azure Monitor exporter if custom metrics are needed | Custom business metrics |
| Platform metrics | ACA built-in (requests, replicas, restarts, CPU/mem) | Azure Monitor metrics | Metric alerts (cheap) |
| Key Vault / Storage audit | Diagnostic settings | Log Analytics | Secret-access and state-access auditing |
| Cost | Cost Management budget | Email | Spend alerts at 50/80/100 % |

Initial alerts (each links to a runbook in `docs/runbooks/`): 5xx ratio > 5 % for 5 min; p95 latency > 1 s for 10 min; replica restarts > 3 in 15 min; revision provisioning failed; 401/403 spike (possible abuse or broken token config); Key Vault access denied; budget thresholds.

Cost controls on telemetry: Log Analytics daily cap, 30-day retention, trace sampling (100 % locally, ~10–20 % in Azure), DEBUG logging off outside local.

Locally the same instrumentation sends to an OTel Collector + Jaeger in Compose, so instrumentation is verified before any Azure cost. `make trace-check` (also run in CI) proves that a request produces a server span that continues the caller's trace and a child database span.

Implementation notes (milestone 3):
- Manual instrumentation with the OpenTelemetry PHP SDK: a PSR-15 middleware creates the server span (W3C trace-context extraction, HTTP semantic-convention attributes, named after the route template), and a repository decorator creates one client span per database operation. No C extension is needed.
- Export is OTLP/HTTP with JSON and happens **after** the response is sent (`fastcgi_finish_request()`), so a slow or missing collector never adds request latency.
- php-fpm shares nothing between requests, so spans are batched per request; cross-request batching is the collector's job (it sits next to the app). Export is a single attempt with a 1 s default timeout (`OTEL_EXPORTER_OTLP_TIMEOUT`), bounding how long a worker can be held during a collector outage.
- Sampling uses the standard `OTEL_TRACES_SAMPLER` / `OTEL_TRACES_SAMPLER_ARG` variables (default `parentbased_traceidratio`, ratio 1.0 locally).
- `/healthz` and `/readyz` are not traced: probes run every few seconds per replica and would dominate ingestion cost.
- Not recorded, by design: query strings, headers, bodies, SQL parameters. The Collector additionally deletes `url.query`, any `http.*.header.*` and `db.query.parameter.*` attributes.

## 8. Failure scenarios and recovery

| Scenario | Detection | Impact | Recovery / mitigation |
|---|---|---|---|
| Bad image deployed (crash, failing readiness) | Readiness probe, revision status, smoke test | None — the new revision never receives traffic | Pipeline re-activates previous digest; images are immutable and addressed by digest |
| Bad deploy that passes probes (logic bug) | 5xx / latency alerts | Partial or full | `deploy-app` manual run with previous digest (≤ 5 min); prod design adds multiple-revision mode with canary traffic split |
| Terraform change breaks infra | Plan review, `terraform test`, alert | Varies | Revert PR → re-plan → apply; state blob versioning allows state rollback; no `destroy` in pipelines |
| State corruption / accidental deletion | Plan shows unexpected diff | Pipeline blocked | Restore prior blob version / soft-deleted blob; lease lock prevents concurrent writes |
| GHCR outage while scaled to zero | Image pull errors in system logs | Cold start fails → requests fail | Accepted in dev; prod: `minReplicas ≥ 1` and/or ACR (ADR-003) |
| Key Vault unreachable or RBAC removed | Revision provisioning error, KV diagnostics | New revisions fail; running replicas keep loaded values | Role assignments managed in Terraform; KV soft delete restores deleted secrets |
| Database unavailable | `/readyz` fails, dependency failures in App Insights | Writes/reads fail; liveness stays green so replicas are not restart-looped | Managed PITR backups; documented restore runbook; retries with backoff and timeouts |
| Leaked credential | Gitleaks, GitHub secret scanning | Low — there are no long-lived cloud credentials to leak | Rotate the affected item; OIDC tokens expire in minutes |
| Cost runaway (traffic, logs, forgotten resource) | Budget alerts, LA daily cap | Money | `maxReplicas` cap, daily cap, Policy-denied SKUs, teardown checklist |
| Region outage | Azure status, availability alerts | Full outage (dev accepted) | Prod design: IaC re-deploy to paired region; for real HA add second region + Front Door (cost documented) |

## 9. Scaling path

1. **Now:** HTTP-concurrency scale rule, `0..3` replicas, 0.5 vCPU / 1 GiB total per replica.
2. **More traffic:** raise `maxReplicas`; tune `pm.max_children` so `replicas × max_children` stays below DB connection limits; add connection pooling where the DB tier supports it; cache JWKS and config.
3. **Steady load / predictable latency:** `minReplicas ≥ 1`; dedicated workload profile if cost-justified.
4. **Enterprise network posture:** VNet-integrated environment, private endpoints for Key Vault/DB/ACR, NAT gateway for fixed egress.
5. **Multi-region:** second environment in another region from the same modules, Azure Front Door, geo-replicated registry, DB read replica / geo-restore.
6. **When AKS becomes justified:** many services needing custom operators, service mesh, GPU node pools or fine-grained scheduling — not before (ADR-001).
