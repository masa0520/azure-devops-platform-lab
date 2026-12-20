mock_provider "azurerm" {
  mock_resource "azurerm_log_analytics_workspace" {
    defaults = {
      id = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe/providers/Microsoft.OperationalInsights/workspaces/log-adpl-dev-jpe"
    }
  }
}

variables {
  resource_group_name          = "rg-adpl-dev-jpe"
  location                     = "japaneast"
  log_analytics_workspace_name = "log-adpl-dev-jpe"
  application_insights_name    = "appi-adpl-dev-jpe"
  tags                         = { env = "dev" }
  daily_quota_gb               = 0.1
}

run "cost_and_auth_defaults" {
  command = plan

  assert {
    condition     = azurerm_log_analytics_workspace.this.daily_quota_gb == 0.1 && azurerm_log_analytics_workspace.this.retention_in_days == 30
    error_message = "daily cap and 30-day retention must be set"
  }
  assert {
    condition     = azurerm_log_analytics_workspace.this.local_authentication_enabled == false
    error_message = "shared-key ingestion must be disabled"
  }
  assert {
    condition     = azurerm_log_analytics_workspace.this.tags["env"] == "dev" && azurerm_application_insights.this.tags["env"] == "dev"
    error_message = "tags must be applied"
  }
}

run "application_insights_is_workspace_based" {
  command = apply # mocked: nothing is created

  assert {
    condition     = azurerm_application_insights.this.workspace_id == azurerm_log_analytics_workspace.this.id
    error_message = "Application Insights must store data in the Log Analytics workspace"
  }
}

run "unlimited_ingestion_is_rejected" {
  command = plan
  variables {
    daily_quota_gb = -1
  }
  expect_failures = [var.daily_quota_gb]
}

run "short_retention_is_rejected" {
  command = plan
  variables {
    retention_in_days = 7
  }
  expect_failures = [var.retention_in_days]
}
