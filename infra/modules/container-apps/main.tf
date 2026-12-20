# Container Apps environment + the API app (nginx edge + php-fpm api sidecars).
#
# - Consumption only, scale to zero in dev, hard replica cap.
# - Logs: Azure Monitor diagnostic settings to Log Analytics (no shared key).
# - Traces: the environment's managed OpenTelemetry agent to Application
#   Insights; the app sends OTLP to the agent, unchanged from local.
# - Secrets: Key Vault references resolved by the user-assigned identity.
# - Images: set once here, then owned by the deploy workflow (ignore_changes).

locals {
  # Probes and ingress hit nginx (edge); php-fpm (api) speaks FastCGI only.
  edge_port = 8080
  api_port  = 9000

  # Key Vault secret references: Container Apps secret names must be
  # lowercase alphanumerics and hyphens.
  secret_refs = { for env_name, uri in var.api_secrets : env_name => {
    name = replace(lower(env_name), "_", "-")
    uri  = uri
  } }
}

resource "azurerm_container_app_environment" "this" {
  name                = var.environment_name
  resource_group_name = var.resource_group_name
  location            = var.location
  logs_destination    = "azure-monitor"
  tags                = var.tags
}

resource "azurerm_monitor_diagnostic_setting" "environment_logs" {
  name                       = "to-log-analytics"
  target_resource_id         = azurerm_container_app_environment.this.id
  log_analytics_workspace_id = var.log_analytics_workspace_id

  enabled_log {
    category = "ContainerAppConsoleLogs"
  }
  enabled_log {
    category = "ContainerAppSystemLogs"
  }
}

# Managed OpenTelemetry agent: traces to Application Insights. Metrics are
# not sent (Application Insights does not accept them from the agent) and
# logs stay on the stdout -> Log Analytics path.
resource "azapi_update_resource" "open_telemetry" {
  type        = "Microsoft.App/managedEnvironments@2026-07-01"
  resource_id = azurerm_container_app_environment.this.id

  body = {
    properties = {
      appInsightsConfiguration = {
        connectionString = var.application_insights_connection_string
      }
      openTelemetryConfiguration = {
        tracesConfiguration = {
          destinations = ["appInsights"]
        }
      }
    }
  }
}

resource "azurerm_container_app" "api" {
  name                         = var.app_name
  resource_group_name          = var.resource_group_name
  container_app_environment_id = azurerm_container_app_environment.this.id
  revision_mode                = var.revision_mode
  tags                         = var.tags

  identity {
    type         = "UserAssigned"
    identity_ids = [var.identity_id]
  }

  dynamic "secret" {
    for_each = local.secret_refs
    content {
      name                = secret.value.name
      key_vault_secret_id = secret.value.uri
      identity            = var.identity_id
    }
  }

  ingress {
    external_enabled           = true
    target_port                = local.edge_port
    transport                  = "auto"
    allow_insecure_connections = false

    traffic_weight {
      latest_revision = true
      percentage      = 100
    }
  }

  template {
    min_replicas = var.min_replicas
    max_replicas = var.max_replicas

    http_scale_rule {
      name                = "http-concurrency"
      concurrent_requests = tostring(var.concurrent_requests)
    }

    # Index 0: edge. Keep the order: lifecycle.ignore_changes below refers to
    # containers by index, and a test asserts there are exactly two.
    container {
      name   = "edge"
      image  = var.initial_images.edge
      cpu    = 0.25
      memory = "0.5Gi"

      startup_probe {
        transport               = "HTTP"
        port                    = local.edge_port
        path                    = "/healthz"
        interval_seconds        = 3
        failure_count_threshold = 10 # up to 30 s for a cold start
      }

      liveness_probe {
        transport               = "HTTP"
        port                    = local.edge_port
        path                    = "/healthz"
        interval_seconds        = 10
        failure_count_threshold = 3
      }

      readiness_probe {
        transport               = "HTTP"
        port                    = local.edge_port
        path                    = "/readyz"
        interval_seconds        = 10
        failure_count_threshold = 3
      }
    }

    # Index 1: api (php-fpm).
    container {
      name   = "api"
      image  = var.initial_images.api
      cpu    = 0.25
      memory = "0.5Gi"

      liveness_probe {
        transport = "TCP"
        port      = local.api_port
      }

      dynamic "env" {
        for_each = var.api_environment
        content {
          name  = env.key
          value = env.value
        }
      }

      dynamic "env" {
        for_each = local.secret_refs
        content {
          name        = env.key
          secret_name = env.value.name
        }
      }
    }
  }

  lifecycle {
    # The deploy-app workflow rolls out images by digest (ADR-006).
    ignore_changes = [
      template[0].container[0].image,
      template[0].container[1].image,
      template[0].revision_suffix,
    ]
  }
}
