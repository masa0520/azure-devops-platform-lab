# Key Vault in RBAC mode (no access policies), with audit logs.
# Secrets are created out of band by the owner, never by Terraform, so their
# values never enter Terraform state (docs/security.md).

# No prevent_destroy: it cannot depend on a variable, and dev must be
# destroyable. Prod is protected by purge protection + 90-day soft delete
# (a deleted vault is recoverable), the resource-group delete guard in the
# provider features, and a reviewed plan before every apply.
# tflint-ignore: azurerm_resources_missing_prevent_destroy
resource "azurerm_key_vault" "this" {
  name                       = var.name
  resource_group_name        = var.resource_group_name
  location                   = var.location
  tenant_id                  = var.tenant_id
  sku_name                   = "standard"
  rbac_authorization_enabled = true
  soft_delete_retention_days = 90
  # Off in dev only (prod passes true, asserted by envs/prod tests): dev must
  # be destroyable and recreatable under the same name.
  #trivy:ignore:AVD-AZU-0016
  purge_protection_enabled      = var.purge_protection_enabled
  public_network_access_enabled = var.public_network_access_enabled
  tags                          = var.tags

  network_acls {
    # Accepted risk until milestone 11 (private endpoint + VNet-integrated
    # environment): Consumption Container Apps without a VNet have no fixed
    # egress IP, so the vault cannot be IP-restricted without breaking Key
    # Vault references. Access is RBAC-only (no access policies, no keys),
    # every read is audit-logged, and the app identity holds Secrets User on
    # this vault alone. docs/security.md records the risk.
    #trivy:ignore:AVD-AZU-0013
    default_action = var.public_network_access_enabled ? "Allow" : "Deny"
    bypass         = "AzureServices"
  }
}

resource "azurerm_monitor_diagnostic_setting" "audit" {
  name                       = "to-log-analytics"
  target_resource_id         = azurerm_key_vault.this.id
  log_analytics_workspace_id = var.log_analytics_workspace_id

  enabled_log {
    category_group = "audit"
  }
}
