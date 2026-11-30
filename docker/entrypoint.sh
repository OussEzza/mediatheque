#!/bin/sh
set -e
cd /var/www/html

if [ ! -f vendor/autoload.php ]; then
  composer install --no-interaction --prefer-dist
fi

# Wait for MySQL, then apply migrations (and demo data when available).
if [ -n "$DATABASE_URL" ] && php bin/console list --raw 2>/dev/null | grep -q "^doctrine:migrations:migrate"; then
  until php bin/console dbal:run-sql "SELECT 1" >/dev/null 2>&1; do
    echo "Waiting for database..."; sleep 2
  done
  php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
  # Load demo data only on an empty database, so restarts never duplicate or wipe anything.
  if [ "${LOAD_FIXTURES:-0}" = "1" ]; then
    SITES=$(php bin/console dbal:run-sql "SELECT COUNT(*) FROM site" 2>/dev/null | grep -Eo '[0-9]+' | tail -1)
    if [ "${SITES:-0}" = "0" ]; then
      php bin/console doctrine:fixtures:load --no-interaction --append
    fi
  fi
fi

chown -R www-data:www-data var 2>/dev/null || true
exec docker-php-entrypoint "$@"
