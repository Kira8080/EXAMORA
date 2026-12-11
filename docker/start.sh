#!/bin/sh
# Container entrypoint: bind to $PORT, apply DB migrations, start the background worker, then Apache.
set -e
sed -i "s/Listen 80/Listen ${PORT:-80}/; s/\*:80/*:${PORT:-80}/" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf
php /var/www/html/bin/migrate.php || echo "WARNING: migrations failed (check DATABASE_URL)"
php /var/www/html/bin/worker.php > /proc/1/fd/1 2>&1 &
exec apache2-foreground
