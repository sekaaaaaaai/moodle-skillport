#!/bin/sh
set -eu
umask 077
case "$#:${2:-}" in 1:|2:--leave-stopped) ;; *) echo '使い方: ./backup.sh /絶対パス/新規バックアップ先 [--leave-stopped]' >&2; exit 1;; esac
case "$1" in /*) ;; *) echo 'バックアップ先は絶対パスで指定してください。' >&2; exit 1;; esac
parent=$(cd "$(dirname "$1")" && pwd -P)
destination=$parent/$(basename "$1")
cd "$(dirname "$0")"
sourceroot=$(cd .. && pwd -P)
case "$destination/" in "$sourceroot/"*) echo 'バックアップ先は Moodle ソースの外を指定してください。' >&2; exit 1;; esac
mkdir -p .runtime
mkdir .runtime/start.lock 2>/dev/null || { echo '他の起動・バックアップ・復元処理が進行中です。' >&2; exit 1; }
trap 'rmdir .runtime/start.lock' EXIT
mkdir "$destination"
dc() { docker compose -f compose.yaml "$@"; }
running=$(dc ps --status running --services)
running=$(printf '%s\n' "$running" | awk '$0 == "web" || $0 == "cron"')
restore_services() {
    if [ "${1:-}" != --leave-stopped ]; then
        for service in $running; do dc start "$service" || return 1; done
    fi
}
finish() {
    result=$?
    trap - EXIT
    restore_services "${1:-}" || result=1
    rmdir .runtime/start.lock || result=1
    exit "$result"
}
after=${2:-}
trap 'finish "$after"' EXIT
trap 'exit 1' HUP INT TERM

dc stop web cron
dc exec -T db pg_dump --format=custom -U moodle -d moodle > "$destination/database.dump"
dc run --rm --no-deps -T --user root --entrypoint tar web -C /var/www/moodledata -czf - . > "$destination/moodledata.tar.gz"
dc exec -T db pg_restore --list < "$destination/database.dump" > /dev/null
tar -tzf "$destination/moodledata.tar.gz" > /dev/null
cp .env "$destination/deployment.env"
if [ -f .runtime/logins ]; then cp .runtime/logins "$destination/initial-logins"; fi
git -C .. rev-parse HEAD > "$destination/source.commit"
dc images > "$destination/images.txt"
touch "$destination/complete"
printf 'バックアップ先: %s\n' "$destination"
