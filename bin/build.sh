#!/usr/bin/env bash
#
# Produce a distributable, dependency-scoped build in build/.
#
# Vendor code is prefixed into PRWC\Vendor so this plugin can coexist with any
# other plugin shipping the same library. Our own namespaces are NOT prefixed:
# add-ons compile against \PRWC\Contracts\*, and rewriting those names would
# break every add-on on every release. verify-public-api.php asserts that.
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

SCOPER_VERSION="0.18.11"
SCOPER_PHAR="${ROOT}/.tools/php-scoper.phar"

echo "==> Installing production dependencies"
composer install --no-dev --optimize-autoloader --classmap-authoritative

if [[ ! -f "${SCOPER_PHAR}" ]]; then
  echo "==> Fetching PHP-Scoper ${SCOPER_VERSION}"
  mkdir -p "${ROOT}/.tools"
  curl -sSL -o "${SCOPER_PHAR}" \
    "https://github.com/humbug/php-scoper/releases/download/${SCOPER_VERSION}/php-scoper.phar"
  chmod +x "${SCOPER_PHAR}"
fi

echo "==> Scoping dependencies"
rm -rf build
php "${SCOPER_PHAR}" add-prefix --output-dir=build --force --quiet

echo "==> Dumping scoped autoloader"
composer dump-autoload --working-dir=build --no-dev --optimize --classmap-authoritative

echo "==> Building admin assets"
npm ci
npm run build

echo "==> Verifying the public API survived scoping"
php bin/verify-public-api.php

echo "==> Restoring development dependencies"
composer install

echo "Build complete: build/"
