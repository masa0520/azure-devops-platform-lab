# observability

Log Analytics workspace and workspace-based Application Insights.

Daily ingestion cap is mandatory (`daily_quota_gb`, 0 < cap ≤ 5); retention 30–730 days, default 30 (included in price). Log Analytics accepts no shared-key ingestion. Outputs the workspace ID and the Application Insights connection string (sensitive).

Alert rules and the action group are added in milestone 10.

Tests: `terraform -chdir=infra/modules/observability test` (mock providers, no Azure access). All checks: `make infra`.
