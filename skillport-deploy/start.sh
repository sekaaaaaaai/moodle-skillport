#!/bin/sh
set -eu
cd "$(dirname "$0")"
umask 077

fail() { echo "$1" >&2; exit 1; }
case "$#:${1:-}" in 0:|1:--upgrade) ;; *) fail '使い方: ./start.sh [--upgrade]';; esac
if [ ! -f ../public/version.php ] || [ ! -f ../public/local/skillport/cli/seed.php ]; then
    fail 'Moodle 本体と public/local/skillport を展開してから実行してください。'
fi
mkdir -p .runtime
mkdir .runtime/start.lock 2>/dev/null || fail '他の起動・バックアップ・復元処理が進行中です（.runtime/start.lock）。'
trap 'rmdir .runtime/start.lock' EXIT
trap 'exit 1' HUP INT TERM

if [ ! -f .env ]; then
    [ "${SKILLPORT_MODE:-local}" = local ] || fail '本番起動には production.env.example を .env にコピーして設定してください。'
    port=${SKILLPORT_PORT:-8087}
    case "$port" in ''|*[!0-9]*) fail 'ポートに整数を指定してください。';; esac
    printf 'SKILLPORT_MODE=local\nSKILLPORT_PORT=%s\n' "$port" > .runtime/env.new
    mv .runtime/env.new .env
fi
chmod 600 .env
# .env is an operator-managed file using shell-compatible KEY=value assignments.
. ./.env
SKILLPORT_PORT=${SKILLPORT_PORT:-8087}
SKILLPORT_MODE=${SKILLPORT_MODE:-local}
SKILLPORT_BIND=${SKILLPORT_BIND:-127.0.0.1}
case "$SKILLPORT_PORT" in ''|*[!0-9]*) fail 'ポートに整数を指定してください。';; esac
if ! [ "$SKILLPORT_PORT" -ge 1 ] || ! [ "$SKILLPORT_PORT" -le 65535 ]; then
    fail 'ポートは 1〜65535 を指定してください。'
fi
case "$SKILLPORT_MODE" in
    local)
        [ "$SKILLPORT_BIND" = 127.0.0.1 ] || fail 'ローカル環境は 127.0.0.1 にバインドしてください。'
        portal="http://localhost:$SKILLPORT_PORT"
        ;;
    production)
        portal=${SKILLPORT_PUBLIC_URL:-}
        printf '%s\n' "$portal" | grep -Eq '^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?$' || fail '公開 HTTPS オリジンを指定してください（末尾の / は省略）。'
        case "$portal" in https://lms.example.org) fail 'SKILLPORT_PUBLIC_URL を運用ドメインに変更してください。';; esac
        case "${SKILLPORT_ADMIN_EMAIL:-}" in ''|admin@example.org|*@example.invalid) fail '本番用の管理者メールアドレスを指定してください。';; esac
        ;;
    *) fail 'SKILLPORT_MODE に local または production を指定してください。';;
esac
if [ -z "${SKILLPORT_DBPASS:-}" ]; then
    SKILLPORT_DBPASS=$(openssl rand -hex 32)
    printf '\nSKILLPORT_DBPASS=%s\n' "$SKILLPORT_DBPASS" >> .env
fi
export SKILLPORT_DBPASS SKILLPORT_PORT SKILLPORT_BIND SKILLPORT_MODE

dc() { docker compose -f compose.yaml "$@"; }
appcli() { dc run --rm --no-deps -T --user www-data --entrypoint php web "$@"; }
sql() { dc exec -T db psql -X -A -t -v ON_ERROR_STOP=1 -U moodle -d moodle -c "$1"; }
dc config --quiet

if [ -e ../config.php ] && ! cmp -s config-loader.php ../config.php; then
    previous=$(openssl dgst -sha256 ../config.php | awk '{print $NF}')
    [ "$previous" = 2d44e9f3ebb7700ea329a799b78e7eae7841cb9782c972808cab6080e3c6310f ] || fail '既存の config.php は独自設定のため保持しました。別の配備ディレクトリを使用してください。'
    install -m 0644 config-loader.php ../config.php
elif [ ! -e ../config.php ]; then
    install -m 0644 config-loader.php ../config.php
fi

if [ "${1:-}" = --upgrade ]; then
    dc stop web cron
