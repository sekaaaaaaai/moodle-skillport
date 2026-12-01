#!/bin/sh
set -eu
cache=/tmp/skillport-composer
mkdir -p "$cache"
export COMPOSER_HOME="$cache"
export COMPOSER_ALLOW_SUPERUSER=1
if [ ! -f "$cache/composer.phar" ]; then
    installer=$(mktemp)
    trap 'rm -f "$installer"' EXIT
    curl -fsSL --retry 3 https://getcomposer.org/installer -o "$installer"
    signature=$(curl -fsSL --retry 3 https://composer.github.io/installer.sig)
    actual=$(php -r 'echo hash_file("sha384", $argv[1]);' "$installer")
    if [ "$actual" != "$signature" ]; then
        echo 'Composer インストーラーの署名が一致しません。' >&2
        exit 1
    fi
    php "$installer" --2 --install-dir="$cache" --filename=composer.phar
fi
exec php "$cache/composer.phar" install --no-interaction --no-dev --prefer-dist --optimize-autoloader
