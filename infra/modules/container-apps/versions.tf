terraform {
  required_version = "~> 1.17"

  required_providers {
    azurerm = {
      source  = "hashicorp/azurerm"
      version = "~> 5.16"
    }
    # Only for settings azurerm does not expose yet: the environment's managed
    # OpenTelemetry agent (verified against the Microsoft.App 2026-07-01 API).
    azapi = {
      source  = "Azure/azapi"
      version = "~> 2.14"
    }
  }
}
