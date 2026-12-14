#!/usr/bin/env bash
#
# Produce the zip that gets uploaded to WordPress.org.
#
# The zip must contain exactly one top-level directory named after the plugin
# slug, holding only what the plugin needs at runtime. Everything used to build
# or test it is left out: reviewers read what is in the zip, and shipping test
# suites, build configs and node_modules invites questions that have nothing to
# do with the plugin.
#
# Two things in here are easy to get wrong and fatal if you do:
#
#   1. vendor/ MUST be present. There are no runtime dependencies, but the
#      plugin's own classes load through Composer's PSR-4 autoloader, and
#      locate_autoloader() aborts with "missing its dependencies" without it.
#      It is also gitignored, so `git archive` alone produces a dead plugin.
#   2. assets/*/build MUST be present and freshly built. Those are gitignored
#      too, and the admin screen renders nothing without them.
#
set -euo pipefail

SLUG="payment-router-for-woocommerce"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
STAGE="${ROOT}/dist/${SLUG}"

cd "${ROOT}"

# Checked before anything is built. The zip is the last point at which
# a version that disagrees with readme.txt's Stable tag is cheap to fix;
# after upload, WordPress.org is already serving the wrong thing.
echo "==> Verifying release metadata"
php bin/verify-release.php

echo "==> Building admin and checkout assets"
npm ci
npm run build

echo "==> Installing production dependencies only"
composer install --no-dev --optimize-autoloader --classmap-authoritative --quiet

echo "==> Staging ${SLUG}/"
rm -rf "${ROOT}/dist"
mkdir -p "${STAGE}"

# Runtime files only. Anything not named here does not ship.
#
# composer.json ships even though nothing at runtime reads it: Plugin
# Check warns (missing_composer_json_file) when vendor/autoload.php is
# present without it, because a reviewer looking at a vendor directory
# has no other way to see what was vendored and why.
cp "${SLUG}.php" uninstall.php readme.txt LICENSE composer.json "${STAGE}/"
cp -R src "${STAGE}/src"
cp -R languages "${STAGE}/languages"
cp -R vendor "${STAGE}/vendor"

mkdir -p "${STAGE}/assets/admin" "${STAGE}/assets/checkout"
cp -R assets/admin/build "${STAGE}/assets/admin/build"
cp -R assets/checkout/build "${STAGE}/assets/checkout/build"

# Composer keeps its own tooling in vendor/bin; nothing runtime needs it.
rm -rf "${STAGE}/vendor/bin"

echo "==> Zipping"
cd "${ROOT}/dist"
zip -rq "${SLUG}.zip" "${SLUG}" -x '*.DS_Store'

cd "${ROOT}"
echo "==> Restoring development dependencies"
composer install --quiet

echo
echo "Built dist/${SLUG}.zip"
du -h "dist/${SLUG}.zip" | cut -f1 | sed 's/^/  size: /'
