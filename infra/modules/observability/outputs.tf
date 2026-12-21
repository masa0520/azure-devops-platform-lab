output "log_analytics_workspace_id" {
  description = "Log Analytics workspace resource ID."
  value       = azurerm_log_analytics_workspace.this.id
}

output "application_insights_id" {
  description = "Application Insights resource ID."
  value       = azurerm_application_insights.this.id
}

output "application_insights_connection_string" {
  description = "Ingestion endpoint for the managed OpenTelemetry agent. Not a credential, but kept out of logs."
  value       = azurerm_application_insights.this.connection_string
  sensitive   = true
}

output "daily_quota_gb" {
  description = "Effective daily ingestion cap."
  value       = azurerm_log_analytics_workspace.this.daily_quota_gb
}

output "retention_in_days" {
  description = "Effective log retention."
  value       = azurerm_log_analytics_workspace.this.retention_in_days
}
