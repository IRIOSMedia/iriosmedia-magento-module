#!/usr/bin/env bash
# End-to-end flow in the Docker store (docker compose up -d && bin/setup-store.sh) with the IRIOS Media simulator:
# Playwright, in Docker on the store's network, checks what IRIOS Media receives (e2e/flow.spec.mjs).
#
#   e2e/run.sh
#
# The store's IRIOS Media settings are saved, replaced with the test ones for the run and restored afterwards (also if
# the tests fail).
set -euo pipefail
cd "$(dirname "$0")/.."
PW_VERSION=1.48.2
NGINX=$(docker compose ps -q nginx)
NETWORK=$(docker inspect "$NGINX" --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}}{{end}}')
NGINX_IP=$(docker inspect "$NGINX" --format '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}')
magento() { docker compose exec -T php bin/magento "$@"; }
sql() { docker compose exec -T php mysql -h db -u magento -pmagento magento "$@" 2>/dev/null; }

echo "==> Saving the store's IRIOS Media settings"
# As SQL statements (values escaped by MySQL's QUOTE), restored in one go
BACKUP=$(sql -N --raw -e "SELECT CONCAT('INSERT INTO core_config_data (scope, scope_id, path, value) VALUES (', QUOTE(scope), ', ', scope_id, ', ', QUOTE(path), ', ', IFNULL(QUOTE(value), 'NULL'), ');') FROM core_config_data WHERE path LIKE 'irios_media/%'" < /dev/null)
SAVED=$(printf '%s\n' "$BACKUP" | grep -c '^INSERT' || true)
echo "    $SAVED settings saved"
restore() {
    echo "==> Restoring the store's IRIOS Media settings"
    printf 'DELETE FROM core_config_data WHERE path LIKE %s;\n%s\n' "'irios_media/%'" "$BACKUP" | sql
    RESTORED=$(sql -N -e "SELECT COUNT(*) FROM core_config_data WHERE path LIKE 'irios_media/%'" < /dev/null)
    [[ $RESTORED == "$SAVED" ]] || echo "    WARNING: $SAVED settings saved, $RESTORED restored" >&2
    magento cache:flush -q < /dev/null
}
trap restore EXIT

echo "==> Test settings"
set_config() { magento config:set "irios_media/$1" "$2" -q < /dev/null; }
set_config general/enabled 1
set_config general/js_domain shop.irios.test
set_config general/store_id 42
set_config general/consent_mode always
set_config sponsored/enabled 1
set_config sponsored/label ''
set_config sponsored/slots '{"_1":{"position":"1","ad_unit":"7","auth":"e2e"},"_3":{"position":"3","ad_unit":"7","auth":"e2e"}}'
set_config display/enabled 1
set_config display/list '{"_s":{"tag":"plp-desktop","format":"image","device":"desktop","ad_unit":"8","auth":"e2e","position":"category_sidebar"},"_v":{"tag":"pdp","format":"video","device":"all","ad_unit":"9","auth":"e2e","position":"product_before_related"}}'
set_config push/enabled 1
set_config push/ad_unit 11
set_config push/auth e2e
set_config push/trigger after_pages
set_config push/after_pages 1
set_config push/repeat_days 0
magento cache:flush -q

echo "==> Playwright"
# The tests are copied into the container: npm writes nothing into the repo
docker run --rm --network "$NETWORK" --add-host "magento.test:$NGINX_IP" -v "$PWD/e2e:/e2e:ro" "mcr.microsoft.com/playwright:v$PW_VERSION-noble" \
    bash -c "cp -r /e2e /work && cd /work && npm init -y >/dev/null && npm install --no-audit --no-fund @playwright/test@$PW_VERSION >/dev/null && npx playwright test ${E2E_SPEC:-}"
