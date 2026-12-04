#!/usr/bin/env bash
# Copy the shared platform code into every service (or the ones named).
#   scripts/sync-platform.sh            # all services
#   scripts/sync-platform.sh order-service cart-service
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SRC="$ROOT/platform"

if [ "$#" -gt 0 ]; then
  SERVICES=("$@")
else
  SERVICES=()
  for dir in "$ROOT"/services/*/; do SERVICES+=("$(basename "$dir")"); done
fi

for svc in "${SERVICES[@]}"; do
  dest="$ROOT/services/$svc"
  [ -d "$dest" ] || { echo "skip $svc (not found)"; continue; }

  rm -rf "$dest/app/Platform"
  cp -R "$SRC/app/Platform" "$dest/app/Platform"
  cp "$SRC"/database/migrations/*.php "$dest/database/migrations/"
  cp "$SRC/config/platform.php" "$dest/config/platform.php"
  cp "$SRC/Dockerfile" "$dest/Dockerfile"
  cp "$SRC/.dockerignore" "$dest/.dockerignore"
  [ -f "$dest/config/events.php" ] || cp "$SRC/events.stub.php" "$dest/config/events.php"

  if ! grep -q 'PlatformServiceProvider' "$dest/bootstrap/providers.php"; then
    sed -i 's#^return \[#return [\n    App\\Platform\\PlatformServiceProvider::class,#' "$dest/bootstrap/providers.php"
  fi

  echo "synced $svc"
done
