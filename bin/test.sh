#!/usr/bin/env bash
# Module tests: PHPUnit inside the Docker store (Magento's PHPUnit, module mounted at app/code/Irios/Media) and the
# storefront JS with vitest. The store must be up (bin/setup-store.sh).
set -euo pipefail
cd "$(dirname "$0")/.."
docker compose exec -T -u www-data php vendor/bin/phpunit --no-extensions -c dev/tests/unit/phpunit.xml.dist app/code/Irios/Media/Test/Unit
npx vitest run
