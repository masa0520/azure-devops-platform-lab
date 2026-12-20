# Cost management

All prices are **list-price planning estimates (USD)** from knowledge as of 2026 and must be re-checked in the Azure Pricing Calculator for the chosen region before any approval. Japan East is assumed.

## 1. Expected monthly cost — dev environment, light traffic

| Component | Pricing model | Expected | Notes |
|---|---|---|---|
| Container Apps (Consumption) | per vCPU-s / GiB-s / request, monthly free grant (≈180k vCPU-s, 360k GiB-s, 2M requests per subscription) | **$0** | Scale to zero; grant covers lab traffic **only if no other Container Apps usage in the subscription consumes it** — over-grant case below |
| Container Apps environment (consumption) | no base fee | $0 | Dedicated workload profiles are denied by Policy |
| Log Analytics + App Insights | per GB ingested; 5 GB/month free (allowance is per **billing account**, not per workspace — confirm for the subscription); 31 days retention included at no charge — the lab configures 30 | **$0–1** | Daily cap + sampling |
| Key Vault (Standard) | per 10k operations | < $0.10 | |
| Storage (Terraform state) | GB + transactions | < $0.10 | |
| Alert rules | per metric time series / per log alert rule | $0.10–2 | Prefer metric alerts; few log alerts |
| Budget, Policy (built-in), Entra app registrations, managed identities | free | $0 | |
| GHCR (public package), GitHub Actions (public repo) | free | $0 | Private repo: 2,000 Actions min/month free |
| **Subtotal without database** | | **≈ $0–3** | |
| Database (milestone 9) | Option A: Azure SQL Database serverless **free offer** (monthly vCore-s allowance, auto-pause) / Option B: PostgreSQL Flexible Server Burstable B1ms (≈ $13–20 incl. storage; 12-month free for eligible new accounts) | **$0–20** | Requires your decision |

## 2. Hidden cost risks

| Risk | Why it costs | Guardrail |
|---|---|---|
| `minReplicas` > 0 left on | Always-on compute: ≈ $25–40/month at active rates for 0.5 vCPU / 1 GiB **before** the free grant; the grant offsets part of it only if it is not already used elsewhere | Terraform default 0 in dev; `terraform test` asserts it |
| Availability tests | Standard availability tests (classic URL ping tests are retired) are billed per execution: e.g. every 5 min from 3 locations ≈ 26k runs/month. Each run also wakes the scaled-to-zero app, consuming compute | Off in dev by default |
| Verbose logging / 100 % trace sampling | Log Analytics ingestion beyond 5 GB | Daily cap, sampling (`OTEL_TRACES_SAMPLER_ARG`), INFO level, health probes excluded from tracing |
| Dedicated workload profile | Fixed hourly cost | Policy: deny |
| Private endpoints, NAT gateway, Front Door | ≈ $7 / $32 / $35+ per month each | Not in dev; documented in prod design only |
| Defender for Cloud paid plans | Per-resource monthly charges | Keep free CSPM tier; enable only with approval |
| ACR Basic/Premium | ≈ $5 / $50 per month | GHCR first (ADR-003) |
| Database left running | Fixed compute | Auto-pause (Option A) or stop schedule (Option B) |
| Log retention > 31 days, Sentinel | Per GB-month | Retention 30 days |
| Egress | Per GB out | Negligible at lab traffic |
| Leaked public endpoint abused | Requests + compute | Entra auth, `maxReplicas` cap, budget alert |

## 3. Guardrails (implemented in `infra/bootstrap`)

- Budget on the lab resource groups: alerts at 50 / 80 / 100 % of **$10/month** (proposed), plus forecast alert.
- Azure Policy: allowed locations, deny dedicated workload profiles and premium SKUs, require tags (`owner`, `env`, `expires-on`).
- `maxReplicas` cap, Log Analytics daily cap.
- Optional Infracost job on infra PRs to show the cost delta (needs a free API key stored as a GitHub secret — approval needed).
- Teardown checklist in the roadmap; teardown is performed by the owner, never by the AI assistant.

## 4. What can be tested locally for free

| Area | Local method |
|---|---|
| API, DB, migrations | Docker Compose: nginx + php-fpm + PostgreSQL; PHPUnit unit + integration tests |
| Container hardening | Run images as non-root, read-only rootfs, dropped capabilities in Compose |
| Security scanning | Semgrep, Trivy (image, fs, config), Gitleaks, `composer audit` |
| Observability | OTel SDK → OTel Collector → Jaeger in Compose; JSON log format |
| Entra JWT validation | Unit tests with a locally generated key pair and JWKS (no tenant needed) |
| Terraform | `fmt`, `init -backend=false`, `validate`, TFLint, Trivy config, `terraform test` with mock providers |
| GitHub Actions | Run on GitHub for free (public repo); `actionlint` locally |
| Key Vault references | Not emulated: the app reads plain env vars, which ACA populates from Key Vault — same code path |

**Not testable for free/offline:** real `terraform plan` (needs Azure credentials but creates nothing — still requires your approval to log in), ACA scaling behaviour, managed identity, Azure Monitor alerts.
