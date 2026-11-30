#!/bin/sh
set -e
cd /var/www/html

if [ ! -d vendor ]; then
  composer install --no-interaction --prefer-dist
fi

# Wait for MySQL, then apply migrations (and demo data when available).
if [ -n "$DATABASE_URL" ] && php bin/console list --raw 2>/dev/null | grep -q "^doctrine:migrations:migrate"; then
  until php bin/console dbal:run-sql "SELECT 1" >/dev/null 2>&1; do
    echo "Waiting for database..."; sleep 2
  done
  php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
  if [ "${LOAD_FIXTURES:-0}" = "1" ]; then
    php bin/console doctrine:fixtures:load --no-interaction --append || true
  fi
fi

chown -R www-data:www-data var 2>/dev/null || true
exec docker-php-entrypoint "$@"
