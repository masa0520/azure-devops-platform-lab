output "environment_id" {
  description = "Container Apps environment resource ID."
  value       = azurerm_container_app_environment.this.id
}

output "app_id" {
  description = "Container app resource ID."
  value       = azurerm_container_app.api.id
}

output "app_name" {
  description = "Container app name (the deploy workflow targets it)."
  value       = azurerm_container_app.api.name
}

output "app_fqdn" {
  description = "Public HTTPS host name of the API."
  value       = azurerm_container_app.api.ingress[0].fqdn
}

output "settings" {
  description = "Effective scaling and non-secret app settings (for review and tests)."
  value = {
    revision_mode   = azurerm_container_app.api.revision_mode
    min_replicas    = azurerm_container_app.api.template[0].min_replicas
    max_replicas    = azurerm_container_app.api.template[0].max_replicas
    api_environment = { for e in azurerm_container_app.api.template[0].container[1].env : e.name => e.value if e.value != null }
  }
}
