output "resource_group_name" {
  description = "Resource group name."
  value       = azurerm_resource_group.this.name
}

output "api_fqdn" {
  description = "Public host name of the API."
  value       = module.container_apps.app_fqdn
}

output "container_app_name" {
  description = "Container app name (the deploy workflow targets it)."
  value       = module.container_apps.app_name
}

output "key_vault_id" {
  description = "Key Vault resource ID."
  value       = module.key_vault.id
}

output "app_identity_client_id" {
  description = "Client ID of the app's managed identity."
  value       = module.app_identity.client_id
}

output "tags" {
  description = "Tags applied to the environment's resources."
  value       = azurerm_resource_group.this.tags
}

output "settings" {
  description = "Effective cost, availability and security settings of this environment (for review and tests)."
  value = {
    app                        = module.container_apps.settings
    log_daily_quota_gb         = module.observability.daily_quota_gb
    log_retention_in_days      = module.observability.retention_in_days
    key_vault_purge_protection = module.key_vault.purge_protection_enabled
    app_identity_roles         = module.app_identity.role_assignments
  }
}
