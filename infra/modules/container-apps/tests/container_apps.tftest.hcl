mock_provider "azurerm" {
  mock_resource "azurerm_container_app_environment" {
    defaults = {
      id = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe/providers/Microsoft.App/managedEnvironments/cae-adpl-dev-jpe"
    }
  }
}

mock_provider "azapi" {}

variables {
  resource_group_name                    = "rg-adpl-dev-jpe"
  location                               = "japaneast"
  environment_name                       = "cae-adpl-dev-jpe"
  app_name                               = "ca-adpl-api-dev"
  tags                                   = { env = "dev" }
  log_analytics_workspace_id             = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe/providers/Microsoft.OperationalInsights/workspaces/log-adpl-dev-jpe"
  application_insights_connection_string = "InstrumentationKey=00000000-0000-0000-0000-000000000000;IngestionEndpoint=https://japaneast-1.in.applicationinsights.azure.com/"
  identity_id                            = "/subscriptions/00000000-0000-0000-0000-000000000000/resourceGroups/rg-adpl-dev-jpe/providers/Microsoft.ManagedIdentity/userAssignedIdentities/id-adpl-app-dev"
  initial_images = {
    edge = "ghcr.io/example/adpl-edge@sha256:1111111111111111111111111111111111111111111111111111111111111111"
    api  = "ghcr.io/example/adpl-api@sha256:2222222222222222222222222222222222222222222222222222222222222222"
  }
  api_environment = {
    APP_ENV     = "dev"
    AUTH_ISSUER = "https://login.microsoftonline.com/11111111-1111-1111-1111-111111111111/v2.0"
  }
  api_secrets = {
    CURSOR_SIGNING_KEY = "https://kv-adpl-dev-x7k2q.vault.azure.net/secrets/cursor-signing-key"
  }
}

run "dev_scales_to_zero_with_a_hard_cap" {
  command = plan

  assert {
    condition     = azurerm_container_app.api.template[0].min_replicas == 0 && azurerm_container_app.api.template[0].max_replicas == 2
    error_message = "dev must scale to zero and cap replicas"
  }
  assert {
    condition     = azurerm_container_app.api.template[0].http_scale_rule[0].concurrent_requests == "20"
    error_message = "HTTP concurrency scale rule missing"
  }
}

run "exactly_two_containers_edge_then_api" {
  command = plan

  # lifecycle.ignore_changes lists container[0] and container[1]: if a
  # container is added or reordered, this test fails before images drift.
  assert {
    condition     = length(azurerm_container_app.api.template[0].container) == 2
    error_message = "ignore_changes covers exactly two containers; update it together with the template"
  }
  assert {
    condition     = azurerm_container_app.api.template[0].container[0].name == "edge" && azurerm_container_app.api.template[0].container[1].name == "api"
    error_message = "container order must be edge, api"
  }
  # Consumption requires memory = 2 x vCPU per container (0.25 / 0.5Gi is the
  # smallest pair) and a valid total (0.5 vCPU / 1 GiB here).
  assert {
    condition = alltrue([for c in azurerm_container_app.api.template[0].container :
    c.cpu == 0.25 && c.memory == "0.5Gi"])
    error_message = "each container must use the valid 0.25 vCPU / 0.5Gi pair"
  }
  assert {
    condition     = sum([for c in azurerm_container_app.api.template[0].container : c.cpu]) == 0.5
    error_message = "the app must stay at 0.5 vCPU / 1 GiB in total"
  }
}

run "https_only_ingress_on_the_edge" {
  command = plan

  assert {
    condition     = azurerm_container_app.api.ingress[0].allow_insecure_connections == false && azurerm_container_app.api.ingress[0].target_port == 8080
    error_message = "ingress must be HTTPS-only and target nginx on 8080"
  }
}

run "probes_match_the_health_endpoints" {
  command = plan

  assert {
    condition     = azurerm_container_app.api.template[0].container[0].liveness_probe[0].path == "/healthz" && azurerm_container_app.api.template[0].container[0].readiness_probe[0].path == "/readyz"
    error_message = "liveness must use /healthz and readiness /readyz"
  }
  assert {
    condition     = azurerm_container_app.api.template[0].container[0].startup_probe[0].path == "/healthz"
    error_message = "a startup probe protects slow cold starts"
  }
}

run "secrets_come_from_key_vault_via_the_identity" {
  command = plan

  assert {
    condition = alltrue([for s in azurerm_container_app.api.secret :
    s.key_vault_secret_id != null && s.identity == var.identity_id && s.value == null])
    error_message = "every secret must be a Key Vault reference resolved by the app identity"
  }
  assert {
    condition = anytrue([for e in azurerm_container_app.api.template[0].container[1].env :
    e.name == "CURSOR_SIGNING_KEY" && e.secret_name == "cursor-signing-key" && e.value == null])
    error_message = "secret env vars must reference the secret, not carry a value"
  }
  assert {
    condition     = azurerm_container_app.api.identity[0].type == "UserAssigned"
    error_message = "the app must run as the user-assigned identity"
  }
}

run "logs_and_traces_destinations" {
  command = plan

  assert {
    condition     = azurerm_container_app_environment.this.logs_destination == "azure-monitor"
    error_message = "logs must go through Azure Monitor diagnostic settings (no shared key)"
  }
  assert {
    condition     = azapi_update_resource.open_telemetry.body.properties.openTelemetryConfiguration.tracesConfiguration.destinations == ["appInsights"]
    error_message = "the managed OpenTelemetry agent must send traces to Application Insights"
  }
  assert {
    condition     = !contains(keys(azapi_update_resource.open_telemetry.body.properties.openTelemetryConfiguration), "metricsConfiguration")
    error_message = "metrics are not sent to Application Insights"
  }
}

run "prod_settings" {
  command = plan
  variables {
    revision_mode = "Multiple"
    min_replicas  = 1
    max_replicas  = 5
  }

  assert {
    condition     = azurerm_container_app.api.revision_mode == "Multiple" && azurerm_container_app.api.template[0].min_replicas == 1
    error_message = "prod uses multiple revisions and no scale to zero"
  }
}

run "mutable_image_tags_are_rejected" {
  command = plan
  variables {
    initial_images = {
      edge = "ghcr.io/example/adpl-edge:latest"
      api  = "ghcr.io/example/adpl-api@sha256:2222222222222222222222222222222222222222222222222222222222222222"
    }
  }
  expect_failures = [var.initial_images]
}

run "secret_looking_plain_variables_are_rejected" {
  command = plan
  variables {
    api_environment = { DB_PASSWORD = "hunter2" }
  }
  expect_failures = [var.api_environment]
}

run "non_key_vault_secret_uris_are_rejected" {
  command = plan
  variables {
    api_secrets = { CURSOR_SIGNING_KEY = "https://evil.example.com/secrets/x" }
  }
  expect_failures = [var.api_secrets]
}

run "versioned_secret_uris_are_rejected" {
  command = plan
  variables {
    # A pinned version would never pick up a rotated secret.
    api_secrets = { CURSOR_SIGNING_KEY = "https://kv-adpl-dev-x7k2q.vault.azure.net/secrets/cursor-signing-key/0123456789abcdef" }
  }
  expect_failures = [var.api_secrets]
}

run "replica_cap_is_enforced" {
  command = plan
  variables {
    max_replicas = 50
  }
  expect_failures = [var.max_replicas]
}
