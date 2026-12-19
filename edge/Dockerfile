# syntax=docker/dockerfile:1
# Minimal nginx edge: Alpine's nginx package only (no extra modules), a
# static config, non-root, and no writable paths outside /tmp.
# Base pinned by tag and digest; Dependabot proposes updates.
FROM alpine:3.25@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e
LABEL org.opencontainers.image.source="https://github.com/masa0520/azure-devops-platform-lab" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.title="adpl-edge" \
      org.opencontainers.image.description="Azure DevOps Platform Lab nginx edge sidecar"
# The nginx user is created first with fixed, high IDs: the package would
# otherwise pick whatever IDs are free, which can change between builds.
RUN addgroup -S -g 10101 nginx \
 && adduser -S -D -H -u 10101 -G nginx -h /var/lib/nginx -s /sbin/nologin nginx \
 && apk upgrade --no-cache \
 && apk add --no-cache nginx \
 && rm -rf /etc/nginx/http.d
COPY nginx.conf /etc/nginx/nginx.conf
USER 10101:10101
EXPOSE 8080
STOPSIGNAL SIGQUIT
# -e: log start-up errors to stderr before the config is read.
CMD ["nginx", "-e", "/dev/stderr", "-g", "daemon off;"]
