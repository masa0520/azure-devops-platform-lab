output "id" {
  description = "Key Vault resource ID."
  value       = azurerm_key_vault.this.id
}

output "vault_uri" {
  description = "Key Vault URI, used to build secret references."
  value       = azurerm_key_vault.this.vault_uri
}

output "purge_protection_enabled" {
  description = "Whether purge protection is on."
  value       = azurerm_key_vault.this.purge_protection_enabled
}
