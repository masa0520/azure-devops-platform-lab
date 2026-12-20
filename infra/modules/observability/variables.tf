variable "resource_group_name" {
  description = "Resource group that holds the resources."
  type        = string
}

variable "location" {
  description = "Azure region (programmatic name, e.g. japaneast)."
  type        = string
}

variable "log_analytics_workspace_name" {
  description = "Log Analytics workspace name."
  type        = string
}

variable "application_insights_name" {
  description = "Application Insights component name."
  type        = string
}

variable "tags" {
  description = "Mandatory tags (from the conventions module)."
  type        = map(string)
}

variable "retention_in_days" {
  description = "Log retention. 30 days is included in the Log Analytics price; longer costs extra."
  type        = number
  default     = 30

  validation {
    condition     = var.retention_in_days >= 30 && var.retention_in_days <= 730
    error_message = "retention_in_days must be between 30 and 730."
  }
}

variable "daily_quota_gb" {
  description = "Hard daily ingestion cap. Always set: the cap is the main protection against a runaway log bill."
  type        = number

  validation {
    condition     = var.daily_quota_gb > 0 && var.daily_quota_gb <= 5
    error_message = "daily_quota_gb must be greater than 0 and at most 5 (unlimited, -1, is not allowed)."
  }
}
