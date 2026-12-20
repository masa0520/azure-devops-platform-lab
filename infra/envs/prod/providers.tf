# Credentials come from the environment, never from code: GitHub OIDC in the
# pipelines (ARM_USE_OIDC, ARM_CLIENT_ID, ARM_TENANT_ID, ARM_SUBSCRIPTION_ID),
# Azure CLI for the owner.
provider "azurerm" {
  # Resource providers are registered once by the bootstrap, so pipeline
  # identities do not need subscription-wide registration rights.
  resource_provider_registrations = "none"
  storage_use_azuread             = true

  features {
    key_vault {
      # Never purge on destroy; recover a soft-deleted vault of the same name.
      purge_soft_delete_on_destroy    = false
      recover_soft_deleted_key_vaults = true
    }
    resource_group {
      prevent_deletion_if_contains_resources = true
    }
  }
}

provider "azapi" {}
