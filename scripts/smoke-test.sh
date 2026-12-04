#!/usr/bin/env bash
# End-to-end check of the running stack (start it with scripts/dev-setup.sh).
set -euo pipefail
cd "$(dirname "$0")/.."

ADMIN_EMAIL=${ADMIN_EMAIL:-admin@convie.local}
ADMIN_PASSWORD=${ADMIN_PASSWORD:-admin-pass-1}

docker compose exec -T auth php artisan user:create "$ADMIN_EMAIL" "Convie Admin" "$ADMIN_PASSWORD" --role=admin --role=finance --verified >/dev/null 2>&1 || true

network=$(docker inspect nginx --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}}{{end}}')

docker run --rm --network "$network" -v "$PWD/scripts:/scripts:ro" \
  -e ADMIN_EMAIL="$ADMIN_EMAIL" -e ADMIN_PASSWORD="$ADMIN_PASSWORD" \
  php:8.3-cli php /scripts/smoke-test.php
