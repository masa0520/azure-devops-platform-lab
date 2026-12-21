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

run "prod_is_sized_for_availability" {
  command = apply # mocked

  assert {
    condition     = output.settings.app.min_replicas >= 1
    error_message = "prod must not scale to zero (cold starts)"
  }
  assert {
    condition     = output.settings.app.revision_mode == "Multiple"
    error_message = "prod needs multiple revisions for canary releases"
  }
  assert {
    condition     = output.settings.key_vault_purge_protection
    error_message = "prod vault must have purge protection"
  }
}

run "prod_is_not_tagged_to_expire" {
  command = apply

  assert {
    condition     = !contains(keys(module.platform.tags), "expires-on")
    error_message = "prod must not carry expires-on"
  }
  assert {
    condition     = output.resource_group_name == "rg-adpl-prod-jpe"
    error_message = "unexpected prod resource group name"
  }
}

run "prod_samples_traces" {
  command = apply

  assert {
    condition     = tonumber(output.settings.app.api_environment["OTEL_TRACES_SAMPLER_ARG"]) < 1
    error_message = "prod must sample traces to bound ingestion cost"
  }
}