fi
locksum=$(openssl dgst -sha256 ../composer.lock | awk '{print $NF}')
if [ ! -f ../vendor/autoload.php ] || [ ! -f .runtime/vendor-lock ] || [ "$(cat .runtime/vendor-lock)" != "$locksum" ]; then
    if [ "$SKILLPORT_MODE" = production ] && [ "${1:-}" != --upgrade ]; then
        running=$(dc ps --status running --services)
        running=$(printf '%s\n' "$running" | awk '$0 == "web" || $0 == "cron"')
        [ -z "$running" ] || fail '稼働中の Composer 依存関係が変わりました。バックアップして ./start.sh --upgrade を実行してください。'
    fi
    dc --profile setup run --rm --no-deps -T --user "$(id -u):$(id -g)" deps
    printf '%s\n' "$locksum" > .runtime/vendor-lock
fi
dc up -d --wait db
schema=$(sql "SELECT CASE
    WHEN NOT EXISTS (SELECT 1 FROM pg_tables WHERE schemaname = 'public') THEN 'empty'
    WHEN to_regclass('public.mdl_config') IS NULL OR to_regclass('public.mdl_user') IS NULL
        OR to_regclass('public.mdl_course') IS NULL THEN 'partial'
    ELSE 'moodle' END")
incomplete() {
    fail 'DB に初期化途中のテーブルがあるか、Moodle の初期設定が完了していません。配備ガイド「初期化が途中で止まった場合」を確認してください。'
}

if [ "$schema" = empty ]; then
    if [ ! -f .runtime/logins ]; then
        adminpass=$(openssl rand -hex 20)
        printf 'ADMIN_PASSWORD=Aa1!%s\n' "$adminpass" > .runtime/logins.new
        if [ "$SKILLPORT_MODE" = local ]; then
            learnerpass=$(openssl rand -hex 20)
            printf 'LEARNER_PASSWORD=Lr1!%s\n' "$learnerpass" >> .runtime/logins.new
        fi
        mv .runtime/logins.new .runtime/logins
    fi
    printf '%s\n' "$SKILLPORT_MODE" > .runtime/provision-pending
    . ./.runtime/logins
    if ! printf '%s' "$ADMIN_PASSWORD" | appcli skillport-deploy/first-install.php; then
        fail 'Moodle の初回インストールに失敗しました。直前のエラーと配備ガイド「初期化が途中で止まった場合」を確認してください。'
    fi
elif [ "$schema" = moodle ]; then
    # Moodle writes the version during core installation and activates roles after setting up the admin account.
    configured=$(sql "SELECT
        EXISTS (SELECT 1 FROM mdl_config WHERE name = 'version' AND value NOT IN ('', '0'))
        AND EXISTS (SELECT 1 FROM mdl_config WHERE name = 'rolesactive' AND value = '1')
        AND EXISTS (SELECT 1 FROM mdl_course WHERE format = 'site' AND shortname <> '' AND fullname <> '')")
    [ "$configured" = t ] || incomplete
    if [ "$SKILLPORT_MODE" = production ]; then
        demo=$(sql "SELECT EXISTS (SELECT 1 FROM mdl_user WHERE username='skillport.learner' AND deleted=0 AND suspended=0)")
        [ "$demo" = f ] || fail '試用受講者が有効です。本番公開前にユーザー管理で利用停止にしてください。'
    fi
    if [ "${1:-}" = --upgrade ]; then
        appcli admin/cli/upgrade.php --non-interactive
        appcli admin/cli/purge_caches.php
    elif appcli admin/cli/upgrade.php --is-pending; then
        :
    else
        rc=$?
        [ "$rc" -ne 2 ] || fail 'Moodle の更新が必要です。バックアップして ./start.sh --upgrade を実行してください。'
        exit "$rc"
    fi
elif [ "$schema" = partial ]; then
    incomplete
else
    fail 'DB の初期化状態を取得できません。'
fi

if [ -f .runtime/provision-pending ]; then
    [ "$(cat .runtime/provision-pending)" = "$SKILLPORT_MODE" ] || fail '初期化途中にモードが変わりました。元の .env で初期化を完了してください。'
    appcli skillport-deploy/local-setup.php --prepare
    appcli public/local/skillport/cli/seed.php
    if [ "$SKILLPORT_MODE" = local ]; then
        . ./.runtime/logins
        printf '%s' "$LEARNER_PASSWORD" | appcli skillport-deploy/local-setup.php
    fi
    rm .runtime/provision-pending
fi
dc up -d web cron
printf '\n受講ポータル  %s/local/skillport/\n' "$portal"
if [ -f .runtime/logins ]; then
    printf '初期パスワードの保管先: skillport-deploy/.runtime/logins\n'
fi
