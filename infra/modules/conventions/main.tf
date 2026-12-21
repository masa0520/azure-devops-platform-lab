# Naming and tagging policy as code. No resources: every other module and
# environment takes its names and tags from here, so the rules live in one
# place and are unit-tested.
#
# Names follow Cloud Adoption Framework abbreviations:
#   <type>-<project>-<env>-<region>       e.g. rg-adpl-dev-jpe
# Key Vault names are global, 3-24 characters and allow no double hyphens,
# so they use a compact form with a random suffix: kv-adpl-dev-x7k2q.

locals {
  region_codes = {
    japaneast     = "jpe"
    japanwest     = "jpw"
    eastasia      = "eas"
    southeastasia = "sea"
    eastus        = "eus"
    westeurope    = "weu"
  }

  region = local.region_codes[var.location]
  stem   = "${var.project}-${var.environment}-${local.region}"

  names = {
    resource_group            = "rg-${local.stem}"
    log_analytics_workspace   = "log-${local.stem}"
    application_insights      = "appi-${local.stem}"
    key_vault                 = "kv-${var.project}-${var.environment}-${var.unique_suffix}"
    app_identity              = "id-${var.project}-app-${var.environment}"
    container_app_environment = "cae-${local.stem}"
    container_app             = "ca-${var.project}-api-${var.environment}"
  }

  tags = merge(
    {
      project       = var.project
      env           = var.environment
      owner         = var.owner
      "cost-center" = var.cost_center
      "managed-by"  = "terraform"
    },
    var.expires_on == null ? {} : { "expires-on" = var.expires_on },
  )
}
