#!/bin/sh
set -e

php /app/bin/migrate.php

# Run retention independently of terminal traffic.
(
  while sleep 86400; do
    php /app/bin/retention.php || echo "Recording retention failed" >&2
  done
) &

# WebSocket server supervisor with health watchdog.
(
  fails=0
  while true; do
    php /app/bin/ws-server.php &
    wspid=$!
    fails=0
    while kill -0 "$wspid" 2>/dev/null; do
      sleep 15
      if php /app/bin/ws-health.php; then
        fails=0
      else
        fails=$((fails + 1))
        echo "ws-server health check failed ($fails/4)"
        if [ "$fails" -ge 4 ]; then
          echo "ws-server unresponsive, restarting"
          kill "$wspid" 2>/dev/null || true
          sleep 2
          break
        fi
      fi
    done
    wait "$wspid" 2>/dev/null || true
    echo "ws-server exited, restarting in 2s"
    sleep 2
  done
) &

exec php -S 0.0.0.0:8080 -t /app/public /app/router.php
