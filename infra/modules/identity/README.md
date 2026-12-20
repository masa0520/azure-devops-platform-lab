# identity

The application's user-assigned managed identity and its role assignments.

`role_assignments` only accepts Key Vault Secrets User, AcrPull or Monitoring Metrics Publisher, each scoped to one resource (never a resource group or subscription).

Pipeline identities are created separately by `infra/bootstrap` (milestone 7).

Tests: `terraform -chdir=infra/modules/identity test` (mock providers, no Azure access). All checks: `make infra`.
