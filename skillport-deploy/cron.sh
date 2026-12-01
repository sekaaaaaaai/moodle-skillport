#!/bin/sh
set -u
child=
stop() {
    if [ -n "$child" ]; then
        kill -TERM "$child" 2>/dev/null || :
        wait "$child" 2>/dev/null || :
    fi
    exit 0
}
trap stop TERM INT
while :; do
    php /var/www/html/admin/cli/cron.php &
    child=$!
    wait "$child" || echo 'Moodle cron の処理が終了コードを返しました。次の周期で再試行します。' >&2
    sleep 60 &
    child=$!
    wait "$child"
done
