# syntax=docker/dockerfile:1
# Runs as a non-root user and listens on 8080. Pinned by digest in milestone 2.
FROM nginxinc/nginx-unprivileged:1.28-alpine
# Rendered at start-up by the image's envsubst entrypoint (PHP_FPM_ADDR):
# "api:9000" in Compose, "127.0.0.1:9000" as a sidecar in Container Apps.
COPY default.conf.template /etc/nginx/templates/default.conf.template
ENV PHP_FPM_ADDR=127.0.0.1:9000
EXPOSE 8080
