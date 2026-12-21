# platform

Composes conventions, observability, key-vault, identity and container-apps into one environment.

`envs/dev` and `envs/prod` call this module with different settings, so both use the same tested wiring. It also maps settings to the app's environment variables (`AUTH_ISSUER`, `AUTH_JWKS_URI`, `AUTH_AUDIENCE`, `OTEL_*`, `LOG_LEVEL`, `APP_ENV`).

Database settings arrive with the database module in milestone 9.

Tested through `infra/envs/dev` and `infra/envs/prod`. All checks: `make infra`.
