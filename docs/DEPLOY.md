# AvtoPasport — Deploy (Docker Swarm)

Manba: [`deploy/README.md`](../deploy/README.md), `deploy/stack.yml`, `deploy/deploy.sh`, `deploy/migrate.sh`,
`.github/workflows/deploy.yml`, ARCHITECTURE §10. Bu hujjat ularni bitta ketma-ketlikka yig'adi.

## 1. Nima deploy qilinadi

Ikkita image, ikkalasi ham bitta `Dockerfile` dan (multi-stage):

| Image | Target | Kim ishlatadi |
|---|---|---|
| `ghcr.io/devituz/avtopasport:<git sha>` | `prod` | `app` (php-fpm), `queue`, `scheduler`, bir martalik `migrate` (`ROLE` env bilan) |
| `ghcr.io/devituz/avtopasport-web:<git sha>` | `web` | `web` (nginx + `public/`), healthcheck `/nginx-health` |

Stack `avtopasport` service'lari:

| Service | Replika | Izoh |
|---|---|---|
| `web` | 2 | nginx, `avtopasport_net` + tashqi `proxy` tarmog'i (NPM) |
| `app` | 2 | php-fpm |
| `queue` | 1 | `queue:work` |
| `scheduler` | 1 | `schedule:work` (har soat `transfers:expire`), update `stop-first` |
| `postgres` | 1 | `postgres:17-alpine`, faqat `node.labels.db == true` node'da |
| `redis` | 1 | `redis:7-alpine`, AOF |
| `backup` | 1 | `pg_dump` har kuni 03:30 (Asia/Tashkent), 14 kun saqlanadi, `BACKUP_DIR` ga |

Yangilash: `update_config.order: start-first`, `failure_action: rollback`, healthcheck'lar bilan (zero-downtime).
Dalil fayllari: named volume `evidence` → `app`/`queue`/`scheduler` da `/var/www/html/storage/app/private`. Bitta node uchun;
ko'p node'ga o'tilsa `EVIDENCE_DISK=s3` kerak.

Maxfiy qiymatlar `.env.prod` da **emas**, Swarm secret'larida: `app_key`, `db_password`
(entrypoint `APP_KEY_FILE`, `DB_PASSWORD_FILE` ni o'qiydi).

## 2. Birinchi deploy

### 2.1. Server (bir marta)

Talab: Ubuntu 24.04, Docker Engine o'rnatilgan, SSH faqat kalit bilan, internetga faqat 22/80/443 ochiq.

```sh
# Swarm
docker swarm init --advertise-addr <server-ip>

# DB node'i (postgres, redis, backup shu node'da)
docker node update --label-add db=true "$(docker node ls --filter role=manager -q | head -n1)"

# Secret'lar — qiymatlar faqat serverda yaratiladi, chatga yoki repoga yozilmaydi
docker run --rm php:8.4-cli php -r 'echo "base64:".base64_encode(random_bytes(32));' | docker secret create app_key -
openssl rand -base64 32 | tr -d '\n=/+' | docker secret create db_password -

# Tashqi proxy tarmog'i (NPM shunga ulanadi)
docker network create --driver overlay --attachable proxy

# Zaxira va deploy papkalari
mkdir -p /var/backups/avtopasport /opt/avtopasport/deploy
```

### 2.2. Muhit fayli

`deploy/` dagi fayllarni (`stack.yml`, `deploy.sh`, `migrate.sh`, `.env.prod.example`, `README.md`) serverga
`/opt/avtopasport/deploy/` ga ko'chiring (CI ham har deployda ko'chiradi), so'ng:

```sh
cp /opt/avtopasport/deploy/.env.prod.example /opt/avtopasport/deploy/.env.prod
nano /opt/avtopasport/deploy/.env.prod   # APP_URL (https://domen), MAIL_*, BACKUP_DIR va h.k.
```

`.env.prod` git'ga tushmaydi (`.gitignore`, `.dockerignore` da bor). `APP_ENV=production` da `DemoSeeder` ishlamaydi;
hakaton demo serveri uchun `APP_ENV=demo` qo'yib, seed'ni qo'lda ishga tushirish mumkin (parollar `password` — ochiq internetda ehtiyot bo'ling).

### 2.3. GHCR login

Swarm image'larni keyinroq ham qayta pull qiladi, `GITHUB_TOKEN` esa job tugashi bilan eskiradi. Shuning uchun serverda
`read:packages` huquqli alohida PAT bilan login qilinadi (ikkala image — `avtopasport` va `avtopasport-web` — uchun ham):

```sh
docker login ghcr.io -u devituz --password-stdin   # PAT'ni stdin'dan kiriting
```

### 2.4. Birinchi ishga tushirish

Image'lar GHCR'da bo'lishi kerak: avval `main` ga `[deploy]` li commit push qiling (3-bo'lim) yoki lokalda `make build-prod TAG=<sha>` qilib push qiling.
Qo'lda:

```sh
/opt/avtopasport/deploy/deploy.sh <git-sha>
```

