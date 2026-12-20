#!/usr/bin/env bash
# Offline Terraform checks: format, validate, TFLint, terraform test.
#
# Never talks to Azure: `init -backend=false` skips the remote state, tests
# use mock providers, and Azure credentials are removed from the
# environment so a stray real provider call fails instead of reaching a
# subscription. There is no plan, apply or destroy here, by design.
#
# Usage: scripts/terraform-check.sh [fmt|validate|lint|test|all]
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT=$PWD
TF=$ROOT/.tools/bin/terraform
TFLINT=$ROOT/.tools/bin/tflint
export TF_PLUGIN_CACHE_DIR=$ROOT/.tools/terraform-plugin-cache
export TF_IN_AUTOMATION=1 TF_INPUT=0 CHECKPOINT_DISABLE=1
mkdir -p "$TF_PLUGIN_CACHE_DIR"

# No Azure access, even if the caller is logged in.
while IFS= read -r name; do unset "$name"; done < <(env | sed -n 's/^\(ARM_[A-Z_]*\)=.*/\1/p')
export ARM_USE_CLI=false ARM_USE_MSI=false ARM_USE_OIDC=false

# Every directory that holds Terraform code.
mapfile -t DIRS < <(find infra -name '*.tf' -not -path '*/.terraform/*' -printf '%h\n' | sort -u)

step_fmt() {
  echo "== terraform fmt"
  "$TF" fmt -recursive -check -diff infra
}

init() {
  # Roots (envs/*) have committed lock files that must already cover every
  # provider; modules are libraries and get a throwaway one.
  local dir=$1 lockfile=()
  [[ $dir == infra/envs/* ]] && lockfile=(-lockfile=readonly)
  "$TF" -chdir="$dir" init -backend=false "${lockfile[@]}" -no-color >/dev/null
}

step_validate() {
  for dir in "${DIRS[@]}"; do
    echo "== terraform validate: $dir"
    init "$dir"
    "$TF" -chdir="$dir" validate -no-color
  done
}

step_lint() {
  echo "== tflint"
  "$TFLINT" --init --config "$ROOT/.tflint.hcl" >/dev/null
  "$TFLINT" --recursive --chdir infra --config "$ROOT/.tflint.hcl" --format compact
}

step_test() {
  for dir in "${DIRS[@]}"; do
    [[ -d $dir/tests ]] || continue
    echo "== terraform test: $dir"
    init "$dir"
    "$TF" -chdir="$dir" test -no-color
  done
}

case ${1:-all} in
  fmt) step_fmt ;;
  validate) step_validate ;;
  lint) step_lint ;;
  test) step_test ;;
  all) step_fmt; step_validate; step_lint; step_test ;;
  *) echo "usage: $0 [fmt|validate|lint|test|all]" >&2; exit 2 ;;
esac
