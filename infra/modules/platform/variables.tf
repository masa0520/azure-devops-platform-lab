variable "environment" {
  description = "Environment name: dev or prod."
  type        = string
}

variable "location" {
  description = "Azure region (programmatic name, e.g. japaneast)."
  type        = string
}

variable "unique_suffix" {
  description = "Random suffix for globally unique names; generated once, kept in tfvars."
  type        = string
}

variable "owner" {
  description = "Owner tag: a team or person alias, not an email address."
  type        = string
}

variable "cost_center" {
  description = "Cost-center tag."
  type        = string
}

variable "expires_on" {
  description = "Expiry date tag (YYYY-MM-DD); dev only."
  type        = string
  default     = null
}

variable "tenant_id" {
  description = "Entra ID tenant: Key Vault tenant and access-token issuer."
  type        = string

  validation {
    condition     = can(regex("^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$", var.tenant_id))
    error_message = "tenant_id must be a GUID."
  }
}

variable "log_daily_quota_gb" {
  description = "Log Analytics daily ingestion cap in GB."
  type        = number
}

variable "log_retention_in_days" {
  description = "Log retention in days."
  type        = number
  default     = 30
}

variable "key_vault_purge_protection" {
  description = "Enable Key Vault purge protection (prod)."
  type        = bool
}

variable "revision_mode" {
  description = "Container Apps revision mode: Single or Multiple."
  type        = string
}

variable "min_replicas" {
  description = "Minimum replicas (0 = scale to zero)."
  type        = number
}

variable "max_replicas" {
  description = "Maximum replicas (cost and DB-connection cap)."
  type        = number
}

variable "initial_images" {
  description = "First-revision images, pinned by digest (published by release.yml, milestone 6)."
  type = object({
    edge = string
    api  = string
  })
}

variable "api_auth_audience" {
  description = "Client ID of the API's Entra app registration (milestone 8). Tokens must carry it as aud."
  type        = string
}

variable "log_level" {
  description = "Application log level (LOG_LEVEL)."
  type        = string
  default     = "info"
}

variable "trace_sample_ratio" {
  description = "Share of new traces kept (OTEL_TRACES_SAMPLER_ARG)."
  type        = number

  validation {
    condition     = var.trace_sample_ratio >= 0 && var.trace_sample_ratio <= 1
    error_message = "trace_sample_ratio must be between 0 and 1."
  }
}
