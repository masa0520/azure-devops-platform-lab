# Architecture decision records

Format: context → decision → alternatives considered → consequences. Status of all ADRs: **Proposed** until the owner approves the plan.

---

## ADR-001 — Azure Container Apps for compute (no AKS)

**Context.** One containerized API, cost ceiling close to zero, a single operator.
**Decision.** Azure Container Apps, Consumption plan.
**Alternatives.**
- *AKS* — maximum control, industry-standard, but a control plane, node pools, upgrades, ingress controller and cluster security to operate; nodes cost money 24/7. Over-engineered for one service.
- *App Service (Linux containers)* — mature, but no scale to zero on paid tiers; the free tier does not support custom containers well.
- *Azure Functions* — good for event-driven code, poor fit for a long-lived PHP-FPM web app.
- *Azure Container Instances* — no ingress, revisions or autoscaling.
**Consequences.** Free-grant pricing and scale to zero; revisions give zero-downtime deploys and rollback; KEDA-based scaling without running KEDA. Trade-offs: cold starts when scaled to zero, less control than Kubernetes, ACA-specific concepts. Migration path to AKS stays open because the workload is a standard OCI image with health endpoints.

## ADR-002 — Terraform for infrastructure as code

**Decision.** Terraform with the `azurerm` provider (5.x; 5.16 at milestone 5), and `azapi` only where `azurerm` lacks a setting.
**Alternatives.** *Bicep* — first-class Azure support, no state file, but Azure-only and less common in multi-cloud job postings. *Pulumi* — real programming languages, smaller Azure community. *ARM templates* — verbose.
**Consequences.** Portable skill set, large module ecosystem, `terraform test` with mock providers for offline tests. Cost: state must be managed securely (ADR-011); new Azure features sometimes reach `azurerm` later (fallback: `azapi` provider for specific resources).

**Implementation (milestone 5).** One gap was found: `azurerm` 5.16 has no setting for the Container Apps environment's managed OpenTelemetry agent. It is configured with one `azapi_update_resource` on `Microsoft.App/managedEnvironments@2026-07-01`, whose `appInsightsConfiguration` and `openTelemetryConfiguration` were checked against the published REST API specification. A `modules/conventions` module holds naming and tagging as tested code instead of a wiki page. Tests run with `mock_provider` only; every check is `make infra`.

## ADR-003 — GHCR (public package) first, ACR later

**Context.** Container Apps cannot pull from GHCR with a managed identity; a private GHCR image would need a GitHub PAT stored as an ACA registry secret.
**Decision.** Publish the image as a **public** GHCR package. Images contain no secrets or configuration.
**Alternatives.** *Private GHCR + PAT* — introduces a long-lived credential. *ACR Basic* (~$5/month) — managed identity pull with `AcrPull`, Azure-native vulnerability tooling, but a fixed cost.
**Consequences.** $0 and no credential. Risks: dependency on GHCR availability at cold start; image is publicly visible. Upgrade path (prod design): ACR with managed identity pull, optional geo-replication.

**Implementation (milestone 6).** `release.yml` runs as the last job of `ci.yml` on `main`, so an image is published only after tests, lint, secret scan, SAST and the image scan pass. It pushes the exact images Trivy scanned and never a mutable tag. Attestations (SLSA build provenance and CycloneDX SBOM, via `actions/attest`) need a **public repository** on GitHub Free; while this repository is private, the step is skipped and the run summary says so. GHCR packages pushed from a private repository start private, so making the package public, as this ADR decides, is a separate owner step in the package settings before milestone 8.

## ADR-004 — GitHub OIDC federation, no stored cloud credentials

**Decision.** GitHub Actions authenticates to Entra ID through workload identity federation (`azure/login` with `client-id`, `tenant-id`, `subscription-id` — none of which are secrets).
**Alternatives.** *Service principal client secret* in GitHub secrets — long-lived, must be rotated, leaks are serious. *Self-hosted runner with managed identity* — runner is a VM to pay for and patch.
**Consequences.** Tokens live minutes; nothing to rotate or leak. Federated subjects must be precise; fork PRs cannot obtain tokens (intended).

## ADR-005 — Directory per environment, not Terraform workspaces

**Decision.** `infra/envs/dev` and `infra/envs/prod` as thin root modules over shared modules.
**Alternatives.** *Workspaces* — one backend, easy to apply to the wrong environment, harder to give each environment its own identity. *Terragrunt* — strong for many environments, an extra tool for a two-environment lab.
**Consequences.** Explicit backends and identities per environment, readable diffs between environments; small duplication in root modules, accepted.

