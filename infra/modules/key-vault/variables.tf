variable "name" {
  description = "Key Vault name (globally unique)."
  type        = string

  validation {
    condition     = can(regex("^[a-z][a-z0-9-]{1,22}[a-z0-9]$", var.name)) && !strcontains(var.name, "--")
    error_message = "Key Vault names are 3-24 characters: lowercase letters, digits and single hyphens."
  }
}

variable "resource_group_name" {
  description = "Resource group that holds the resources."
  type        = string
}

variable "location" {
  description = "Azure region (programmatic name, e.g. japaneast)."
  type        = string
}

variable "tenant_id" {
  description = "Entra ID tenant ID."
  type        = string
}

variable "tags" {
  description = "Mandatory tags (from the conventions module)."
  type        = map(string)
}

variable "log_analytics_workspace_id" {
  description = "Audit logs go here."
  type        = string
}

variable "purge_protection_enabled" {
  description = "Prod: true (deleted vaults and secrets cannot be purged early). Dev: false, so it can be destroyed and recreated under the same name."
  type        = bool
}

variable "public_network_access_enabled" {
  description = "Dev uses the public endpoint with RBAC (Consumption Container Apps without a VNet have no fixed egress IP). Prod design: private endpoint, false."
  type        = bool
  default     = true
}
