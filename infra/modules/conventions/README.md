# conventions

Naming and tagging policy as code. Creates no resources.

Outputs `names` (CAF abbreviations: `rg-adpl-dev-jpe`, `ca-adpl-api-dev`, `kv-adpl-dev-<suffix>`, …), `tags` (project, env, owner, cost-center, managed-by, and expires-on for dev) and `region_code`.

Rejects unknown environments and regions, email addresses as owner, a missing expiry date in dev and an expiry date in prod.

Tests: `terraform -chdir=infra/modules/conventions test` (mock providers, no Azure access). All checks: `make infra`.
