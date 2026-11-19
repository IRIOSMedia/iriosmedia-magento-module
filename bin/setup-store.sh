#!/usr/bin/env bash
# Installs the local Magento Open Source store (docker-compose.yml) with sample data: http://magento.test
#
#   cp auth.json.example auth.json && edit it   # Magento Marketplace access keys (git-ignored, never printed)
#   bin/setup-store.sh                          # first time: downloads Magento and its sample data (slow)
#
# Development only: admin / admin123, two-factor authentication off, developer mode.
# MAGENTO_VERSION: Magento Open Source version (default 2.4.8-p5).
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="${MAGENTO_VERSION:-2.4.8-p5}"
DOMAIN=magento.test

[[ -f auth.json ]] || { echo "Missing auth.json: copy auth.json.example and put your Magento Marketplace access keys in it" >&2; exit 1; }
ip=$(python3 -c "import socket; print(socket.gethostbyname('$DOMAIN'))" 2>/dev/null || true)
[[ $ip == 127.0.0.1 ]] || { echo "$DOMAIN must point to 127.0.0.1: add '127.0.0.1 $DOMAIN' to /etc/hosts (sudo)" >&2; exit 1; }

php() { docker compose exec -T -u www-data -e COMPOSER_AUTH="$(cat auth.json)" php "$@"; }
magento() { docker compose exec -T -u www-data php bin/magento "$@"; }

echo "==> Containers (database, OpenSearch, Valkey, PHP)"
docker compose up -d --build db opensearch valkey php

# The module is mounted at app/code/Irios/Media: Docker creates those folders as root inside the store volume
docker compose exec -T php chown www-data:www-data /var/www/html/app /var/www/html/app/code /var/www/html/app/code/Irios

if ! docker compose exec -T php test -f /var/www/html/bin/magento; then
    echo "==> Magento Open Source $VERSION (composer, with your access keys)"
    # create-project needs an empty folder: the store root already has the module mount point
    php rm -rf /tmp/magento
    php composer create-project --no-interaction --no-progress \
        --repository-url=https://repo.magento.com/ "magento/project-community-edition=$VERSION" /tmp/magento
    php sh -c 'cp -a /tmp/magento/. /var/www/html/ && rm -rf /tmp/magento'
fi

if ! docker compose exec -T php test -f /var/www/html/app/etc/env.php; then
    echo "==> Installing the store"
    magento setup:install \
        --base-url="http://$DOMAIN/" --use-rewrites=1 --backend-frontname=admin \
        --db-host=db --db-name=magento --db-user=magento --db-password=magento \
        --admin-firstname=Admin --admin-lastname=Local --admin-email=admin@example.test \
        --admin-user=admin --admin-password=admin123 \
        --language=es_ES --currency=EUR --timezone=Europe/Madrid \
        --search-engine=opensearch --opensearch-host=opensearch --opensearch-port=9200 \
        --cache-backend=redis --cache-backend-redis-server=valkey --cache-backend-redis-db=0 \
        --page-cache=redis --page-cache-redis-server=valkey --page-cache-redis-db=1 \
        --session-save=redis --session-save-redis-host=valkey --session-save-redis-db=2

    echo "==> Sample data (Luma: products, categories, customers)"
    php sh -c 'COMPOSER_MEMORY_LIMIT=-1 bin/magento sampledata:deploy'
    magento setup:upgrade

    echo "==> Development settings"
    magento module:disable Magento_AdminAdobeImsTwoFactorAuth Magento_TwoFactorAuth
    magento config:set admin/security/use_form_key 0   # admin URLs without secret keys
    magento config:set admin/security/admin_account_sharing 1   # same admin open in several browsers/scripts
    magento deploy:mode:set developer
    magento config:set web/cookie/cookie_domain "$DOMAIN"
    magento indexer:reindex
    magento cache:flush
fi

echo "==> IRIOS Media module (src/, mounted at app/code/Irios/Media)"
if [[ -f src/registration.php ]] && ! docker compose exec -T -u www-data php bin/magento module:status Irios_Media | grep -q 'enabled'; then
    magento module:enable Irios_Media
    magento setup:upgrade
fi

echo "==> Web server"
docker compose --profile web up -d nginx
echo "==> Ready: http://$DOMAIN  (admin: http://$DOMAIN/admin, admin / admin123)"
