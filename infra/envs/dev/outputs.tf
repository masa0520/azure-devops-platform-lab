output "resource_group_name" {
  description = "Resource group name."
  value       = module.platform.resource_group_name
}

output "api_url" {
  description = "Public HTTPS URL of the API."
  value       = "https://${module.platform.api_fqdn}"
}

output "container_app_name" {
  description = "Container app name (the deploy workflow targets it)."
  value       = module.platform.container_app_name
}

output "settings" {
  description = "Effective cost, availability and security settings (review before approving a plan)."
  value       = module.platform.settings
}
