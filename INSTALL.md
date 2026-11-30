# Installation Guide

This guide walks through setting up and running the **Médiathèque** application from scratch using Docker.

## Prerequisites

- **Git**
- **Docker** (24+) and **Docker Compose** (v2+)
- Available local port: **`8080`** (HTTP)

> No local PHP, Composer, or MySQL installation is required. Everything runs inside Docker containers (`php:8.3-apache` and `mysql:8.4`).

---

## Quick Start (One Command)

1. **Clone the repository**

   ```bash
   git clone https://github.com/OussEzza/mediatheque.git
   cd mediatheque
   ```

2. **Create your local environment file** (never commit `.env.local`)

   Linux / macOS:
   ```bash
   cp .env.example .env.local
   ```
   Windows PowerShell:
   ```powershell
   Copy-Item .env.example .env.local
   ```
   Edit `.env.local` and set strong values for `APP_SECRET`, `MYSQL_PASSWORD`, and `MYSQL_ROOT_PASSWORD`.

3. **Build and start the stack**

   ```bash
   docker compose --env-file .env.local up -d --build
   ```

   On first boot, the entrypoint automatically:
   - installs Composer dependencies inside the container volume;
   - waits for MySQL 8.4 to pass its health check;
   - applies all Doctrine migrations (`doctrine:migrations:migrate`);
   - loads the deterministic demo dataset (`doctrine:fixtures:load`, only when `site` is empty);
   - starts Apache on **[http://localhost:8080](http://localhost:8080)**.

   You can follow first-boot progress with:
   ```bash
   docker compose --env-file .env.local logs -f app
   ```

---

## Demo Accounts

Once started, you can sign in at [http://localhost:8080/login](http://localhost:8080/login) with any of these seeded accounts:

| Role | Email | Password | Home Site |
|---|---|---|---|
| **Administrator** | `admin@mediatheque.test` | `Admin1234!` | Centre-Ville |
| **Librarian** | `bibliothecaire@mediatheque.test` | `Biblio1234!` | Centre-Ville |
| **Librarian** | `bibliothecaire.anza@mediatheque.test` | `Biblio1234!` | Anza |
| **Member** (`ADH00001`) | `membre@mediatheque.test` | `Membre1234!` | Centre-Ville |

Additional seeded members exist (`membre02@mediatheque.test` … `membre61@mediatheque.test`, same member password).

---

## Useful Commands

### Run the automated test suite (PHPUnit)

The MySQL container initializes an isolated `mediatheque_test` database on first start (`docker/mysql-init/01-test-database.sql`). Run migrations for the `test` environment, then execute PHPUnit:

```bash
docker exec -e APP_ENV=test mediatheque-app-1 php bin/console doctrine:migrations:migrate --no-interaction
docker exec mediatheque-app-1 php bin/phpunit --testdox
```

### Expire overdue reservation holds (7-day hold window)

```bash
docker exec mediatheque-app-1 php bin/console app:reservations:expire
```
(This action is also available as a button in the librarian **Circulation Desk** at `/admin/circulation`.)

### Stop or reset the environment

- Stop containers (keeps database data):
  ```bash
  docker compose --env-file .env.local down
  ```
- Full clean reset (wipes database and re-seeds demo data on next `up`):
  ```bash
  docker compose --env-file .env.local down -v
  docker compose --env-file .env.local up -d --build
  ```

---

## Troubleshooting

- **Port `8080` already in use:** change `"8080:80"` in `docker-compose.yml` (for example `"8088:80"`).
- **Windows CRLF line endings:** `.gitattributes` enforces `LF` on `.sh`, `.php`, and config files. If you edited `docker/entrypoint.sh` manually on Windows, ensure it uses `LF` line endings before rebuilding.
- **`mediatheque_test` access denied on tests:** if the `db_data` volume was created before `docker/mysql-init/` existed, reset the volume (`docker compose --env-file .env.local down -v`) so MySQL runs the initialization script.
