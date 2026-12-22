.PHONY: help env dev-auth token up down reset logs test test-unit stan smoke trace-check tools scan scan-secrets scan-sast scan-images scan-config lint infra tf-fmt tf-validate tf-lint tf-test

help: ## Show targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  %-10s %s\n", $$1, $$2}'

env: ## Create .env from the template if missing
	@test -f .env || cp .env.example .env

dev-auth: ## Create the local signing key pair (git-ignored .local/auth/)
	@./scripts/dev-auth.py keys

token: ## Print a local access token: make -s token [PERMS="Items.Read"]
	@./scripts/dev-auth.py token $(PERMS)

up: env dev-auth ## Build and start the local stack (http://127.0.0.1:8080)
	docker compose up -d --build --wait db api edge otel-collector jaeger

down: ## Stop the stack (keeps data)
	docker compose down

reset: ## Stop the stack and delete local data
	docker compose down -v

logs: ## Follow logs
	docker compose logs -f

test: env ## Run all tests (unit + integration) in containers
	docker compose --profile test run --rm --build test composer test

test-unit: env ## Run unit tests only
	docker compose --profile test run --rm --build --no-deps test composer test:unit

stan: env ## Static analysis (PHPStan, level max)
	docker compose --profile test run --rm --build --no-deps test composer stan

smoke: ## End-to-end check against the running stack
	./scripts/smoke.sh

trace-check: ## Verify a request's trace (server + DB span) reaches Jaeger
	./scripts/trace-check.sh

# ---------------------------------------------------------------------------
# Security scans and linters (same tools and settings as CI)
# ---------------------------------------------------------------------------
TOOLS := .tools/bin
REPORTS := reports
export TRIVY_CACHE_DIR := $(CURDIR)/.tools/trivy-cache
SEMGREP_FLAGS := --metrics=off --error --config p/php --config p/owasp-top-ten --config p/secrets --config p/dockerfile --config .semgrep/
# Report runs exit non-zero only on tool errors; the gate run fails on findings.
TRIVY_REPORT_FLAGS := --scanners vuln --severity HIGH,CRITICAL --ignore-unfixed
TRIVY_IMAGE_FLAGS := $(TRIVY_REPORT_FLAGS) --exit-code 1
# Commit the images are built from (OCI revision label); CI passes github.sha.
IMAGE_REVISION ?= $(shell git rev-parse HEAD 2>/dev/null || echo unknown)

tools: ## Install pinned, checksum-verified scan tools into .tools/
	./scripts/install-tools.sh

scan: scan-secrets scan-sast scan-config lint scan-images ## Run every scan and linter

scan-secrets: tools ## Gitleaks over the full git history
	@mkdir -p $(REPORTS)
	$(TOOLS)/gitleaks git --redact --no-banner --config .gitleaks.toml \
	  --report-format sarif --report-path $(REPORTS)/gitleaks.sarif .

scan-sast: tools ## Semgrep: custom rule tests, then registry + custom rules
	@mkdir -p $(REPORTS)
	cd .semgrep && ../$(TOOLS)/semgrep --test --metrics=off .
	$(TOOLS)/semgrep scan $(SEMGREP_FLAGS) --sarif-output=$(REPORTS)/semgrep.sarif

scan-config: tools ## Trivy misconfiguration scan (Dockerfiles, Compose, Terraform)
	@mkdir -p $(REPORTS)
	$(TOOLS)/trivy config --severity HIGH,CRITICAL --exit-code 1 --skip-dirs app/vendor --skip-dirs .tools --skip-dirs '**/.terraform' .

lint: tools env ## hadolint, actionlint, composer validate
	$(TOOLS)/hadolint app/Dockerfile edge/Dockerfile
	$(TOOLS)/actionlint
	docker compose --profile test run --rm --build --no-deps test composer validate --strict --no-check-publish

scan-images: tools ## Build runtime images, Trivy CVE scan, CycloneDX SBOMs
	@mkdir -p $(REPORTS)
	docker build --target runtime --build-context project-root=. --label org.opencontainers.image.revision=$(IMAGE_REVISION) -t adpl-api:scan app
	docker build --build-context project-root=. --label org.opencontainers.image.revision=$(IMAGE_REVISION) -t adpl-edge:scan edge
	@for image in adpl-api adpl-edge; do \
	  echo "== $$image"; \
	  $(TOOLS)/trivy image --quiet --format cyclonedx --output $(REPORTS)/$$image.sbom.cdx.json $$image:scan || exit 1; \
	  $(TOOLS)/trivy image --quiet --format sarif --output $(REPORTS)/$$image.trivy.sarif $(TRIVY_REPORT_FLAGS) $$image:scan || exit 1; \
	  $(TOOLS)/trivy image --quiet $(TRIVY_IMAGE_FLAGS) $$image:scan || exit 1; \
	  docker run --rm --entrypoint cat $$image:scan /usr/share/licenses/adpl/LICENSE > $(REPORTS)/$$image.LICENSE \
	    && cmp -s $(REPORTS)/$$image.LICENSE LICENSE \
	    || { echo "$$image: /usr/share/licenses/adpl/LICENSE missing or different from LICENSE" >&2; exit 1; }; \
	done

# ---------------------------------------------------------------------------
# Infrastructure as code: offline only. No Azure login, no plan, no apply.
# ---------------------------------------------------------------------------
infra: tools ## All offline Terraform checks: fmt, validate, TFLint, tests
	./scripts/terraform-check.sh all

tf-fmt: tools ## terraform fmt -check
	./scripts/terraform-check.sh fmt

tf-validate: tools ## terraform validate every module and environment
	./scripts/terraform-check.sh validate

tf-lint: tools ## TFLint with the azurerm ruleset
	./scripts/terraform-check.sh lint

tf-test: tools ## terraform test with mocked providers
	./scripts/terraform-check.sh test
