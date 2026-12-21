variables {
  environment   = "dev"
  location      = "japaneast"
  unique_suffix = "x7k2q"
  owner         = "platform-team"
  cost_center   = "lab"
  expires_on    = "2027-06-30"
}

run "dev_names_follow_caf_abbreviations" {
  command = plan

  assert {
    condition     = output.names.resource_group == "rg-adpl-dev-jpe"
    error_message = "unexpected resource group name: ${output.names.resource_group}"
  }
  assert {
    condition     = output.names.container_app == "ca-adpl-api-dev" && output.names.container_app_environment == "cae-adpl-dev-jpe"
    error_message = "unexpected Container Apps names"
  }
  assert {
    condition     = output.names.key_vault == "kv-adpl-dev-x7k2q" && length(output.names.key_vault) <= 24
    error_message = "Key Vault name must be compact and at most 24 characters"
  }
}

run "every_mandatory_tag_is_present" {
  command = plan

  assert {
    condition = alltrue([for t in ["project", "env", "owner", "cost-center", "managed-by", "expires-on"] :
    contains(keys(output.tags), t)])
    error_message = "a mandatory tag is missing: ${jsonencode(output.tags)}"
  }
  assert {
    condition     = output.tags["managed-by"] == "terraform"
    error_message = "managed-by must be terraform"
  }
}

run "prod_has_no_expiry_tag" {
  command = plan

  variables {
    environment = "prod"
    expires_on  = null
  }

  assert {
    condition     = !contains(keys(output.tags), "expires-on") && output.names.resource_group == "rg-adpl-prod-jpe"
    error_message = "prod must not carry expires-on"
  }
}

run "dev_without_expiry_is_rejected" {
  command = plan
  variables {
    expires_on = null
  }
  expect_failures = [var.expires_on]
}

run "prod_with_expiry_is_rejected" {
  command = plan
  variables {
    environment = "prod"
  }
  expect_failures = [var.expires_on]
}

run "bad_date_is_rejected" {
  command = plan
  variables {
    expires_on = "30/06/2027"
  }
  expect_failures = [var.expires_on]
}

run "unknown_environment_is_rejected" {
  command = plan
  variables {
    environment = "staging"
  }
  expect_failures = [var.environment]
}

run "unsupported_region_is_rejected" {
  command = plan
  variables {
    location = "mars-north"
  }
  expect_failures = [var.location]
}

run "email_as_owner_is_rejected" {
  command = plan
  variables {
    owner = "someone@example.com"
  }
  expect_failures = [var.owner]
}

run "bad_suffix_is_rejected" {
  command = plan
  variables {
    unique_suffix = "Has-Caps"
  }
  expect_failures = [var.unique_suffix]
}
