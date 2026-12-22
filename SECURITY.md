# Security policy

## Reporting a vulnerability

Please report vulnerabilities **privately**, not in a public issue or pull request:

1. Open the repository's **Security** tab.
2. Choose **Report a vulnerability** (GitHub private vulnerability reporting).

Include what you found, how to reproduce it, and the commit or image digest you tested. This is a single-maintainer portfolio project, so reports are handled on a best-effort basis. You will get a reply in the advisory thread, and a fix will be credited there unless you prefer otherwise.

## Scope

| In scope | Out of scope |
|---|---|
| Code, Dockerfiles, Compose files and Terraform in this repository | Findings that need a deliberately misconfigured environment (for example `APP_ENV=local` in the cloud) |
| GitHub Actions workflows and the release pipeline | Vulnerabilities in third-party dependencies with no impact on this project (report those upstream) |
| Published images `ghcr.io/masa0520/adpl-api` and `ghcr.io/masa0520/adpl-edge` | Denial of service by traffic volume |

There is no public deployment yet. Do not test against Azure resources that you find by name: names in this repository may belong to someone else.

## Supported versions

Only the latest commit on `main` and the images it publishes are supported. Images are immutable and tagged `sha-<commit>`, so a fix ships as a new image rather than a patched tag.

## How the project protects itself

See [docs/security.md](docs/security.md): secret scanning with push protection, Gitleaks, Semgrep and Trivy in CI, SHA-pinned actions, a protected `main` branch, and OIDC instead of stored cloud credentials.
