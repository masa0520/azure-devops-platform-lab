# TFLint for infra/ (run from the repository root: make tf-lint).
config {
  call_module_type = "local"
}

plugin "terraform" {
  enabled = true
  preset  = "all"
}

# Azure-specific checks (invalid SKUs, regions, names, deprecated settings).
# TFLint verifies the plugin's signature when it downloads it.
plugin "azurerm" {
  enabled = true
  version = "0.33.0"
  source  = "github.com/terraform-linters/tflint-ruleset-azurerm"
}
