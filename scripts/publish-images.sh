#!/usr/bin/env bash
# Push the images that `make scan-images` built and scanned, and report
# their digests. The exact image that passed the Trivy gate is the one
# pushed: it is retagged, never rebuilt.
#
# Tags are never overwritten: if the tag already exists in the registry the
# script stops before pushing anything. The digest, read back from the
# registry, is the identifier used from then on (attestations, Terraform,
# deployments).
#
# Usage: scripts/publish-images.sh <registry/namespace> <tag>
#   e.g. scripts/publish-images.sh ghcr.io/masa0520 sha-<full commit SHA>
#
# Output, per image (and to $GITHUB_OUTPUT when set):
#   <key>_digest=sha256:…                     for attestations
#   <key>_ref=<registry/namespace>/<name>@sha256:…  for Terraform (initial_images)
# where <key> is api or edge.
set -euo pipefail

if [[ $# -ne 2 ]]; then
  echo "usage: $0 <registry/namespace> <tag>" >&2
  exit 2
fi

prefix=${1%/}
tag=$2

# Registry paths must be lowercase; tags are restricted by the OCI spec.
if [[ ! $prefix =~ ^[a-z0-9.:-]+(/[a-z0-9._-]+)+$ ]]; then
  echo "invalid registry/namespace: $prefix (lowercase, e.g. ghcr.io/owner)" >&2
  exit 2
fi
if [[ ! $tag =~ ^[A-Za-z0-9_][A-Za-z0-9._-]{0,127}$ ]] || [[ $tag == latest ]]; then
  echo "invalid tag: $tag (an immutable tag such as sha-<commit>; 'latest' is not used)" >&2
  exit 2
fi

declare -A images=([api]=adpl-api [edge]=adpl-edge)

# Manifest digest of a tag as the registry reports it; empty if the tag
# does not exist. Any other error (auth, network) stops the script, so an
# unreachable registry is never mistaken for a free tag.
registry_digest() {
  local out
  if out=$(docker buildx imagetools inspect --format '{{json .Manifest.Digest}}' "$1" 2>&1); then
    echo "${out//\"/}"
  elif [[ $out == *"not found"* ]]; then
    return 0
  else
    echo "registry error for $1: $out" >&2
    return 1
  fi
}

# Both images or neither: check everything before the first push.
for key in api edge; do
  name=${images[$key]}
  docker image inspect "$name:scan" >/dev/null 2>&1 || {
    echo "$name:scan not found: run 'make scan-images' first" >&2
    exit 1
  }
  existing=$(registry_digest "$prefix/$name:$tag")
  if [[ -n $existing ]]; then
    echo "$prefix/$name:$tag already exists ($existing); published tags are never overwritten" >&2
    exit 1
  fi
done

for key in api edge; do
  name=${images[$key]}
  local_image="$name:scan"
  remote="$prefix/$name"

  docker tag "$local_image" "$remote:$tag"
  docker push --quiet "$remote:$tag" >/dev/null

  # Read the digest back from the registry (what attestations and pulls
  # refer to) and cross-check it with the one the push recorded locally.
  digest=$(registry_digest "$remote:$tag")
  if [[ ! $digest =~ ^sha256:[0-9a-f]{64}$ ]]; then
    echo "could not read the digest of $remote:$tag from the registry" >&2
    exit 1
  fi
  if ! docker image inspect --format '{{range .RepoDigests}}{{println .}}{{end}}' "$remote:$tag" | grep -qxF "$remote@$digest"; then
    echo "registry digest $digest of $remote:$tag does not match the pushed image" >&2
    exit 1
  fi

  echo "${key}_digest=$digest"
  echo "${key}_ref=$remote@$digest"
  if [[ -n ${GITHUB_OUTPUT:-} ]]; then
    {
      echo "${key}_digest=$digest"
      echo "${key}_ref=$remote@$digest"
      echo "${key}_name=$remote"
    } >>"$GITHUB_OUTPUT"
  fi
done
