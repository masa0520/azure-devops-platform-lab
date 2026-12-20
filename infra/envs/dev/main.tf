# Dev: deployed by the pipeline after approval (milestone 8). Everything is
# sized for cost: scale to zero, smallest app size, 0.1 GB/day log cap,
# purge protection off so the environment can be destroyed and recreated.

data "azurerm_client_config" "current" {}

module "platform" {
  source = "../../modules/platform"

  environment   = "dev"
  location      = var.location
  unique_suffix = var.unique_suffix
  owner         = var.owner
  cost_center   = var.cost_center
  expires_on    = "2027-06-30"
  tenant_id     = data.azurerm_client_config.current.tenant_id

  log_daily_quota_gb         = 0.1
  key_vault_purge_protection = false
  revision_mode              = "Single"
  min_replicas               = 0
  max_replicas               = 2
  trace_sample_ratio         = 1

  initial_images    = var.initial_images
  api_auth_audience = var.api_auth_audience
}
