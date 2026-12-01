#!/bin/sh
set -eu
umask 077
if [ "$#" -ne 1 ]; then echo '使い方: ./restore.sh /絶対パス/バックアップ先' >&2; exit 1; fi
backup=$(cd "$1" && pwd -P)
cd "$(dirname "$0")"
fail() { echo "$1" >&2; exit 1; }
[ -f "$backup/complete" ] || fail 'バックアップ完了マーカーがありません。'
[ -f .env ] || fail 'README の手順で deployment.env を .env にコピーしてください。'
[ "$(git -C .. rev-parse HEAD)" = "$(cat "$backup/source.commit")" ] || fail 'バックアップに記録されたコミットをチェックアウトしてください。'
dc() { docker compose -f compose.yaml "$@"; }
storage() {
    executable=$1
    shift
    dc run --rm --no-deps -T --user root --entrypoint "$executable" web "$@"
}
mkdir -p .runtime
mkdir .runtime/start.lock 2>/dev/null || fail '他の起動・バックアップ・復元処理が進行中です。'
trap 'rmdir .runtime/start.lock' EXIT
trap 'exit 1' HUP INT TERM
running=$(dc ps --status running --services)
running=$(printf '%s\n' "$running" | awk '$0 == "web" || $0 == "cron"')
[ -z "$running" ] || fail '新しい復元先を使用してください。Web または cron が動作中です。'
dc build web
dc up -d --wait db
tables=$(dc exec -T db psql -X -A -t -v ON_ERROR_STOP=1 -U moodle -d moodle -c "SELECT count(*) FROM pg_tables WHERE schemaname='public'")
[ "$tables" = 0 ] || fail '復元先の DB にテーブルがあるため停止しました。'
files=$(storage find /var/www/moodledata -mindepth 1 -maxdepth 1 -print -quit)
[ -z "$files" ] || fail '復元先の moodledata にファイルがあるため停止しました。'
dc exec -T db pg_restore --list < "$backup/database.dump" > /dev/null
tar -tzf "$backup/moodledata.tar.gz" > /dev/null
dc exec -T db pg_restore --single-transaction --exit-on-error --no-owner --no-privileges -U moodle -d moodle < "$backup/database.dump"
storage tar -C /var/www/moodledata -xzf - < "$backup/moodledata.tar.gz"
if [ -f "$backup/initial-logins" ] && [ ! -e .runtime/logins ]; then install -m 0600 "$backup/initial-logins" .runtime/logins; fi
rmdir .runtime/start.lock
trap - EXIT
exec ./start.sh
