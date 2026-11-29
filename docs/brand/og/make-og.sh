#!/usr/bin/env bash
# Statik OG rasmlar (1200x630, JPEG): public/images/og/avtopasport-og{,-ru}.jpg
# Talab: ImageMagick 7 (magick), rsvg-convert. Shrift: resources/og/Inter-*.ttf (OFL).
set -euo pipefail
cd "$(dirname "$0")/../../.."
BG=public/images/landing/hero-workshop-1920.jpg
BOLD=resources/og/Inter-Bold.ttf
SEMI=resources/og/Inter-SemiBold.ttf
REG=resources/og/Inter-Regular.ttf
TMP=$(mktemp -d "${TMPDIR:-/tmp}/og.XXXXXX"); trap 'rm -rf "$TMP"' EXIT

rsvg-convert -w 52 -h 52 docs/brand/icon.svg -o "$TMP/logo.png"
# Fon: chapdan o'ngga qorayish (matn o'qilsin), past qismi ham biroz qoraygan.
magick "$BG" -resize 1200x -gravity center -crop 1200x630+0+0 +repage \
  \( -size 630x1200 gradient:'rgba(2,6,23,0.9)'-'rgba(2,6,23,0.2)' -rotate -90 \) -composite \
  \( -size 1200x630 gradient:'rgba(2,6,23,0)'-'rgba(2,6,23,0.55)' \) -composite \
  "$TMP/bg.png"

make() { # $1 out, $2 kicker, $3 title-size, $4.. title lines
  local out=$1 kicker=$2 size=$3; shift 3
  local args=() y=$((176 + size)) lh=$((size * 115 / 100))
  for line in "$@"; do args+=(-annotate "+72+$y" "$line"); y=$((y + lh)); done
  magick "$TMP/bg.png" \
    -fill '#10b981' -draw 'rectangle 72,96 128,100' \
    -font "$REG" -pointsize 22 -fill '#6ee7b7' -annotate +72+142 "$kicker" \
    -font "$BOLD" -pointsize "$size" -fill white "${args[@]}" \
    "$TMP/logo.png" -geometry +72+494 -composite \
    -font "$SEMI" -pointsize 26 -fill white -annotate +140+530 'AvtoPasport  ·  autopassport.uz' \
    -strip -interlace Plane -sampling-factor 4:2:0 -quality 84 "$out"
}

make public/images/og/avtopasport-og.jpg 'Avtomobilning raqamli xizmat tarixi' 76 \
  'Mashina tarixi —' 'so‘zda emas,' 'ustaxona yozuvida'
make public/images/og/avtopasport-og-ru.jpg 'Цифровая история обслуживания автомобиля' 60 \
  'История авто —' 'не на словах,' 'а в записях' 'автосервиса'
ls -la public/images/og/
