variable "name" {
  description = "Managed identity name."
  type        = string
}

variable "resource_group_name" {
  description = "Resource group that holds the resources."
  type        = string
}

variable "location" {
  description = "Azure region (programmatic name, e.g. japaneast)."
  type        = string
}

variable "tags" {
  description = "Mandatory tags (from the conventions module)."
  type        = map(string)
}

variable "role_assignments" {
  description = "Roles the identity holds, each on one exact scope (e.g. a single Key Vault). Only roles on the allow-list below can be granted."
  type = map(object({
    role_definition_name = string
    scope                = string
  }))
  default = {}

  validation {
    condition = alltrue([for a in values(var.role_assignments) :
    contains(["Key Vault Secrets User", "AcrPull", "Monitoring Metrics Publisher"], a.role_definition_name)])
    error_message = "Only data-plane reader roles may be granted to the app identity: Key Vault Secrets User, AcrPull, Monitoring Metrics Publisher."
  }

  validation {
    condition = alltrue([for a in values(var.role_assignments) :
    can(regex("^/subscriptions/[^/]+/resourceGroups/[^/]+/providers/.+", a.scope))])
    error_message = "Role scopes must be a single resource, not a subscription or resource group."
  }
}
