#!/usr/bin/env bash
# Nginx Proxy Manager: autopassport.uz (+ www) → avtopasport_web:80, Let's Encrypt SSL, Force SSL, HTTP/2.
# HSTS NPM da O'CHIQ: uni ilovaning SecurityHeaders middleware'i beradi (aks holda header ikki marta ketadi).
# Serverda ishga tushiriladi: bash /opt/avtopasport/deploy/npm-setup.sh
# Idempotent: domen uchun host bor bo'lsa qayta yaratmaydi, faqat SSL holatini tekshiradi. Boshqa host'larga tegmaydi.
# Parol ishlatilmaydi: NPM'ning o'z kaliti bilan 20 daqiqalik admin token chiqariladi (0600 faylda, oxirida o'chiriladi).
set -euo pipefail
umask 077
C="${NPM_CONTAINER:-npm}"
DOMAIN="${DOMAIN:-autopassport.uz}"
UPSTREAM="${UPSTREAM:-avtopasport_web}"
LE_EMAIL="${LE_EMAIL:-}"   # bo'sh bo'lsa SSL o'tkaziladi. NPM 2.17: LE emaili admin akkauntidan olinadi; bu o'zgaruvchi
                           # shartlarga rozilik belgisi sifatida ishlatiladi (LE Subscriber Agreement).
API=http://127.0.0.1:81/api

docker exec -w /app "$C" node --input-type=module -e '
import Token from "/app/models/token.js";
import User from "/app/models/user.js";
const users = await User.query().where("is_deleted", 0).andWhere("is_disabled", 0);
const admin = users.find(u => (u.roles || []).includes("admin"));
if (!admin) { process.stderr.write("NPM admin yo'\''q\n"); process.exit(1); }
const t = await Token().create({ iss: "api", attrs: { id: admin.id }, scope: ["user"], expiresIn: "20m" });
process.stdout.write("\nJWT=" + t.token + "\n");
process.exit(0);
' 2>/dev/null | sed -n 's/^JWT=//p' > /root/.npm-token
trap 'rm -f /root/.npm-token' EXIT
T=$(cat /root/.npm-token)
[ -n "$T" ] || { echo "token olinmadi"; exit 1; }

req() { # method path [json] -> body (stdout); HTTP xato bo'lsa chiqadi
  local body code
  if [ -n "${3:-}" ]; then
    body=$(docker exec -i "$C" curl -sS -w '\n%{http_code}' -X "$1" -H "Authorization: Bearer $T" \
      -H "Content-Type: application/json" --data-binary @- "$API$2" <<<"$3")
  else
    body=$(docker exec "$C" curl -sS -w '\n%{http_code}' -X "$1" -H "Authorization: Bearer $T" "$API$2")
  fi
  code=${body##*$'\n'}; body=${body%$'\n'*}
  if [ "$code" -ge 400 ]; then echo "API $1 $2 -> $code: $body" >&2; return 1; fi
  printf '%s' "$body"
}
jqr() { docker run --rm -i ghcr.io/jqlang/jq:1.7.1 -r "$@"; }

# 1) Proxy host (bor bo'lsa topamiz)
HOSTS=$(req GET "/nginx/proxy-hosts")
ID=$(printf '%s' "$HOSTS" | jqr --arg d "$DOMAIN" '[.[] | select(.domain_names | index($d))][0].id // empty')
if [ -z "$ID" ]; then
  echo "==> proxy host yaratilmoqda: $DOMAIN, www.$DOMAIN -> http://$UPSTREAM:80"
  ID=$(req POST "/nginx/proxy-hosts" "$(cat <<JSON
{"domain_names":["$DOMAIN","www.$DOMAIN"],"forward_scheme":"http","forward_host":"$UPSTREAM","forward_port":80,
 "access_list_id":0,"certificate_id":0,"ssl_forced":false,"caching_enabled":false,"block_exploits":true,
 "allow_websocket_upgrade":true,"http2_support":true,"hsts_enabled":false,"hsts_subdomains":false,
 "advanced_config":"client_max_body_size 20m;","locations":[],"meta":{"letsencrypt_agree":false,"dns_challenge":false}}
JSON
)" | jqr '.id')
else
  echo "==> proxy host bor: id=$ID"
fi

if [ -z "$LE_EMAIL" ]; then
  echo "==> LE_EMAIL berilmagan: SSL o'tkazildi. Faqat HTTP: http://$DOMAIN"
  req GET "/nginx/proxy-hosts/$ID" | jqr '"domenlar: \(.domain_names|join(", ")) | upstream: \(.forward_host):\(.forward_port) | holat: \(.meta.nginx_online)"'
  exit 0
fi

# 2) Let's Encrypt sertifikat (bor bo'lsa qayta so'ramaydi)
CERT=$(req GET "/nginx/proxy-hosts/$ID" | jqr '.certificate_id')
if [ "$CERT" = "0" ] || [ "$CERT" = "null" ]; then
  echo "==> Let's Encrypt sertifikati so'ralmoqda (HTTP-01)..."
  CERT=$(req POST "/nginx/certificates" "$(cat <<JSON
{"provider":"letsencrypt","nice_name":"$DOMAIN","domain_names":["$DOMAIN","www.$DOMAIN"],
 "meta":{"dns_challenge":false}}
JSON
)" | jqr '.id')
  echo "    sertifikat id=$CERT"
fi

# 3) Host'ga sertifikat + Force SSL + HTTP/2 + HSTS
req PUT "/nginx/proxy-hosts/$ID" "$(cat <<JSON
{"certificate_id":$CERT,"ssl_forced":true,"http2_support":true,"hsts_enabled":false,"hsts_subdomains":false}
JSON
)" >/dev/null
echo "==> tayyor: https://$DOMAIN (host id=$ID, cert id=$CERT)"
req GET "/nginx/proxy-hosts/$ID" | jqr '"domenlar: \(.domain_names|join(", ")) | upstream: \(.forward_scheme)://\(.forward_host):\(.forward_port) | ssl_forced=\(.ssl_forced) hsts=\(.hsts_enabled) http2=\(.http2_support) | holat: \(.meta.nginx_online)"'
