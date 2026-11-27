#!/bin/sh
set -e
cd /var/www/html

mkdir -p storage/cache/pages storage/logs public/uploads
chown -R www-data:www-data storage public/uploads || true

echo "[bizpage] waiting for database..."
i=0
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306), getenv("DB_USER"), getenv("DB_PASS")); exit(0);} catch (Throwable $e) { exit(1);}'; do
  i=$((i+1))
  if [ "$i" -gt 60 ]; then echo "[bizpage] database not reachable"; exit 1; fi
  sleep 2
done

echo "[bizpage] running migrations + seed"
php bin/migrate.php
php bin/seed.php

exec "$@"
