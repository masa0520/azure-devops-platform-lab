#!/usr/bin/env bash
# Installs the pinned scan/lint tools into .tools/ (git-ignored).
# Every download is verified against the SHA-256 pinned in tools/versions.env
# before it is unpacked. Used identically by `make tools` and by CI.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TOOLS="$ROOT/.tools"
BIN="$TOOLS/bin"
# shellcheck source=../tools/versions.env
source "$ROOT/tools/versions.env"

if [[ "$(uname -s)-$(uname -m)" != "Linux-x86_64" ]]; then
  echo "install-tools: only linux x86_64 is pinned (got $(uname -s)-$(uname -m))." >&2
  exit 1
fi

mkdir -p "$BIN"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

# fetch <url> <sha256> <output>
fetch() {
  curl -fsSL --retry 3 -o "$3" "$1"
  echo "$2  $3" | sha256sum -c --quiet - || { echo "install-tools: checksum mismatch for $1" >&2; exit 1; }
}

# installed <name> <version>: true when that exact version is already present
installed() { [[ -f "$TOOLS/$1.version" && "$(cat "$TOOLS/$1.version")" == "$2" ]]; }
mark() { echo "$2" > "$TOOLS/$1.version"; echo "installed $1 $2"; }

if ! installed trivy "$TRIVY_VERSION"; then
  fetch "https://github.com/aquasecurity/trivy/releases/download/v${TRIVY_VERSION}/trivy_${TRIVY_VERSION}_Linux-64bit.tar.gz" \
    "$TRIVY_SHA256" "$WORK/trivy.tgz"
  tar -xzf "$WORK/trivy.tgz" -C "$WORK" trivy && install -m 0755 "$WORK/trivy" "$BIN/trivy"
  mark trivy "$TRIVY_VERSION"
fi

if ! installed gitleaks "$GITLEAKS_VERSION"; then
  fetch "https://github.com/gitleaks/gitleaks/releases/download/v${GITLEAKS_VERSION}/gitleaks_${GITLEAKS_VERSION}_linux_x64.tar.gz" \
    "$GITLEAKS_SHA256" "$WORK/gitleaks.tgz"
  tar -xzf "$WORK/gitleaks.tgz" -C "$WORK" gitleaks && install -m 0755 "$WORK/gitleaks" "$BIN/gitleaks"
  mark gitleaks "$GITLEAKS_VERSION"
fi

if ! installed hadolint "$HADOLINT_VERSION"; then
  fetch "https://github.com/hadolint/hadolint/releases/download/v${HADOLINT_VERSION}/hadolint-linux-x86_64" \
    "$HADOLINT_SHA256" "$WORK/hadolint"
  install -m 0755 "$WORK/hadolint" "$BIN/hadolint"
  mark hadolint "$HADOLINT_VERSION"
fi

if ! installed actionlint "$ACTIONLINT_VERSION"; then
  fetch "https://github.com/rhysd/actionlint/releases/download/v${ACTIONLINT_VERSION}/actionlint_${ACTIONLINT_VERSION}_linux_amd64.tar.gz" \
    "$ACTIONLINT_SHA256" "$WORK/actionlint.tgz"
  tar -xzf "$WORK/actionlint.tgz" -C "$WORK" actionlint && install -m 0755 "$WORK/actionlint" "$BIN/actionlint"
  mark actionlint "$ACTIONLINT_VERSION"
fi

# unzip <zip> <member> <dir>: stdlib Python, so no unzip package is needed
unzip_one() { python3 -I -c 'import sys, zipfile; zipfile.ZipFile(sys.argv[1]).extract(sys.argv[2], sys.argv[3])' "$1" "$2" "$3"; }

if ! installed terraform "$TERRAFORM_VERSION"; then
  fetch "https://releases.hashicorp.com/terraform/${TERRAFORM_VERSION}/terraform_${TERRAFORM_VERSION}_linux_amd64.zip" \
    "$TERRAFORM_SHA256" "$WORK/terraform.zip"
  unzip_one "$WORK/terraform.zip" terraform "$WORK" && install -m 0755 "$WORK/terraform" "$BIN/terraform"
  mark terraform "$TERRAFORM_VERSION"
fi

if ! installed tflint "$TFLINT_VERSION"; then
  fetch "https://github.com/terraform-linters/tflint/releases/download/v${TFLINT_VERSION}/tflint_linux_amd64.zip" \
    "$TFLINT_SHA256" "$WORK/tflint.zip"
  unzip_one "$WORK/tflint.zip" tflint "$WORK" && install -m 0755 "$WORK/tflint" "$BIN/tflint"
  mark tflint "$TFLINT_VERSION"
fi

SEMGREP_LOCK_HASH="$(sha256sum "$ROOT/tools/semgrep-requirements.txt" | cut -d' ' -f1)"
if ! installed semgrep "$SEMGREP_LOCK_HASH"; then
  rm -rf "$TOOLS/semgrep-venv"
  python3 -m venv "$TOOLS/semgrep-venv"
  "$TOOLS/semgrep-venv/bin/pip" install --quiet --disable-pip-version-check --require-hashes --no-deps \
    -r "$ROOT/tools/semgrep-requirements.txt"
  ln -sf "$TOOLS/semgrep-venv/bin/semgrep" "$BIN/semgrep"
  mark semgrep "$SEMGREP_LOCK_HASH"
fi
