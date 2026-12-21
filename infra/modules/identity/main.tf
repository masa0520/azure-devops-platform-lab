# User-assigned managed identity for the application: no secrets anywhere.
# Least privilege is enforced by the variable validation: only an allow-list
# of data-plane roles, each on one resource (never a resource group or the
# subscription).

resource "azurerm_user_assigned_identity" "this" {
  name                = var.name
  resource_group_name = var.resource_group_name
  location            = var.location
  tags                = var.tags
}

resource "azurerm_role_assignment" "this" {
  for_each = var.role_assignments

  scope                = each.value.scope
  role_definition_name = each.value.role_definition_name
  principal_id         = azurerm_user_assigned_identity.this.principal_id
  # Avoids a race with Entra replication right after the identity is created.
  principal_type = "ServicePrincipal"
}
