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

variable "initial_images" {
  description = "First-revision images by digest. Set when release.yml first publishes them (milestone 6)."
  type = object({
    edge = string
    api  = string
  })
}

variable "api_auth_audience" {
  description = "Client ID of the API's Entra app registration. Set in milestone 8."
  type        = string
}
