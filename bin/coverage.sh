#!/usr/bin/env bash
# Test coverage of the module's PHP, with PHPUnit inside the Docker store (the store must be up: bin/setup-store.sh).
#
#   bin/coverage.sh            # summary, and build/coverage/index.html
#
# It fails below the minimum. The minimum goes up as what is missing gets covered; it is not lowered to make the build
# pass. The storefront JS is not measured: the tests run it with eval (so that it is tested exactly as served), and no
# coverage tool sees inside that.
set -euo pipefail
cd "$(dirname "$0")/.."
MIN=${MIN:-53}
MODULE=app/code/Irios/Media
docker compose exec -T -u root php sh -c 'php -m | grep -qi pcov || (pecl install pcov >/dev/null 2>&1 && docker-php-ext-enable pcov >/dev/null 2>&1)'
# The module is mounted read only, so the reports are written inside the container and copied out afterwards
docker compose exec -T -u www-data php php -d pcov.enabled=1 -d pcov.directory="/var/www/html/$MODULE" \
    vendor/bin/phpunit --no-extensions -c dev/tests/unit/phpunit.xml.dist \
    --coverage-clover /tmp/irios-coverage.xml --coverage-html /tmp/irios-coverage \
    "$MODULE/Test/Unit"
# Magento's own PHPUnit configuration measures the whole store (its installer among it): only the module counts here
PCT=$(docker compose exec -T -u www-data php php -r '
$report = simplexml_load_file("/tmp/irios-coverage.xml");
$covered = 0;
$total = 0;
foreach ($report->xpath("//file") as $file) {
    $name = (string) $file["name"];
    if (!str_contains($name, "/app/code/Irios/Media/") || str_contains($name, "/Test/")) {
        continue;
    }
    $total += (int) $file->metrics["statements"];
    $covered += (int) $file->metrics["coveredstatements"];
}
printf("%.2f", $total ? $covered * 100 / $total : 0);
')
rm -rf build/coverage
mkdir -p build
docker compose cp php:/tmp/irios-coverage build/coverage
echo "==> Lines: ${PCT}% of the module (minimum ${MIN}%), report in build/coverage/index.html"
awk -v p="$PCT" -v m="$MIN" 'BEGIN { exit (p+0 >= m+0) ? 0 : 1 }' \
    || { echo "ERROR: coverage below the minimum" >&2; exit 1; }