## ADR-006 — Terraform owns infrastructure; the pipeline owns the image version

**Decision.** Terraform creates the Container App with `ignore_changes` on the image of **each** container (`edge` and `api`); `deploy-app.yml` deploys both images by digest in one new revision using a narrowly scoped identity.
**Alternatives.** *Image tag as a Terraform variable* — single source of truth, but every app release becomes an infrastructure apply with broad permissions and a slower path.
**Consequences.** Fast, low-privilege app deploys and rollbacks; infra and app lifecycles are separated. Trade-off: the running image is not visible in Terraform state — recorded in deployment history and revision labels instead.

## ADR-007 — nginx + php-fpm as two containers in one Container App

**Alternatives.** *Single image with nginx + php-fpm under a supervisor* — simpler build, but two processes in one container and a weaker failure signal. *Apache mod_php* — one process, less familiar tuning. *FrankenPHP* — modern single binary, less common in existing PHP estates. *PHP built-in server* — not for production.
**Decision.** Sidecar pattern: `edge` (minimal nginx built from Alpine's package) and `api` (php-fpm) containers sharing localhost. Compose mirrors it exactly with `network_mode: service:api`, so the nginx config (`fastcgi_pass 127.0.0.1:9000`) is a static file, identical locally and in Azure.
**Revision (milestone 2).** The edge image was first based on `nginxinc/nginx-unprivileged`. Its 1.28 line had stopped receiving rebuilds and Trivy reported 19 fixable HIGH/CRITICAL CVEs; the 1.30 image lagged a security release. Building from Alpine's own `nginx` package gives the patched version, drops unused modules (geoip, image-filter, njs, xslt) and removes the need for start-up config templating.
**Consequences.** One process per container, separate scanning and probes, nginx skills reused. Two images to build; CPU/memory split between containers (0.25 vCPU / 0.5 GiB each initially). Reversible without infrastructure change beyond the container list.

## ADR-008 — Slim 4 for the sample API

**Decision.** Slim 4 (PSR-7/PSR-15) with a small set of libraries (Monolog, a JWT library with JWKS support, PDO).
**Alternatives.** *Laravel/Symfony* — productive but large; the project's focus is the platform, not the framework. *No framework* — fewer dependencies, but reinventing routing/middleware.
**Consequences.** Small attack surface and image; middleware model fits auth, logging and tracing cleanly.

## ADR-009 — OpenTelemetry for instrumentation

**Context.** There is no maintained Application Insights SDK for PHP, and the Azure Monitor OpenTelemetry Distro does not cover PHP.
**Decision.** OpenTelemetry PHP SDK exporting OTLP to the Container Apps managed OpenTelemetry agent, with an OTel Collector + Jaeger locally. The agent's Application Insights destination is configured **at environment level** by Terraform (the connection string is treated as non-secret config — security.md §4) and accepts **traces and logs, not metrics**; platform metrics come from Azure Monitor directly. If custom application metrics or app-level configuration become necessary, run an OTel Collector container with the Azure Monitor exporter instead.
**Alternatives.** *Logs only* — cheaper, no tracing. *Third-party APM* — cost, vendor lock-in.
**Consequences.** Vendor-neutral instrumentation verified locally for free; exact managed-agent capabilities must be verified at implementation.
**Implementation (milestone 3).** Manual instrumentation rather than the `ext-opentelemetry` auto-instrumentation extension: no compiled extension to track against PHP 8.6, explicit and reviewable span boundaries, and the SDK built in code (`TracerProviderFactory`) instead of environment autoloading. OTLP/HTTP with JSON avoids a protobuf/gRPC extension. The SDK's own diagnostics go through the application's JSON logger. Trade-off: new libraries (e.g. an HTTP client) are not traced automatically; each needs a decorator or middleware.

**Milestone 5 configuration.** The agent sends **traces only** to Application Insights. Logs keep the stdout → Log Analytics path (diagnostic settings), so each log line is stored once. Open item for milestone 8: Container Apps injects `OTEL_EXPORTER_OTLP_*` variables pointing at the agent; the app exports OTLP/HTTP, so the injected protocol and port must be checked on first deploy. If the agent only offers gRPC, the fallback is the OTel Collector sidecar described above.

## ADR-010 — Database: PostgreSQL locally; Azure option pending owner decision

**Decision (local).** PostgreSQL in Compose; app uses PDO with portable SQL and a migration tool.
**Azure options.**
| | Azure SQL Database serverless (free offer) | PostgreSQL Flexible Server B1ms |
|---|---|---|
| Cost | $0 within the monthly free allowance, auto-pause | ≈ $13–20/month (free 12 months if eligible) |
| Local parity | Lower (SQL Server engine, `pdo_sqlsrv` + ODBC in image) | High (same engine) |
| Entra / managed identity auth | Yes | Yes |
| Idle behaviour | Auto-pause; resume latency | Manual stop (auto-restarts after 7 days) |
**Recommendation.** PostgreSQL Flexible if free-tier eligible or a ~$15/month spend is acceptable (best parity); otherwise Azure SQL free offer (lowest cost, more image complexity).

## ADR-011 — Remote state in Azure Storage with Entra auth

**Decision.** `azurerm` backend, storage account with shared keys disabled, `use_azuread_auth = true`, blob versioning, soft delete, lease locking. Created by `infra/bootstrap` (local state, then migrated).
**Alternatives.** *Terraform Cloud/HCP* — convenient, external dependency and another identity to manage. *Local state* — not shareable, no locking for CI.
**Consequences.** Cents per month; state recoverable; access fully auditable via Entra and diagnostics.

## ADR-012 — Key Vault in RBAC mode with public endpoint in dev

**Decision.** RBAC authorization, soft delete, purge protection off in dev / on in prod, public network access with Entra RBAC in dev.
**Alternatives.** *Private endpoint in dev* — strongest posture, ≈ $8+/month plus a VNet-integrated environment. *Access policies* — legacy model, not manageable alongside Azure RBAC tooling.
**Consequences.** Low cost with identity-based protection; network isolation is a documented prod upgrade (security.md §6).

## ADR-013 — Validate Entra JWTs in the application

**Decision.** PHP middleware validates tokens (JWKS cached, RS256 only, `iss`, `aud`, `exp`, `nbf`, app roles).
**Alternatives.** *Container Apps built-in authentication (Easy Auth)* — no code, but authorization by role still needs app logic, local testing is harder, and behaviour differs between local and cloud.
**Consequences.** Identical behaviour locally and in Azure, fully unit-tested with a local key pair; the app owns a security-critical component, so it uses a maintained library and strict tests.
**Implementation (milestone 4).** `firebase/php-jwt` (maintained by Google, no transitive dependencies) does signature and time checks; our `TokenVerifier` adds what it does not: header pre-check (RS256 + `kid` only, before any key lookup), required `exp`, exact `iss`, `aud` from an allow-list, a client id (`azp`/`appid`), and `idtyp` = `app`/`user`. The last one is what actually separates access tokens from ID tokens: with v2.0 tokens an ID token can have the API's client id as audience and carry `azp` and app roles, but never `idtyp`. Keys come from Entra's JWKS through a file cache (php-fpm keeps no memory between requests): one-hour TTL, one early reload per 5 minutes for an unknown `kid` (rotation), last good keys kept through an outage. Permissions are checked per route from app roles or delegated scopes. Locally `scripts/dev-auth.py` mints tokens with a generated key; the private key never enters an image. Requirements for the API app registration (milestone 8, in Terraform): v2.0 access tokens (`requested_access_token_version = 2`), the optional access-token claim `idtyp`, and **no redirect URIs**, so no one can sign in to the API registration itself and obtain an ID token for it. Signing-key fetches are serialised across php-fpm workers with a file lock.

## ADR-014 — Single region for dev; multi-region only designed

**Decision.** One region (proposed: Japan East).
**Consequences.** Region outage = dev outage, accepted. Prod design documents redeploy-to-paired-region (IaC) and the cost of real HA (second environment + Front Door).

## ADR-015 — Scan tools as pinned, checksum-verified binaries

**Context.** CI needs Trivy, Semgrep, Gitleaks, hadolint and actionlint, and local runs must produce the same results.
**Decision.** `tools/versions.env` pins each tool's version and SHA-256; `scripts/install-tools.sh` downloads release binaries, verifies the checksum **before** unpacking, and installs to `.tools/`. Semgrep is installed from a fully hash-locked requirements file (`pip --require-hashes`). Make targets and CI jobs call the same commands.
**Alternatives.** *Marketplace actions* (e.g. `trivy-action`) — convenient, but third-party code runs with the job's token, and tag-based references have been hijacked in real supply-chain incidents; behaviour also differs from local runs. *Tool Docker images* — reproducible by digest, but anonymous Docker Hub rate limits were hit during development.
**Consequences.** One source of truth, identical local/CI behaviour, minimal third-party actions (only GitHub's own, pinned by commit SHA). Cost: version bumps are manual (checksums must be re-verified), which is also the point.
