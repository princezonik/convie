#!/usr/bin/env bash
# First-time setup of the development stack. Safe to run again.
#   scripts/dev-setup.sh
set -euo pipefail
cd "$(dirname "$0")/.."

SERVICES=(auth user product vendor cart order payment payout notification admin review)

if [ ! -f .env ]; then
  cp .env.example .env
  key=$(openssl rand -hex 32)
  sed -i.bak "s/^INTERNAL_SERVICE_KEY=.*/INTERNAL_SERVICE_KEY=${key}/" .env && rm -f .env.bak
  echo "Created .env with a new INTERNAL_SERVICE_KEY"
fi

for s in "${SERVICES[@]}"; do
  [ -f "services/$s-service/.env" ] || cp "services/$s-service/.env.example" "services/$s-service/.env"
done
[ -f convie/.env ] || cp convie/.env.example convie/.env

echo "Building images (first run takes a few minutes)..."
docker compose build

echo "Starting MySQL, Redis and Mailpit..."
docker compose up -d --wait mysql redis mailpit

for s in "${SERVICES[@]}"; do
  echo "Setting up $s-service..."
  docker compose run --rm --no-deps -T "$s" sh -c '
    composer install --no-interaction --no-progress -q &&
    (grep -q "^APP_KEY=base64" .env || php artisan key:generate --force -q) &&
    php artisan migrate --force -q'
done

echo "Setting up the web frontend..."
docker compose run --rm --no-deps -T convie sh -c '
  composer install --no-interaction --no-progress -q &&
  (grep -q "^APP_KEY=base64" .env || php artisan key:generate --force -q) &&
  php artisan migrate --force -q'

docker compose up -d

cat <<MSG

Convie is running.
  Site and API:  http://localhost:8000
  Emails:        http://localhost:8025

Make yourself an admin after registering on the site:
  docker compose exec auth php artisan user:grant-role you@example.com admin

Check that everything works end to end:
  scripts/smoke-test.sh
MSG
