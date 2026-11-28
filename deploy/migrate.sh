#!/bin/sh
# One-shot migratsiya: `php artisan migrate --force` (image ichida ROLE=migrate).
# docker run secret'larni ko'rmaydi, shuning uchun bir martalik swarm service
# (--restart-condition none) ishlatiladi: secret'lar, avtopasport_net tarmog'i, .env.prod.
#
# Foydalanish: deploy/migrate.sh <tag>
set -eu

TAG="${1:?foydalanish: migrate.sh <tag>}"
DIR="$(cd "$(dirname "$0")" && pwd)"
IMAGE="${IMAGE_REPO:-ghcr.io/devituz/avtopasport}:${TAG}"
NAME="avtopasport_migrate"
TIMEOUT="${MIGRATE_TIMEOUT:-600}"

cleanup() { docker service rm "$NAME" >/dev/null 2>&1 || true; }
trap cleanup EXIT INT TERM

# Oldingi muvaffaqiyatsiz urinishdan qolgan bo'lsa
cleanup
sleep 2

echo "==> migrate: $IMAGE"
docker service create \
  --name "$NAME" \
  --detach \
  --with-registry-auth \
  --restart-condition none \
  --network avtopasport_net \
  --secret app_key \
  --secret db_password \
  --secret minio_secret \
  --env-file "$DIR/.env.prod" \
  --env ROLE=migrate \
  --env APP_ENV=production \
  --env APP_KEY_FILE=/run/secrets/app_key \
  --env DB_CONNECTION=pgsql \
  --env DB_HOST=postgres \
  --env DB_PORT=5432 \
  --env DB_PASSWORD_FILE=/run/secrets/db_password \
  --env REDIS_HOST=redis \
  --env AWS_SECRET_ACCESS_KEY_FILE=/run/secrets/minio_secret \
  --env LOG_CHANNEL=stderr \
  "$IMAGE" >/dev/null

elapsed=0
state=""
while [ "$elapsed" -lt "$TIMEOUT" ]; do
  state="$(docker service ps "$NAME" --no-trunc --format '{{.CurrentState}}' 2>/dev/null | head -n1 | awk '{print $1}')"
  case "$state" in
    Complete|Failed|Rejected|Shutdown|Orphaned) break ;;
  esac
  sleep 3
  elapsed=$((elapsed + 3))
done

docker service logs --raw "$NAME" 2>&1 || true

if [ "$state" = "Complete" ]; then
  echo "==> migrate: OK"
  exit 0
fi

echo "==> migrate: XATO (holat: ${state:-timeout})" >&2
docker service ps "$NAME" --no-trunc --format '{{.Error}}' 2>/dev/null | head -n1 >&2 || true
exit 1
