#!/usr/bin/env python3
"""Local stand-in for Microsoft Entra ID: a signing key pair and test tokens.

  scripts/dev-auth.py keys                       create .local/auth/ (once)
  scripts/dev-auth.py token [PERMISSION ...]     print an access token
                                                 (default: Items.Read Items.Write)

The private key stays in the git-ignored .local/auth/ directory and never
enters an image. The API only ever sees the public JWKS (mounted read-only).
Tokens look like Entra v2.0 client-credentials tokens: iss, aud, azp, roles,
and idtyp=app (the optional claim the API registration is set to emit).
Uses only the Python standard library and the openssl CLI.
"""
import base64
import hashlib
import json
import os
import pathlib
import subprocess
import sys
import time

ROOT = pathlib.Path(__file__).resolve().parent.parent
DIR = ROOT / ".local" / "auth"
KEY = DIR / "signing-key.pem"
# Public half in its own directory: compose.yaml mounts this directory (not
# the file), so regenerated keys are visible without recreating containers.
PUBLIC = DIR / "public"
JWKS = PUBLIC / "jwks.json"
# Must match x-auth-env in compose.yaml (smoke.sh fails if they drift).
ISSUER = "https://login.adpl.localhost/local-tenant/v2.0"
AUDIENCE = "api://adpl-api-local"
CLIENT_ID = "local-dev-client"


def b64url(data: bytes) -> str:
    return base64.urlsafe_b64encode(data).rstrip(b"=").decode()


def openssl(*args: str, data: bytes | None = None) -> bytes:
    return subprocess.run(["openssl", *args], input=data, check=True, capture_output=True).stdout


def keys() -> None:
    if KEY.exists() and JWKS.exists():
        return
    # Owner-only from creation: the directory and the private key are never
    # readable by other users, not even briefly.
    old = os.umask(0o077)
    try:
        DIR.mkdir(parents=True, exist_ok=True)
        openssl("genpkey", "-algorithm", "RSA", "-pkeyopt", "rsa_keygen_bits:2048", "-out", str(KEY))
    finally:
        os.umask(old)
    old = os.umask(0o022)  # public key material: world-readable on purpose
    try:
        PUBLIC.mkdir(exist_ok=True)
    finally:
        os.umask(old)
    modulus_hex = openssl("rsa", "-in", str(KEY), "-noout", "-modulus").decode().strip().split("=", 1)[1]
    modulus = bytes.fromhex(modulus_hex)
    kid = hashlib.sha256(modulus).hexdigest()[:16]
    jwk = {"kty": "RSA", "use": "sig", "alg": "RS256", "kid": kid, "n": b64url(modulus), "e": "AQAB"}
    # Write then rename: the API never reads a half-written key set.
    temp = JWKS.with_suffix(".tmp")
    temp.write_text(json.dumps({"keys": [jwk]}, indent=2) + "\n")
    os.chmod(temp, 0o644)  # public; the API container reads it
    temp.replace(JWKS)
    print(f"created {KEY.relative_to(ROOT)} (private, git-ignored) and {JWKS.relative_to(ROOT)}", file=sys.stderr)


def token(permissions: list[str]) -> str:
    keys()
    kid = json.loads(JWKS.read_text())["keys"][0]["kid"]
    now = int(time.time())
    header = {"alg": "RS256", "typ": "JWT", "kid": kid}
    claims = {
        "iss": ISSUER, "aud": AUDIENCE, "azp": CLIENT_ID, "sub": CLIENT_ID,
        "roles": permissions, "idtyp": "app", "iat": now, "nbf": now, "exp": now + 3600, "ver": "2.0",
    }
    signing_input = b64url(json.dumps(header).encode()) + "." + b64url(json.dumps(claims).encode())
    signature = openssl("dgst", "-sha256", "-sign", str(KEY), data=signing_input.encode())
    return signing_input + "." + b64url(signature)


if __name__ == "__main__":
    command, args = (sys.argv[1], sys.argv[2:]) if len(sys.argv) > 1 else ("", [])
    if command == "keys":
        keys()
    elif command == "token":
        print(token(args or ["Items.Read", "Items.Write"]))
    else:
        sys.exit(__doc__)
