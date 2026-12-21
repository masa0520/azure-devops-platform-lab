# Log Analytics (all logs) and workspace-based Application Insights (traces).
#
# Secure and cost-safe defaults:
# - Daily ingestion cap is mandatory; 30-day retention (included in price).
# - Log Analytics accepts no shared-key ingestion (local auth off): Container
#   Apps sends logs through Azure Monitor diagnostic settings instead.
# - Application Insights keeps local auth on: the Container Apps managed
#   OpenTelemetry agent authenticates with the connection string. That string
#   is an ingestion endpoint + instrumentation key, not a credential
#   (docs/security.md).

resource "azurerm_log_analytics_workspace" "this" {
  name                         = var.log_analytics_workspace_name
  resource_group_name          = var.resource_group_name
  location                     = var.location
  sku                          = "PerGB2018"
  retention_in_days            = var.retention_in_days
  daily_quota_gb               = var.daily_quota_gb
  local_authentication_enabled = false
  tags                         = var.tags
}

resource "azurerm_application_insights" "this" {
  name                = var.application_insights_name
  resource_group_name = var.resource_group_name
  location            = var.location
  workspace_id        = azurerm_log_analytics_workspace.this.id
  application_type    = "other"
  # Sampling is decided in the application (OTEL_TRACES_SAMPLER_ARG).
  sampling_percentage = 100
  # Telemetry lands in the workspace, so the workspace cap applies to it too.
  tags = var.tags
}
