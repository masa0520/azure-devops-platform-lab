# One environment of the platform: resource group, observability, Key Vault,
# app identity and the Container Apps API. envs/dev and envs/prod call this
# with different settings, so both are built from the same tested wiring.

module "conventions" {
  source = "../conventions"

  environment   = var.environment
  location      = var.location
  unique_suffix = var.unique_suffix
  owner         = var.owner
  cost_center   = var.cost_center
  expires_on    = var.expires_on
}

locals {
  names = module.conventions.names
  tags  = module.conventions.tags
}

resource "azurerm_resource_group" "this" {
  name     = local.names.resource_group
  location = var.location
  tags     = local.tags
}

module "observability" {
  source = "../observability"

  resource_group_name          = azurerm_resource_group.this.name
  location                     = var.location
  log_analytics_workspace_name = local.names.log_analytics_workspace
  application_insights_name    = local.names.application_insights
  daily_quota_gb               = var.log_daily_quota_gb
  retention_in_days            = var.log_retention_in_days
  tags                         = local.tags
}

module "key_vault" {
  source = "../key-vault"

  name                       = local.names.key_vault
  resource_group_name        = azurerm_resource_group.this.name
  location                   = var.location
  tenant_id                  = var.tenant_id
  log_analytics_workspace_id = module.observability.log_analytics_workspace_id
  purge_protection_enabled   = var.key_vault_purge_protection
  tags                       = local.tags
}

module "app_identity" {
  source = "../identity"

  name                = local.names.app_identity
  resource_group_name = azurerm_resource_group.this.name
  location            = var.location
  tags                = local.tags

  role_assignments = {
    key_vault_secrets = {
      role_definition_name = "Key Vault Secrets User"
      scope                = module.key_vault.id
    }
  }
}

# Entra role assignments can take a few minutes to take effect. Wait before
# the first revision tries to resolve its Key Vault references, so it does
# not start without its secrets. Only delays creation; later plans are no-ops.
resource "time_sleep" "role_propagation" {
  create_duration = "120s"

  triggers = {
    roles = jsonencode(module.app_identity.role_assignments)
  }
}

module "container_apps" {
  source = "../container-apps"

  resource_group_name                    = azurerm_resource_group.this.name
  location                               = var.location
  environment_name                       = local.names.container_app_environment
  app_name                               = local.names.container_app
  tags                                   = local.tags
  log_analytics_workspace_id             = module.observability.log_analytics_workspace_id
  application_insights_connection_string = module.observability.application_insights_connection_string
  identity_id                            = module.app_identity.id
  revision_mode                          = var.revision_mode
  min_replicas                           = var.min_replicas
  max_replicas                           = var.max_replicas
  initial_images                         = var.initial_images

  # Matches the app's configuration contract (app/src/**/*Config.php).
  # Database settings arrive with the database module (milestone 9).
  api_environment = {
    APP_ENV                 = var.environment
    LOG_LEVEL               = var.log_level
    OTEL_SERVICE_NAME       = "adpl-api"
    OTEL_TRACES_SAMPLER_ARG = tostring(var.trace_sample_ratio)
    AUTH_ISSUER             = "https://login.microsoftonline.com/${var.tenant_id}/v2.0"
    AUTH_AUDIENCE           = var.api_auth_audience
    AUTH_JWKS_URI           = "https://login.microsoftonline.com/${var.tenant_id}/discovery/v2.0/keys"
  }

  # The identity must be able to read secrets before the first revision
  # resolves its Key Vault references.
  depends_on = [time_sleep.role_propagation]
}
