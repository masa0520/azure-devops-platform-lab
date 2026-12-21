variable "project" {
  description = "Short project code used in every resource name."
  type        = string
  default     = "adpl"

  validation {
    condition     = can(regex("^[a-z][a-z0-9]{1,7}$", var.project))
    error_message = "project must be 2-8 lowercase letters/digits, starting with a letter."
  }
}

variable "environment" {
  description = "Environment name."
  type        = string

  validation {
    condition     = contains(["dev", "prod"], var.environment)
    error_message = "environment must be dev or prod."
  }
}

variable "location" {
  description = "Azure region (programmatic name, e.g. japaneast)."
  type        = string

  validation {
    condition     = contains(keys(local.region_codes), var.location)
    error_message = "location must be one of the regions this lab supports (see local.region_codes)."
  }
}

variable "unique_suffix" {
  description = "Short random suffix for globally unique names (Key Vault). Generated once and kept in tfvars."
  type        = string

  validation {
    condition     = can(regex("^[a-z0-9]{4,6}$", var.unique_suffix))
    error_message = "unique_suffix must be 4-6 lowercase letters/digits."
  }
}

variable "owner" {
  description = "Owner tag: a team or person alias, not an email address."
  type        = string

  validation {
    condition     = can(regex("^[A-Za-z0-9._-]{2,64}$", var.owner)) && !strcontains(var.owner, "@")
    error_message = "owner must be an alias (2-64 of A-Z a-z 0-9 . _ -), not an email address."
  }
}

variable "cost_center" {
  description = "Cost-center tag."
  type        = string

  validation {
    condition     = length(trimspace(var.cost_center)) > 0
    error_message = "cost_center must not be empty."
  }
}

variable "expires_on" {
  description = "Date (YYYY-MM-DD) after which the environment may be deleted. Required for dev, must be null for prod."
  type        = string
  default     = null

  validation {
    condition     = var.expires_on == null || can(formatdate("YYYY-MM-DD", "${coalesce(var.expires_on, "x")}T00:00:00Z"))
    error_message = "expires_on must be a date in YYYY-MM-DD format."
  }

  validation {
    condition     = (var.environment == "dev") == (var.expires_on != null)
    error_message = "expires_on is required for dev and must not be set for prod."
  }
}
