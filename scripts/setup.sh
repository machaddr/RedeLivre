#!/usr/bin/env bash
# Guided installation for an empty, pre-provisioned MySQL database.
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ -e config/app.php || -L config/app.php ]]; then
    printf '%s\n' 'Existing configuration found. See doc/maintenance.md.'
    exit 1
fi
if [[ ! -f vendor/autoload.php ]]; then
    if ! command -v composer >/dev/null; then
        printf '%s\n' 'Install Composer 2 or use the web archive. See doc/setup.md.' >&2
        exit 1
    fi
    composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
fi
php scripts/instance.php hosting
read -r -p 'Site origin (https://community.example.org) ' REDE_URL
read -r -p 'Instance name [Rede Livre] ' REDE_NAME
read -r -p 'Database host [127.0.0.1] ' REDE_DB_HOST
read -r -p 'Database port [3306] ' REDE_DB_PORT
read -r -p 'Empty database name ' REDE_DB_NAME
read -r -p 'Database user ' REDE_DB_USER
IFS= read -r -s -p 'Database password ' REDE_DB_PASSWORD
printf '\n'
read -r -p 'Administrator username ' REDE_ADMIN
read -r -p 'Administrator email ' REDE_ADMIN_EMAIL
IFS= read -r -s -p 'Administrator password (12–72 bytes) ' REDE_ADMIN_PASSWORD
printf '\n'
IFS= read -r -s -p 'Repeat administrator password ' repeat
printf '\n'
if [[ "$repeat" != "$REDE_ADMIN_PASSWORD" ]]; then
    printf '%s\n' 'Passwords did not match. No instance created.'
    exit 1
fi
unset repeat
export REDE_URL REDE_NAME REDE_DB_HOST REDE_DB_PORT REDE_DB_NAME REDE_DB_USER REDE_DB_PASSWORD
export REDE_ADMIN REDE_ADMIN_EMAIL REDE_ADMIN_PASSWORD
exec php scripts/instance.php install
