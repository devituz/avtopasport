# AvtoPasport — prod deploy (Docker Swarm)

Stack: `deploy/stack.yml` (ARCHITECTURE §10).

| Service | Replika | Izoh |
|---|---|---|
| `web` | 2 | nginx (`ROLE=web`), `avtopasport_net` + tashqi `proxy` (NPM) |
| `app` | 2 | php-fpm (`ROLE=app`) |
| `queue` | 1 | `queue:work` (`ROLE=queue`) |
| `scheduler` | 1 | `schedule:work` (`ROLE=scheduler`), update `stop-first` |
| `postgres` | 1 | `postgres:17-alpine`, `node.labels.db == true` |
| `redis` | 1 | `redis:7-alpine`, AOF |
| `backup` | 1 | `pg_dump` har kuni 03:30 (Asia/Tashkent), 14 kun saqlanadi |

Dalil fayllari (surat, chek, hujjat): private lokal disk, named volume `evidence` → `app`, `queue`, `scheduler` da
`/var/www/html/storage/app/private`. Bitta node'da ishlaydi; ko'p node'ga o'tilganda S3 kerak (`EVIDENCE_DISK=s3`).

App service'lar (app/queue/scheduler/migrate) bitta image: `ghcr.io/devituz/avtopasport:<git sha>` (Dockerfile `prod` target). `web` (nginx + public/) alohida: `ghcr.io/devituz/avtopasport-web:<git sha>` (`web` target).
Yangilash: `update_config.order: start-first`, `failure_action: rollback`, healthcheck'lar bilan.

## Birinchi marta o'rnatish

Serverda (Ubuntu 24.04, Docker Engine o'rnatilgan):

```sh
# 1. Swarm
docker swarm init --advertise-addr <server-ip>

# 2. DB node'ini belgilash (postgres, redis, backup shu node'da ishlaydi)
docker node update --label-add db=true "$(docker node ls --filter role=manager -q | head -n1)"

# 3. Secret'lar (qiymatlar faqat serverda, chatga/repoga yozilmaydi)
docker run --rm php:8.4-cli php -r 'echo "base64:".base64_encode(random_bytes(32));' | docker secret create app_key -
openssl rand -base64 32 | tr -d '\n=/+' | docker secret create db_password -

# 4. Tashqi proxy tarmog'i (NPM shu tarmoqqa ulanadi)
docker network create --driver overlay --attachable proxy

# 5. Zaxira papkasi
mkdir -p /var/backups/avtopasport

# 6. Deploy papkasi va muhit
mkdir -p /opt/avtopasport/deploy
# stack.yml, deploy.sh, migrate.sh, .env.prod.example ni shu yerga ko'chiring (CI ham ko'chiradi)
cp /opt/avtopasport/deploy/.env.prod.example /opt/avtopasport/deploy/.env.prod
nano /opt/avtopasport/deploy/.env.prod   # APP_URL, domen va h.k.

# 7. GHCR'dan pull qilish uchun login (read:packages huquqli PAT; GITHUB_TOKEN job tugagach
#    eskiradi, swarm esa keyinroq ham qayta pull qiladi)
echo "<PAT>" | docker login ghcr.io -u devituz --password-stdin

# 8. Birinchi deploy (qo'lda)
/opt/avtopasport/deploy/deploy.sh <git-sha>
```

`deploy.sh` birinchi ishga tushganda stack'ni yaratadi, postgres'ni kutadi, `migrate.sh` ni ishlatadi,
so'ng `docker stack deploy` qiladi.

### Secret'ni almashtirish

Swarm secret'lari o'zgarmas. Yangi nom bilan yaratib (`app_key_v2`), `stack.yml` dagi `secrets:` bo'limida
`name: app_key_v2` qilib deploy qiling. `db_password` ni almashtirishda Postgres ichida ham `ALTER USER` kerak.

## Nginx Proxy Manager (domen)

NPM konteyneri `proxy` tarmog'iga ulangan bo'lishi kerak:

```sh
docker network connect proxy <npm-container>   # compose'da: networks: [proxy] external: true
```

NPM → Proxy Hosts → Add:
- Domain: `autopassport.uz` (+ `www`)
- Scheme `http`, Forward Hostname `avtopasport_web`, Port `80`
- Websockets yoqilgan, SSL → Let's Encrypt, Force SSL, HTTP/2, HSTS

`avtopasport_web` — swarm VIP DNS nomi, 2 ta replika orasida yuk taqsimlanadi.

## CI/CD (GitHub Actions)

- `.github/workflows/ci.yml` — har push/PR: pint, phpstan (level 5), pest (Postgres 17), `npm run build`, `tsc --noEmit`.
- `.github/workflows/deploy.yml` — `main` ga push va commit xabarida `[deploy]` bo'lsa:
  image (`prod` target) → `ghcr.io/devituz/avtopasport:<sha>` → SSH → `deploy/deploy.sh <sha>`.

Repo secret'lari: `DEPLOY_HOST`, `DEPLOY_SSH_KEY` (private key, serverdagi `authorized_keys` da public qismi).
Ixtiyoriy repo variable'lari: `DEPLOY_USER` (default `root`), `DEPLOY_PATH` (default `/opt/avtopasport`).

## Kundalik ishlar

```sh
docker stack services avtopasport
docker service logs -f avtopasport_app
docker service rollback avtopasport_app          # qo'lda orqaga qaytarish
cat /opt/avtopasport/deploy/.current-tag         # hozirgi tag

# Zaxiradan tiklash
gunzip -c /var/backups/avtopasport/avtopasport-YYYYMMDD-HHMMSS.sql.gz | \
  docker exec -i "$(docker ps -q -f name=avtopasport_postgres)" psql -U avtopasport -d avtopasport

# Dalil fayllari (evidence volume) zaxirasi — pg_dump buni qamramaydi, alohida olinadi
docker run --rm -v avtopasport_evidence:/data:ro -v /var/backups/avtopasport:/backups alpine \
  tar czf "/backups/evidence-$(date +%Y%m%d).tar.gz" -C /data .
```

## Tarmoq haqida

`avtopasport_net` — `internal: true` (tashqi internetga chiqish yo'q) va `attachable: true` (migrate job ulanishi uchun).
Ilova tashqi API'ga (SMS, pochta) chiqishi kerak bo'lsa, `app`/`queue` ga internal bo'lmagan tarmoq qo'shish kerak.
