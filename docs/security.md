# Security architecture

Status: **Proposed**. Principles: identity over secrets, least privilege per pipeline stage, everything scanned before it ships, defence in depth sized to a cost-conscious lab — with the production upgrade path documented.

## 1. Assets and trust boundaries

| Asset | Why it matters |
|---|---|
| Azure subscription control plane | Whoever can write to it can run anything and spend money |
| Terraform state | Contains resource IDs and may contain sensitive attributes |
| Pipeline identities | Bridge from GitHub to Azure |
| Container images | What actually runs in production |
| Key Vault secrets | Remaining credentials (kept to a minimum) |
| API data | Items stored in the database |

Trust boundaries: (1) developer workstation → GitHub, (2) GitHub Actions → Azure (OIDC), (3) Internet → Container Apps ingress, (4) Container App → Key Vault / database (managed identity), (5) Container App → GHCR (image pull).

## 2. Threat model (STRIDE summary)

| Threat | Example | Mitigation |
|---|---|---|
| Spoofing | Forged JWT calling the API | Signature check against Entra JWKS, strict `iss`/`aud`/`exp`/`nbf`, allow-listed algorithms (RS256 only, checked before key lookup), `exp` required, ID tokens refused (`idtyp` required, API registration has no redirect URIs), per-route permission check; tested offline incl. `alg: none`, HS256-with-public-key confusion, tampered claims and wrong-key signatures |
| Spoofing | Another repo/workflow assuming the deploy identity | Federated credential subject pinned to the repository + environment (`…:environment:<env>`, in whatever subject format — classic or ID-based — the repository's tokens actually carry); audience `api://AzureADTokenExchange` |
| Tampering | Modified image between build and deploy | Deploy by digest only; build provenance attestation; verify attestation before deploy |
| Tampering | Malicious change to workflows or Terraform | Branch protection, required reviews, CODEOWNERS on `.github/` and `infra/`, plan reviewed before apply |
| Repudiation | "Who changed that?" | Changes only through PRs; Azure Activity Log; Key Vault and state storage diagnostic logs |
| Information disclosure | Secret committed to Git | Gitleaks pre-commit + CI, GitHub secret scanning + push protection, `.gitignore` for `*.tfvars` except non-secret `*.auto.tfvars`, `.env*` |
| Information disclosure | Secrets in logs | Log allow-list fields; tokens/Authorization headers never logged; Terraform `sensitive = true`; Actions masking |
| Denial of service | Request flood → cost and outage | `maxReplicas` cap, nginx request-size and time limits, Entra auth on all non-health routes, budget alert. Per-client rate limiting is not done in nginx: behind the Container Apps ingress every request arrives from the ingress proxy's address, so it would throttle all clients together (prod design: Front Door WAF rate rules) |
| Elevation of privilege | Compromised dependency in pipeline | SHA-pinned actions, minimal `permissions`, no secrets in CI jobs, Dependabot, separate identities per stage |
| Elevation of privilege | Container breakout | Fixed non-root UIDs, read-only rootfs (Compose), all capabilities dropped, `no-new-privileges`, minimal Alpine base without build tools, Trivy gate on fixable HIGH/CRITICAL CVEs |

## 3. Identity and access

No client secrets, certificates or storage account keys are used anywhere.

| Identity | Type | Used by | Permissions (scope) |
|---|---|---|---|
| `id-gh-plan` | User-assigned MI + federated credential (`pull_request`) | `infra-ci.yml` plan job | Reader (lab RGs); Storage Blob Data Contributor (tfstate container only — needed for state lease) |
| `id-gh-apply` | User-assigned MI + federated credential (`environment:dev-infra`) | `deploy-infra.yml` | Contributor (dev RG); Role Based Access Control Administrator **with an ABAC condition** that constrains all three dimensions: role definition (Key Vault Secrets User / AcrPull only), principal (the app identity's object ID only) and scope (granted on the specific Key Vault / registry, never the RG). Write and delete of role assignments are both conditioned; Storage Blob Data Contributor (tfstate) |
| `id-gh-deploy` | User-assigned MI + federated credential (`environment:dev`) | `deploy-app.yml` | Custom role on the single Container App: `Microsoft.App/containerApps/read|write`, `revisions/*`, `operations/read` |
| `id-adpl-app-dev` | User-assigned MI | Container App runtime | Key Vault Secrets User (one vault); DB Entra login (milestone 9); AcrPull later |
| API app registration | Entra app | Protects the API | Exposes app roles `Items.Read`, `Items.Write` |
| Client app registration | Entra app | Test caller | Granted app roles; its credential is a federated credential or short-lived certificate — never committed |
| Owner (human) | Entra user | Bootstrap, approvals | MFA required; uses PIM/just-in-time elevation if available; day-to-day work needs no Owner role |

Notes:
- Managed identities are preferred over app registrations for pipeline identities: no credential exists to leak, and they live in the subscription as code.
- Separating plan/apply/deploy means a compromised PR job can only read, and an app deploy cannot change infrastructure or permissions.
- GitHub Environments `dev-infra` and `dev` require owner approval; protection rules restrict them to `main`.

## 4. Secrets management

| Item | Storage | Notes |
|---|---|---|
| Database credentials | **None** — Entra token auth via managed identity | Removes the most common secret entirely |
| App Insights connection string | **Not treated as a secret.** Terraform passes it from the App Insights resource to the environment-level OTel agent configuration | It is an ingestion endpoint + instrumentation key, not a credential (Microsoft documents it as non-secret); it lives in Terraform state, which is access-controlled (ADR-011). Never committed to Git |
| Demonstration secret (e.g. an HMAC key for signed pagination cursors) | Value created **out of band** by the owner (`az keyvault secret set`) → ACA Key Vault secret reference via managed identity → env var | Terraform references the secret *name/URI* only, so the value never enters tfvars, state or pipeline logs. Proves the reference path end to end |
| Infracost API key (optional) | GitHub Actions secret | Only secret in GitHub; not a cloud credential |
| Local development values | `.env` (git-ignored) with an `.env.example` template | Local DB password is a throwaway value |

Key Vault configuration: RBAC authorization (no access policies), soft delete (90 days), purge protection **on in prod, off in dev** (trade-off: lets dev be destroyed and recreated with the same name), diagnostic logs to Log Analytics, secrets have expiry dates where meaningful. No secret value passes through tfvars or Terraform state: Terraform creates the vault and the references; values are set out of band.

Terraform state: Entra-authenticated access only (`use_azuread_auth = true`, `shared_access_key_enabled = false`), TLS 1.2+, public blob access disabled, versioning + soft delete, state treated as sensitive.

## 5. Software supply chain

| Stage | Control |
|---|---|
| Source | `main` ruleset ([`.github/rulesets/protect-main.json`](../.github/rulesets/protect-main.json)): PR required, the five CI checks required and up to date, review threads resolved, no force push, no deletion. Zero required approvals while there is a single maintainer (CODEOWNERS records ownership; code-owner review is turned on once a second reviewer exists). Signed commits optional |
| Dependencies | `composer.lock` committed, `composer audit`, Dependabot (Composer, Docker, GitHub Actions, Terraform) |
| SAST | Semgrep (`p/php`, `p/owasp-top-ten`, `p/secrets`, custom rules for unsafe SQL and logging of headers) |
| Secrets | Gitleaks pre-commit and CI; GitHub secret scanning with push protection |
| Container | Multi-stage build, pinned base image digests, Trivy image scan (fail on fixable HIGH/CRITICAL), SBOM (CycloneDX) |
| IaC | TFLint (azurerm ruleset), Trivy config scan, `terraform test` asserting secure defaults and rejecting insecure input (`make infra`, `infra-ci.yml`) |
| Provenance | `actions/attest` (SLSA build provenance + CycloneDX SBOM) on the pushed digest. Planned (milestone 8): the deploy workflow verifies the attestation with `gh attestation verify` before it deploys; today the check is manual (README → Releases). Needs a public repository on GitHub Free (the repository is public since milestone 6; images published while it was private carry no attestation) |
| Actions | Every action pinned to a full commit SHA (enforced by the repository setting, not only by convention); default `GITHUB_TOKEN` read-only, Actions cannot create or approve PRs; workflows from fork PRs need approval for every external contributor; the publish job runs only in this repository, on `main` |
| Disclosure | [`SECURITY.md`](../SECURITY.md): GitHub private vulnerability reporting; Dependabot alerts and security updates on |
| Reporting | All scanners upload SARIF to GitHub code scanning; exceptions recorded in `.trivyignore` / `.semgrepignore` with reason and expiry |

## 6. Runtime and network security

**Dev (cost-conscious):**
- ACA ingress HTTPS-only (`allow_insecure_connections = false`, so plain HTTP is redirected), TLS certificate managed by the platform.
- Optional IP restrictions on ingress for the lab.
- Key Vault and database use public endpoints protected by Entra RBAC and service firewalls where possible — consumption ACA without VNet has no fixed egress IP, so IP allow-lists are not reliable.
- Containers: fixed non-root UIDs (php-fpm 82, nginx 10101), no privileged ports (nginx on 8080), application code owned by root and not writable by the process, health endpoints expose no internals. Locally the root filesystem is read-only with a tmpfs `/tmp`, all Linux capabilities are dropped and `no-new-privileges` is set, which proves the images need none of them. Container Apps does not expose these settings today (to be re-checked at milestone 8), so in Azure the guarantee rests on the non-root user and file ownership.
- nginx: security headers (`X-Content-Type-Options`, `Content-Security-Policy: default-src 'none'`, `Strict-Transport-Security`), `server_tokens off`, body-size limit and client timeouts; only Alpine's core nginx package, no optional modules.
- PHP: `expose_php=Off`, `display_errors=Off`, prepared statements only, strict input validation, RFC 7807 error bodies without stack traces.

**Accepted scanner findings (milestone 5).** Two Trivy rules are suppressed inline, each with its reason in the code:

- `AVD-AZU-0013` (Key Vault firewall default `Allow`): see the bullet above. Access stays RBAC-only and audit-logged, and the app identity can read secrets from this one vault only. Removed when milestone 11 adds private endpoints.
- `AVD-AZU-0016` (purge protection off): dev only, so the environment can be destroyed and recreated. Prod sets it on, and `envs/prod` tests assert it.

TFLint's `azurerm_resources_missing_prevent_destroy` is also suppressed on the vault: `prevent_destroy` cannot depend on a variable, and dev must be destroyable. Prod relies on purge protection, soft delete and plan review instead.

Guardrails enforced as variable validation, so a bad change fails `terraform test` before any plan: images must be pinned by digest; secret-looking variable names must come from Key Vault; secret references must be versionless Key Vault URIs; the app identity can only receive Key Vault Secrets User, AcrPull or Monitoring Metrics Publisher, each on a single resource; log ingestion must have a daily cap.

**Prod design (documented, not deployed — cost in cost-management.md):** VNet-integrated environment, private endpoints + private DNS for Key Vault/DB/ACR, public network access disabled, NAT gateway for fixed egress, optional Front Door with WAF, Defender for Containers.

## 7. Residual risks (accepted for dev)

| Risk | Why accepted | Upgrade path |
|---|---|---|
| Public endpoints for Key Vault/DB | Private networking adds ≈ $40+/month | Private endpoints (prod design) |
| Public image on GHCR | No credentials needed; image contains no secrets | ACR with AcrPull via managed identity |
| Single region | Cost | Multi-region design in architecture.md §9 |
| Owner account has broad rights | Single-person lab | PIM, break-glass account, separate admin identity |

## 8. Incident response (lab scale)

1. Detect (alert, scanner, GitHub notice). 2. Contain: disable the affected workflow / remove federated credential / scale app to 0 / revoke role assignment. 3. Rotate anything affected. 4. Recover via PR-driven redeploy. 5. Write a short post-incident note in `docs/runbooks/`.
