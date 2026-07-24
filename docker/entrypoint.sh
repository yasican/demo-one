#!/bin/sh
set -e

php /app/bin/migrate.php
php /app/bin/ws-server.php &
exec php -S 0.0.0.0:8080 -t /app/public /app/router.php
