#!/usr/bin/env bash
# Builds the module package: dist/iriosmedia-module-irios-media-<version>.zip, with the version written in its
# composer.json (the source has none: on Packagist/GitHub, Composer takes it from the git tag).
#   bin/package.sh            # version from the last git tag (git describe)
#   bin/package.sh 1.2.0      # a given version
# The zip installs with Composer (an "artifact" repository) or, unzipped, in app/code/Irios/Media.
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION="${1:-$(git describe --tags --abbrev=0 2>/dev/null || echo 0.0.0-dev)}"
VERSION="${VERSION#v}"
OUT="dist/iriosmedia-module-irios-media-$VERSION.zip"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
# The storefront JS is built from web/js/src (npm run build:js) and committed: the zip must not ship a different
# file from the one the tests ran against, and the modules themselves are not part of the module
if command -v node >/dev/null 2>&1 && [[ -d node_modules/esbuild ]]; then
    node bin/build-js.mjs
fi

rsync -a --exclude Test --exclude 'web/js/src' src/ "$TMP/"
python3 -I - "$TMP/composer.json" "$VERSION" <<'PY'
import json, sys
path, version = sys.argv[1], sys.argv[2]
data = json.load(open(path))
data["version"] = version
json.dump(data, open(path, "w"), indent=4)
open(path, "a").write("\n")
PY
mkdir -p dist
rm -f "$OUT"
(cd "$TMP" && zip -qr - .) > "$OUT"
echo "$OUT"
