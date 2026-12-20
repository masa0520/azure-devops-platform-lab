output "id" {
  description = "Managed identity resource ID."
  value       = azurerm_user_assigned_identity.this.id
}

output "principal_id" {
  description = "Object ID of the identity, for role assignments."
  value       = azurerm_user_assigned_identity.this.principal_id
}

output "client_id" {
  description = "Client ID of the identity."
  value       = azurerm_user_assigned_identity.this.client_id
}

output "role_assignments" {
  description = "Granted roles: key => { role, scope }."
  value       = { for k, a in azurerm_role_assignment.this : k => { role = a.role_definition_name, scope = a.scope } }
}
