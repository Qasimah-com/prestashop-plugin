#!/usr/bin/env sh
# Builds build/qasimha-<version>.zip, the module PrestaShop's "Upload a module" accepts, with the SDK in vendor/.
# Runs Composer in Docker when it is not installed. Run from anywhere.
set -eu

MODULE_DIR="$(cd "$(dirname "$0")/.." && pwd)"
# The PHP SDK bundled in the zip: QASIMHA_PHP_SDK_DIR, sdks/php of a full checkout, or a php-sdk clone next to this repository.
SDK_DIR="${QASIMHA_PHP_SDK_DIR:-}"
if [ -z "$SDK_DIR" ]; then
    for d in "$MODULE_DIR/../../sdks/php" "$MODULE_DIR/../sparkhorizon.qasimha.php-sdk" "$MODULE_DIR/../php-sdk"; do
        if [ -f "$d/composer.json" ]; then SDK_DIR="$d"; break; fi
    done
fi
[ -f "$SDK_DIR/composer.json" ] || {
    echo "Qasimha PHP SDK not found. Clone it next to this repository or set QASIMHA_PHP_SDK_DIR to its folder." >&2
    exit 1
}
VERSION="$(sed -n "s/.*const MODULE = '\([^']*\)'.*/\1/p" "$MODULE_DIR/src/Version.php")"
[ -n "$VERSION" ] || { echo "Could not read the module version." >&2; exit 1; }

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

# Install production dependencies into a scratch copy so the developer's vendor/ (with dev tools) is untouched.
mkdir -p "$STAGE/src/plugins/prestashop" "$STAGE/src/sdks"
mkdir "$STAGE/src/sdks/php"
(cd "$SDK_DIR" && tar cf - --exclude=./vendor --exclude=./.git .) | (cd "$STAGE/src/sdks/php" && tar xf -)
(cd "$MODULE_DIR" && tar cf - --exclude=./vendor --exclude=./build --exclude=./composer.lock .) | (cd "$STAGE/src/plugins/prestashop" && tar xf -)
if command -v composer >/dev/null 2>&1; then
    (cd "$STAGE/src/plugins/prestashop" && composer install --no-dev --optimize-autoloader --no-interaction --quiet)
else
    docker run --rm -v "$STAGE/src":/work -w /work/plugins/prestashop composer:2 \
        composer install --no-dev --optimize-autoloader --no-interaction --quiet
fi

mkdir "$STAGE/qasimha"
for f in qasimha.php index.php config.xml logo.png composer.json LICENSE CHANGELOG.md controllers src views translations vendor; do
    cp -R "$STAGE/src/plugins/prestashop/$f" "$STAGE/qasimha/"
done
# PrestaShop expects an index.php in every directory, vendor/ included.
find "$STAGE/qasimha" -type d | while read -r d; do
    [ -f "$d/index.php" ] || cp "$MODULE_DIR/index.php" "$d/index.php"
done
mkdir -p "$MODULE_DIR/build"
OUT="$MODULE_DIR/build/qasimha-$VERSION.zip"
rm -f "$OUT"
(cd "$STAGE" && zip -qr "$OUT" qasimha)
echo "$OUT"
