#!/usr/bin/env bash
# Lokal CI — .github/workflows/ci.yml dagi qadamlarni TOZA nusxada (git HEAD) Docker ichida yurgizadi.
# GitHub Actions ishlamaganda (masalan billing) yoki push'dan oldin tekshirish uchun.
#   scripts/ci-local.sh           # HEAD commit
#   scripts/ci-local.sh --worktree # commit qilinmagan o'zgarishlar bilan (git stash create)
# Har qadam xato bersa skript darhol to'xtaydi (chiqishni `tail` bilan yashirmaymiz — soxta "o'tdi" bo'lmasin).
# Ish katalogi, vendor/, node_modules/ ga TEGMAYDI: hammasi vaqtinchalik katalog va konteynerlarda.
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT="$PWD"
RUN="ci-local-$$"
# Docker (colima) faqat $HOME ostini ulaydi — vaqtinchalik katalog shu yerda bo'lishi shart.
mkdir -p "$HOME/.cache/avtopasport-ci"
WORK="$(mktemp -d "$HOME/.cache/avtopasport-ci/run.XXXXXX")"
NET="$RUN-net"
PG="$RUN-pg"
PHP_IMAGE="${CI_PHP_IMAGE:-avtopasport-dev:latest}"
NODE_IMAGE="${CI_NODE_IMAGE:-node:22-alpine}"

REF="HEAD"
if [ "${1:-}" = "--worktree" ]; then
    REF="$(git stash create || true)"
    [ -n "$REF" ] || REF="HEAD"
fi

cleanup() {
    docker rm -f "$PG" >/dev/null 2>&1 || true
    docker network rm "$NET" >/dev/null 2>&1 || true
    # $WORK mktemp yaratgan vaqtinchalik katalog; konteyner ichidan tozalaymiz (fayllar egasi konteyner useri).
    docker run --rm -v "$WORK":/w alpine sh -c 'rm -rf /w/* /w/.[!.]* 2>/dev/null || true' >/dev/null 2>&1 || true
    rmdir "$WORK" 2>/dev/null || true
}
trap cleanup EXIT

step() { printf '\n\033[1m== %s\033[0m\n' "$*"; }

docker image inspect "$PHP_IMAGE" >/dev/null 2>&1 || { echo "PHP image yo'q: $PHP_IMAGE (avval: make build)"; exit 2; }

step "Toza nusxa: $(git rev-parse --short "$REF") → $WORK"
git archive "$REF" | tar -x -C "$WORK"
chmod -R a+rwX "$WORK"

step "PostgreSQL 17 (alohida, bo'sh)"
docker network create "$NET" >/dev/null
docker run -d --name "$PG" --network "$NET" \
    -e POSTGRES_DB=avtopasport_test -e POSTGRES_USER=avtopasport -e POSTGRES_PASSWORD=secret \
    postgres:17-alpine >/dev/null
for _ in $(seq 1 30); do
    docker exec "$PG" pg_isready -U avtopasport -d avtopasport_test >/dev/null 2>&1 && break
    sleep 1
done

php_job() {
    docker run --rm --network "$NET" -v "$WORK":/app -w /app --entrypoint sh \
        -e DB_CONNECTION=pgsql -e DB_HOST="$PG" -e DB_PORT=5432 -e DB_DATABASE=avtopasport_test \
        -e DB_USERNAME=avtopasport -e DB_PASSWORD=secret -e DB_URL= \
        -e COMPOSER_HOME=/tmp/composer \
        "$PHP_IMAGE" -ec "$1"
}

step "Job: PHP (pint, phpstan, pest)"
php_job '
    test -f composer.json || { echo "XATO: /app topilmadi: katalog Docker ga ulanmagan"; exit 3; }
    echo "--- composer install";  composer install --no-interaction --prefer-dist --no-progress -q
    echo "--- .env";              cp .env.example .env && php artisan key:generate --ansi -q
    echo "--- pint --test";       vendor/bin/pint --test -q && echo "pint: toza"
    echo "--- phpstan";           vendor/bin/phpstan analyse --no-progress --memory-limit=1G --no-ansi
    echo "--- pest (PostgreSQL)"
    php -r "exit(getenv(\"DB_CONNECTION\") === \"pgsql\" && getenv(\"DB_DATABASE\") === \"avtopasport_test\" ? 0 : 1);"
    APP_ENV=testing vendor/bin/pest --ci --colors=never --compact
'

step "Job: Frontend (build, tsc)"
docker run --rm -v "$WORK":/app -w /app -e npm_config_cache=/tmp/npm-cache "$NODE_IMAGE" sh -ec '
    test -f package.json || { echo "XATO: /app topilmadi: katalog Docker ga ulanmagan"; exit 3; }
    echo "--- npm ci";        npm ci --no-audit --no-fund --loglevel=error
    echo "--- npm run build"; npm run build
    echo "--- tsc --noEmit";  npx --no-install tsc --noEmit && echo "tsc: 0 xato"
    echo "--- telefon maydoni"; node --experimental-strip-types --no-warnings tests/js/phone-input.check.ts
'

printf '\n\033[1;32mLOKAL CI: HAMMASI O'"'"'TDI\033[0m (%s)\n' "$(git rev-parse --short "$REF")"
