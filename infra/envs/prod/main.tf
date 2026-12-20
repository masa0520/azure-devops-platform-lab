# Prod: designed and validated, NOT deployed in this lab (milestone 11 adds
# the network design: VNet, private endpoints, ACR). Differences from dev:
# always-on replica, multiple revisions for canary releases, purge
# protection, larger log cap, sampled traces.

data "azurerm_client_config" "current" {}

module "platform" {
  source = "../../modules/platform"

  environment   = "prod"
  location      = var.location
  unique_suffix = var.unique_suffix
  owner         = var.owner
  cost_center   = var.cost_center
  tenant_id     = data.azurerm_client_config.current.tenant_id

  log_daily_quota_gb         = 1
  log_retention_in_days      = 90
  key_vault_purge_protection = true
  revision_mode              = "Multiple"
  min_replicas               = 1
  max_replicas               = 5
  trace_sample_ratio         = 0.1

  initial_images    = var.initial_images
  api_auth_audience = var.api_auth_audience
}
