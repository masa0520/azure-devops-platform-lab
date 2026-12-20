output "names" {
  description = "Resource names for this environment."
  value       = local.names
}

output "tags" {
  description = "Mandatory tags for every taggable resource."
  value       = local.tags
}

output "region_code" {
  description = "Short region code used in names."
  value       = local.region
}
