mock_provider "azurerm" {
  source = "./tests"
}

mock_provider "azapi" {}

# time_sleep would really wait 120 s; the mock skips it.
mock_provider "time" {}

variables {
  initial_images = {
    edge = "ghcr.io/example/adpl-edge@sha256:1111111111111111111111111111111111111111111111111111111111111111"
    api  = "ghcr.io/example/adpl-api@sha256:2222222222222222222222222222222222222222222222222222222222222222"
  }
  api_auth_audience = "33333333-3333-3333-3333-333333333333"
}

run "dev_is_sized_for_cost" {
  command = apply # mocked: nothing is created, no credentials needed

  assert {
    condition     = output.settings.app.min_replicas == 0
    error_message = "dev must scale to zero"
  }
  assert {
    condition     = output.settings.app.max_replicas <= 2
    error_message = "dev replica cap must stay at 2 or less"
  }
  assert {
    condition     = output.settings.log_daily_quota_gb <= 0.1
    error_message = "dev log cap must stay at 0.1 GB/day or less"
  }
  assert {
    condition     = output.settings.key_vault_purge_protection == false
    error_message = "dev vault must be destroyable and recreatable"
  }
}

run "names_and_tags" {
  command = apply

  assert {
    condition     = output.resource_group_name == "rg-adpl-dev-jpe" && output.container_app_name == "ca-adpl-api-dev"
    error_message = "unexpected names"
  }
  assert {
    condition     = module.platform.tags["expires-on"] != "" && module.platform.tags["managed-by"] == "terraform"
    error_message = "dev resources must carry managed-by and expires-on"
  }
}

run "app_identity_reads_only_this_vault" {
  command = apply

  assert {
    condition     = length(output.settings.app_identity_roles) == 1
    error_message = "the app identity must hold exactly one role"
  }
  assert {
    condition     = output.settings.app_identity_roles["key_vault_secrets"].scope == module.platform.key_vault_id && output.settings.app_identity_roles["key_vault_secrets"].role == "Key Vault Secrets User"
    error_message = "the role must be scoped to this environment's vault"
  }
}

run "api_auth_points_at_the_tenant" {
  command = apply

  assert {
    condition     = output.settings.app.api_environment["AUTH_ISSUER"] == "https://login.microsoftonline.com/11111111-1111-1111-1111-111111111111/v2.0"
    error_message = "AUTH_ISSUER must be the tenant's v2.0 issuer"
  }
  assert {
    condition     = output.settings.app.api_environment["AUTH_JWKS_URI"] == "https://login.microsoftonline.com/11111111-1111-1111-1111-111111111111/discovery/v2.0/keys"
    error_message = "AUTH_JWKS_URI must be the tenant's key endpoint"
  }
  assert {
    condition     = output.settings.app.api_environment["AUTH_AUDIENCE"] == "33333333-3333-3333-3333-333333333333"
    error_message = "AUTH_AUDIENCE must be the API registration's client id"
  }
  assert {
    condition     = !contains(keys(output.settings.app.api_environment), "AUTH_JWKS_FILE") && output.settings.app.api_environment["APP_ENV"] == "dev"
    error_message = "file-based signing keys are for local only"
  }
}
