mock_provider "azurerm" {
  mock_resource "azurerm_key_vault" {
    defaults = {
      id = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe/providers/Microsoft.KeyVault/vaults/kv-adpl-dev-x7k2q"
    }
  }
}

variables {
  name                       = "kv-adpl-dev-x7k2q"
  resource_group_name        = "rg-adpl-dev-jpe"
  location                   = "japaneast"
  tenant_id                  = "11111111-1111-1111-1111-111111111111"
  tags                       = { env = "dev" }
  log_analytics_workspace_id = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe/providers/Microsoft.OperationalInsights/workspaces/log-adpl-dev-jpe"
  purge_protection_enabled   = false
}

run "rbac_mode_soft_delete_and_audit_logs" {
  command = apply # mocked

  assert {
    condition     = azurerm_key_vault.this.rbac_authorization_enabled && length(azurerm_key_vault.this.access_policy) == 0
    error_message = "the vault must use RBAC, not access policies"
  }
  assert {
    condition     = azurerm_key_vault.this.soft_delete_retention_days == 90
    error_message = "soft delete must keep 90 days"
  }
  assert {
    condition     = azurerm_monitor_diagnostic_setting.audit.target_resource_id == azurerm_key_vault.this.id
    error_message = "audit logs must be enabled on the vault"
  }
  assert {
    condition     = one(azurerm_monitor_diagnostic_setting.audit.enabled_log).category_group == "audit"
    error_message = "the audit category group must be collected"
  }
}

run "prod_style_vault_is_locked_down" {
  command = plan
  variables {
    purge_protection_enabled      = true
    public_network_access_enabled = false
  }

  assert {
    condition     = azurerm_key_vault.this.purge_protection_enabled && !azurerm_key_vault.this.public_network_access_enabled
    error_message = "prod settings must apply"
  }
  assert {
    condition     = azurerm_key_vault.this.network_acls[0].default_action == "Deny"
    error_message = "without public access the firewall must deny by default"
  }
}

run "too_long_name_is_rejected" {
  command = plan
  variables {
    name = "kv-adpl-production-abcdef1"
  }
  expect_failures = [var.name]
}

run "double_hyphen_is_rejected" {
  command = plan
  variables {
    name = "kv-adpl--dev"
  }
  expect_failures = [var.name]
}
