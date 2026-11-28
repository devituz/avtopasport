#!/bin/sh
# AvtoPasport konteyner entrypoint (ARCHITECTURE §10).
#
# 1) *_FILE secret'lar: FOO_FILE=/run/secrets/foo bo'lsa, fayl mazmuni FOO env'ga yoziladi
#    (masalan APP_KEY_FILE, DB_PASSWORD_FILE, AWS_SECRET_ACCESS_KEY_FILE).
# 2) Argument berilgan bo'lsa — o'shani bajaradi (docker run ... php artisan tinker).
# 3) Aks holda ROLE bo'yicha: app | web | queue | scheduler | migrate.
set -eu

log() {
    printf '[entrypoint] %s\n' "$*" >&2
}

load_file_secrets() {
    for var in $(env | sed -n 's/^\([A-Za-z_][A-Za-z0-9_]*_FILE\)=.*/\1/p'); do
        base="${var%_FILE}"
        eval "path=\${$var}"
        [ -n "$path" ] || continue
        if [ ! -r "$path" ]; then
            log "ogohlantirish: $var=$path o'qib bo'lmadi, o'tkazib yuborildi"
            continue
        fi
        eval "current=\${$base:-}"
        if [ -n "$current" ]; then
            log "ogohlantirish: $base va $var ikkalasi berilgan, $var ishlatiladi"
        fi
        value="$(cat "$path")"
        export "$base=$value"
        unset "$var"
    done
}

is_production() {
    [ "${APP_ENV:-production}" = "production" ]
}

warm_caches() {
    # Prod'da konfiguratsiya/route/view keshlari (env runtime'da ma'lum bo'lgani uchun build'da emas).
    if is_production && [ "${SKIP_OPTIMIZE:-0}" != "1" ]; then
        log "artisan optimize"
        php artisan optimize --no-ansi
        php artisan filament:optimize --no-ansi || log "filament:optimize o'tkazib yuborildi"
    fi
}

load_file_secrets

if [ "$#" -gt 0 ]; then
    exec "$@"
fi

ROLE="${ROLE:-app}"
log "ROLE=$ROLE"

case "$ROLE" in
    app)
        warm_caches
        exec php-fpm -F
        ;;
    web)
        exec nginx -g 'daemon off;'
        ;;
    queue)
        warm_caches
        exec php artisan queue:work \
            --queue="${QUEUE_NAMES:-default}" \
            --sleep=3 --tries="${QUEUE_TRIES:-3}" --timeout="${QUEUE_TIMEOUT:-90}" \
            --max-time=3600 --no-ansi
        ;;
    scheduler)
        warm_caches
        exec php artisan schedule:work --no-ansi
        ;;
    migrate)
        exec php artisan migrate --force --no-ansi
        ;;
    *)
        log "noma'lum ROLE: $ROLE (app|web|queue|scheduler|migrate)"
        exit 64
        ;;
esac
