# container-apps

Container Apps environment (Consumption) and the API app.

Two containers: `edge` (nginx, ingress on 8080, probes on `/healthz` and `/readyz`) and `api` (php-fpm). HTTPS-only ingress, HTTP concurrency scale rule, `min_replicas`/`max_replicas` caps, secrets as Key Vault references resolved by the user-assigned identity. Logs go to Log Analytics through diagnostic settings; the managed OpenTelemetry agent (configured with `azapi`) sends traces to Application Insights.

Images are set once (by digest) and then owned by the deploy workflow: `lifecycle.ignore_changes` covers both container images. A test asserts the container count and order this depends on.

Tests: `terraform -chdir=infra/modules/container-apps test` (mock providers, no Azure access). All checks: `make infra`.
