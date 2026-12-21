# key-vault

Key Vault in RBAC mode with audit logs to Log Analytics.

No access policies; soft delete 90 days; `purge_protection_enabled` is required (prod true, dev false). Terraform never writes secret values: the owner sets them out of band, so they never reach state.

Public endpoint with firewall default Allow until milestone 11 (private endpoint). The reasons are in `main.tf` and docs/security.md.

Tests: `terraform -chdir=infra/modules/key-vault test` (mock providers, no Azure access). All checks: `make infra`.
