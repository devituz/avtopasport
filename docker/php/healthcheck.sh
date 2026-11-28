#!/bin/sh
# Konteyner healthcheck: ROLE=app bo'lsa php-fpm /ping -> pong; boshqa rollarda jarayon tirik bo'lsa yetarli.
set -eu
case "${ROLE:-app}" in
    app)
        SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET \
            cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong
        ;;
    *)
        exit 0
        ;;
esac
