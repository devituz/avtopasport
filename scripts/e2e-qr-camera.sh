#!/usr/bin/env bash
# QR skanerni SUN'IY KAMERA bilan uchidan-uchiga sinaydi (headless Chrome, tashqi paketlarsiz).
# Kamera tasviri — demo Cobalt'ning haqiqiy QR kodi (ilovaning o'z qrcode.react kutubxonasi bilan chizilgan).
# Talab: ilova ishlab turgan bo'lsin (make up && make fresh), Google Chrome, ffmpeg, node 22+.
#   APP_URL=http://localhost:8770 scripts/e2e-qr-camera.sh
set -euo pipefail
cd "$(dirname "$0")/.."

APP_URL="${APP_URL:-$(grep -E '^APP_URL=' .env | cut -d= -f2-)}"
CHROME="${CHROME_BIN:-/Applications/Google Chrome.app/Contents/MacOS/Google Chrome}"
PORT="${CDP_PORT:-9333}"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/avtopasport-qr.XXXXXX")"
CPID=""
cleanup() { [ -n "$CPID" ] && kill "$CPID" 2>/dev/null || true; }
trap cleanup EXIT

PID="$(docker compose exec -T postgres psql -U "${DB_USERNAME:-avtopasport}" -d "${DB_DATABASE:-avtopasport}" -tAc "select public_id from vehicles where vin='XWBJA69V9KA123456'")"
[ -n "$PID" ] || { echo "Demo mashina topilmadi — avval: make fresh"; exit 2; }

# 1) QR → HTML → PNG → y4m (Chrome sun'iy kamera formati)
QR_VALUE="$APP_URL/v/$PID" OUT="$WORK/qr.html" node --input-type=module -e '
import React from "react"; import { renderToStaticMarkup } from "react-dom/server"; import { QRCodeSVG } from "qrcode.react"; import fs from "node:fs";
const svg = renderToStaticMarkup(React.createElement(QRCodeSVG, { value: process.env.QR_VALUE, size: 380, marginSize: 4 })).replace("<svg ", "<svg xmlns=\"http://www.w3.org/2000/svg\" ");
fs.writeFileSync(process.env.OUT, `<html><body style="margin:0;background:#fff;width:640px;height:480px;display:flex;align-items:center;justify-content:center">${svg}</body></html>`);
'
"$CHROME" --headless=new --disable-gpu --hide-scrollbars --user-data-dir="$WORK/p0" --window-size=640,480 --screenshot="$WORK/qr.png" "file://$WORK/qr.html" >/dev/null 2>&1
ffmpeg -y -loglevel error -loop 1 -i "$WORK/qr.png" -t 4 -r 10 -vf scale=640:480 -pix_fmt yuv420p "$WORK/cam.y4m"

# 2) Chrome sun'iy kamera bilan + CDP skripti
"$CHROME" --headless=new --disable-gpu --no-first-run --user-data-dir="$WORK/p1" --remote-debugging-port="$PORT" \
    --window-size=1100,900 --use-fake-device-for-media-stream --use-fake-ui-for-media-stream \
    --use-file-for-fake-video-capture="$WORK/cam.y4m" about:blank >"$WORK/chrome.log" 2>&1 &
CPID=$!
sleep 3
APP_URL="$APP_URL" CDP_PORT="$PORT" node tests/e2e/qr-camera.mjs