`deploy.sh` nima qiladi:
1. `.env.prod` ni yuklaydi, ikkala image'ni (`avtopasport:<sha>`, `avtopasport-web:<sha>`) pull qiladi.
2. Stack hali yo'q bo'lsa — `docker stack deploy` bilan yaratadi (tarmoq va postgres paydo bo'ladi).
3. `postgres` 1/1 bo'lguncha kutadi (5 daqiqagacha).
4. `migrate.sh <sha>` — bir martalik swarm service (`--restart-condition none`, secret'lar va `avtopasport_net` bilan), `php artisan migrate --force`.
5. `docker stack deploy -c stack.yml --with-registry-auth --prune avtopasport`.
6. Tag'ni `deploy/.current-tag` ga yozadi.

### 2.5. Domen (Nginx Proxy Manager)

```sh
docker network connect proxy <npm-container>   # yoki NPM compose'da: networks: [proxy] (external: true)
```

NPM → Proxy Hosts → Add: domen (`autopassport.uz` + `www`), scheme `http`, host `avtopasport_web`, port `80`,
Websockets yoqilgan, SSL → Let's Encrypt, Force SSL, HTTP/2, HSTS. `avtopasport_web` — swarm VIP nomi, 2 replika orasida taqsimlanadi.

Tekshirish: `https://<domen>/up` → 200, `/admin/login` va `/workshop/login` → 200.

## 3. Keyingi deploylar (CI/CD)

- `.github/workflows/ci.yml` — har push/PR: `pint --test`, phpstan (larastan level 5), pest (Postgres 17 service), `npm run build`, `tsc --noEmit`.
- `.github/workflows/deploy.yml` — `main` ga push **va** commit xabarida `[deploy]` bo'lsa:
  1. `prod` va `web` target'larni build qilib GHCR'ga push qiladi (`:<sha>` va `:latest`);
  2. SSH orqali `deploy/` fayllarini `$DEPLOY_PATH/deploy/` ga ko'chiradi;
  3. serverda `deploy.sh <sha>` ni ishga tushiradi (migrate → rolling update).

Deploylar ketma-ket (`concurrency: deploy-production`), GitHub `production` environment'i ishlatiladi.

```sh
git commit -m "Tashrif kartasi tuzatildi [deploy]" && git push origin main
```

### CI secret'lari va o'zgaruvchilari

| Nomi | Turi | Majburiy | Izoh |
|---|---|---|---|
| `DEPLOY_HOST` | secret | ha | Server IP yoki hostname |
| `DEPLOY_SSH_KEY` | secret | ha | Deploy uchun private key; public qismi serverdagi `authorized_keys` da |
| `DEPLOY_USER` | variable | yo'q | default `root` |
| `DEPLOY_PATH` | variable | yo'q | default `/opt/avtopasport` |
| `GITHUB_TOKEN` | avtomatik | — | GHCR'ga push (`packages: write`) |

Serverdagi GHCR PAT (`read:packages`) — GitHub secret emas, 2.3-qadamda serverning o'zida saqlanadi.

## 4. Kundalik ishlar

```sh
docker stack services avtopasport
docker service logs -f avtopasport_app
docker service rollback avtopasport_app            # qo'lda orqaga qaytarish (web uchun ham xuddi shunday)
cat /opt/avtopasport/deploy/.current-tag           # hozirgi tag
/opt/avtopasport/deploy/deploy.sh <oldingi-sha>    # aniq versiyaga qaytish (migratsiyalar orqaga qaytmaydi)

# Audit zanjirini tekshirish
docker exec "$(docker ps -q -f name=avtopasport_app | head -n1)" php artisan audit:verify

# Zaxiradan tiklash
gunzip -c /var/backups/avtopasport/avtopasport-YYYYMMDD-HHMMSS.sql.gz | \
  docker exec -i "$(docker ps -q -f name=avtopasport_postgres)" psql -U avtopasport -d avtopasport

# Dalil fayllari zaxirasi (pg_dump buni qamramaydi)
docker run --rm -v avtopasport_evidence:/data:ro -v /var/backups/avtopasport:/backups alpine \
  tar czf "/backups/evidence-$(date +%Y%m%d).tar.gz" -C /data .
```

Secret almashtirish: Swarm secret'lari o'zgarmas — yangi nom bilan yarating (`app_key_v2`), `stack.yml` dagi
`secrets:` bo'limida `name: app_key_v2` qilib deploy qiling. `db_password` uchun Postgres ichida `ALTER USER` ham kerak.

## 5. Tarmoq va cheklovlar

- `avtopasport_net` — `internal: true` (internetga chiqish yo'q) va `attachable: true` (migrate job uchun).
  Ilova tashqi API'ga (SMS, SMTP) chiqishi kerak bo'lsa, `app`/`queue` ga internal bo'lmagan tarmoq qo'shing.
- Docker portlari UFW'ni chetlab o'tadi: stack'da faqat NPM 80/443 tashqariga chiqishi kerak; NPM admin (81) ni internetga ochmang.
- Lokal sinalmagan: Postgres trigger'lari, `web` image build'i va Swarm deploy — birinchi deployda loglarni kuzating.
