# Remote state in Azure Storage with Entra ID auth (no access keys), created
# by infra/bootstrap in milestone 7. The storage account and its resource
# group are passed at init time:
#   terraform init -backend-config="resource_group_name=…" -backend-config="storage_account_name=…"
# CI checks run with `terraform init -backend=false` and need no Azure access.
terraform {
  backend "azurerm" {
    container_name   = "tfstate"
    key              = "prod.tfstate"
    use_azuread_auth = true
  }
}
