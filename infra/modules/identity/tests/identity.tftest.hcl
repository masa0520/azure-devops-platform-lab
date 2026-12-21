mock_provider "azurerm" {
  mock_resource "azurerm_user_assigned_identity" {
    defaults = {
      principal_id = "55555555-5555-5555-5555-555555555555"
    }
  }
}

variables {
  name                = "id-adpl-app-dev"
  resource_group_name = "rg-adpl-dev-jpe"
  location            = "japaneast"
  tags                = { env = "dev" }
  role_assignments = {
    key_vault = {
      role_definition_name = "Key Vault Secrets User"
      scope                = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe/providers/Microsoft.KeyVault/vaults/kv-adpl-dev-x7k2q"
    }
  }
}

run "reader_role_on_one_vault" {
  command = apply # mocked

  assert {
    condition     = azurerm_role_assignment.this["key_vault"].principal_id == azurerm_user_assigned_identity.this.principal_id
    error_message = "the role must be granted to this identity"
  }
  assert {
    condition     = azurerm_role_assignment.this["key_vault"].principal_type == "ServicePrincipal"
    error_message = "principal_type must be set"
  }
}

run "broad_roles_are_rejected" {
  command = plan
  variables {
    role_assignments = {
      oops = {
        role_definition_name = "Contributor"
        scope                = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe/providers/Microsoft.KeyVault/vaults/kv"
      }
    }
  }
  expect_failures = [var.role_assignments]
}

run "resource_group_scope_is_rejected" {
  command = plan
  variables {
    role_assignments = {
      wide = {
        role_definition_name = "Key Vault Secrets User"
        scope                = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe"
      }
    }
  }
  expect_failures = [var.role_assignments]
}
