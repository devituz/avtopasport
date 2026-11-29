#!/bin/sh
# Prod deploy: migratsiya, keyin rolling update.
# Foydalanish (serverda, deploy/ papkasi ichidan yoki to'liq yo'l bilan):
#   ./deploy.sh <git-sha>
set -eu

TAG="${1:?foydalanish: deploy.sh <tag>}"
DIR="$(cd "$(dirname "$0")" && pwd)"
STACK="${STACK_NAME:-avtopasport}"
IMAGE="${IMAGE_REPO:-ghcr.io/devituz/avtopasport}:${TAG}"

cd "$DIR"
[ -f .env.prod ] || { echo ".env.prod topilmadi ($DIR). .env.prod.example dan nusxa oling." >&2; exit 1; }

# stack.yml dagi ${DB_DATABASE}, ${DB_USERNAME}, ${BACKUP_DIR} va h.k. uchun .env.prod ni shell'ga yuklaymiz
set -a
# shellcheck disable=SC1091
. ./.env.prod
set +a
export TAG

echo "==> image: $IMAGE"
# SKIP_PULL=1 — image'lar serverning o'zida qurilgan (scripts/build-on-server.sh), registry'dan tortilmaydi.
if [ "${SKIP_PULL:-0}" != "1" ]; then
  docker pull "$IMAGE" >/dev/null
  docker pull "${WEB_IMAGE_REPO:-ghcr.io/devituz/avtopasport-web}:${TAG}" >/dev/null
fi

stack_deploy() {
  docker stack deploy -c stack.yml --with-registry-auth --prune "$STACK"
}

wait_postgres() {
  echo "==> postgres kutilmoqda..."
  i=0
  while [ "$i" -lt 60 ]; do
    if [ "$(docker service ls --filter "name=${STACK}_postgres" --format '{{.Replicas}}')" = "1/1" ]; then
      return 0
    fi
    sleep 5
    i=$((i + 1))
  done
  echo "postgres 5 daqiqada ko'tarilmadi" >&2
  exit 1
}

# Birinchi o'rnatish: tarmoq va postgres hali yo'q bo'lsa, avval stack'ni ko'taramiz
if ! docker service inspect "${STACK}_postgres" >/dev/null 2>&1; then
  echo "==> birinchi deploy: stack yaratilmoqda"
  stack_deploy
fi
wait_postgres

"$DIR/migrate.sh" "$TAG"

echo "==> docker stack deploy ($STACK, TAG=$TAG)"
stack_deploy

echo "==> holat:"
docker stack services "$STACK"
echo "$TAG" > "$DIR/.current-tag"
echo "==> deploy tugadi: $TAG"
