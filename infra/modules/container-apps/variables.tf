variable "resource_group_name" {
  description = "Resource group that holds the resources."
  type        = string
}

variable "location" {
  description = "Azure region (programmatic name, e.g. japaneast)."
  type        = string
}

variable "environment_name" {
  description = "Container Apps environment name."
  type        = string
}

variable "app_name" {
  description = "Container app name."
  type        = string
}

variable "tags" {
  description = "Mandatory tags (from the conventions module)."
  type        = map(string)
}

variable "log_analytics_workspace_id" {
  description = "Log Analytics workspace that receives the logs."
  type        = string
}

variable "application_insights_connection_string" {
  description = "Destination of the managed OpenTelemetry agent (traces)."
  type        = string
  sensitive   = true
}

variable "identity_id" {
  description = "User-assigned managed identity the app runs as (Key Vault references)."
  type        = string
}

variable "revision_mode" {
  description = "Single (dev) or Multiple (prod: canary by traffic split)."
  type        = string
  default     = "Single"

  validation {
    condition     = contains(["Single", "Multiple"], var.revision_mode)
    error_message = "revision_mode must be Single or Multiple."
  }
}

variable "min_replicas" {
  description = "0 in dev (scale to zero, no idle cost); at least 1 in prod (no cold starts)."
  type        = number
  default     = 0

  validation {
    condition     = var.min_replicas >= 0 && var.min_replicas <= 3 && floor(var.min_replicas) == var.min_replicas
    error_message = "min_replicas must be an integer from 0 to 3."
  }
}

variable "max_replicas" {
  description = "Hard cap on scale-out: bounds cost and database connections (replicas x pm.max_children)."
  type        = number
  default     = 2

  validation {
    condition     = var.max_replicas >= 1 && var.max_replicas <= 10 && floor(var.max_replicas) == var.max_replicas
    error_message = "max_replicas must be an integer from 1 to 10."
  }
}

variable "concurrent_requests" {
  description = "HTTP scale rule: add a replica above this many concurrent requests per replica."
  type        = number
  default     = 20

  validation {
    condition     = var.concurrent_requests >= 1 && var.concurrent_requests <= 100
    error_message = "concurrent_requests must be between 1 and 100."
  }
}

variable "initial_images" {
  description = <<-EOT
    Images for the first revision only. After creation the deploy-app workflow
    owns the images (by digest); Terraform ignores later changes (ADR-006).
  EOT
  type = object({
    edge = string
    api  = string
  })

  validation {
    condition     = alltrue([for image in values(var.initial_images) : can(regex("@sha256:[0-9a-f]{64}$", image))])
    error_message = "initial_images must be pinned by digest (…@sha256:<64 hex>)."
  }
}

variable "api_environment" {
  description = "Plain (non-secret) environment variables for the api container."
  type        = map(string)
  default     = {}

  validation {
    condition = alltrue([for name in keys(var.api_environment) :
    !can(regex("(?i)(PASSWORD|SECRET|TOKEN|PRIVATE|CONNECTION_STRING|_KEY$)", name))])
    error_message = "Variables that look secret must come from Key Vault (api_secrets), not plain values."
  }
}

variable "api_secrets" {
  description = <<-EOT
    Environment variables resolved from Key Vault at runtime, as
    ENV_VAR_NAME => versionless secret URI. Values never enter Terraform state.
  EOT
  type        = map(string)
  default     = {}

  validation {
    condition = alltrue([for uri in values(var.api_secrets) :
    can(regex("^https://[a-z0-9-]+\\.vault\\.azure\\.net/secrets/[A-Za-z0-9-]+$", uri))])
    error_message = "api_secrets values must be versionless Key Vault secret URIs (https://<vault>.vault.azure.net/secrets/<name>)."
  }

  validation {
    condition     = alltrue([for name in keys(var.api_secrets) : can(regex("^[A-Z][A-Z0-9_]*$", name))])
    error_message = "api_secrets keys must be environment variable names (UPPER_SNAKE_CASE)."
  }
}
