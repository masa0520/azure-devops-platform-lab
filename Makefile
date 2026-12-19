.PHONY: help env up down reset logs test test-unit stan smoke

help: ## Show targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  %-10s %s\n", $$1, $$2}'

env: ## Create .env from the template if missing
	@test -f .env || cp .env.example .env

up: env ## Build and start the local stack (http://127.0.0.1:8080)
	docker compose up -d --build --wait db api edge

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
