# AvtoPasport — dev buyruqlari (docker compose)
COMPOSE ?= docker compose
APP     ?= app
IMAGE   ?= ghcr.io/devituz/avtopasport
TAG     ?= local

export UID := $(shell id -u)
export GID := $(shell id -g)

.DEFAULT_GOAL := help
.PHONY: help env up down sh migrate fresh test test-pg logs build build-prod key ps ci e2e-qr

help: ## Buyruqlar ro'yxati
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}'

env: ## .env yo'q bo'lsa .env.docker.example dan yaratadi
	@test -f .env || (cp .env.docker.example .env && echo ".env yaratildi — 'make key' ni ishga tushiring")

up: env ## Barcha servislarni fonda ishga tushirish
	$(COMPOSE) up -d --build

down: ## Servislarni to'xtatish (volume'lar saqlanadi)
	$(COMPOSE) down

sh: ## app konteyneriga shell
	$(COMPOSE) exec $(APP) sh

key: ## APP_KEY yaratish
	$(COMPOSE) exec $(APP) php artisan key:generate

migrate: ## Migratsiyalar
	$(COMPOSE) exec $(APP) php artisan migrate

fresh: ## migrate:fresh --seed (barcha ma'lumot o'chadi)
	$(COMPOSE) exec $(APP) php artisan migrate:fresh --seed

# APP_ENV konteynerda real env sifatida `local` — phpunit.xml dagi <env> uni bosib o'tmaydi (CSRF 419),
# shuning uchun aniq beriladi. DB phpunit.xml dan: SQLite :memory:.
test: ## Pest testlari (SQLite :memory:)
	$(COMPOSE) exec -e APP_ENV=testing $(APP) php artisan test

TEST_DB ?= avtopasport_test

test-pg: ## Pest testlari PostgreSQL da (CI bilan bir xil; alohida $(TEST_DB) bazasi)
	@$(COMPOSE) exec -T postgres sh -c 'psql -U "$$POSTGRES_USER" -d postgres -tAc "select 1 from pg_database where datname = '"'"'$(TEST_DB)'"'"'" | grep -q 1 || psql -U "$$POSTGRES_USER" -d postgres -c "create database $(TEST_DB)"'
	$(COMPOSE) exec -e APP_ENV=testing -e DB_CONNECTION=pgsql -e DB_DATABASE=$(TEST_DB) $(APP) php artisan test

ci: ## Lokal CI: toza nusxada pint, phpstan, pest (PostgreSQL), npm build, tsc — .github/workflows/ci.yml bilan bir xil
	./scripts/ci-local.sh

e2e-qr: ## QR skanerni sun'iy kamera bilan uchidan-uchiga sinash (Chrome + ffmpeg kerak)
	./scripts/e2e-qr-camera.sh

logs: ## Loglar (oxirgi 200 qator, kuzatish)
	$(COMPOSE) logs -f --tail=200

ps: ## Servislar holati
	$(COMPOSE) ps

build: ## Dev image'larni qayta build qilish
	$(COMPOSE) build --pull

build-prod: ## Prod image'lar: app (target prod) va web (target web)
	docker build --target prod -t $(IMAGE):$(TAG) .
	docker build --target web -t $(IMAGE)-web:$(TAG) .
