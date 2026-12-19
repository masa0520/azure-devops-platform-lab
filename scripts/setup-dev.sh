#!/usr/bin/env bash
# One-time local setup. Has no cloud side effects.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

git config core.hooksPath .githooks
echo "Git hooks enabled (.githooks)."

if command -v gitleaks >/dev/null 2>&1 || [[ -x "$HOME/.local/bin/gitleaks" ]]; then
  echo "Gitleaks found."
else
  echo "WARNING: gitleaks is not installed; commits will be blocked until it is." >&2
fi
