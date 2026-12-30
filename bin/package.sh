#!/usr/bin/env bash
#
# Produce the zip that gets uploaded to WordPress.org.
#
# The zip contains exactly one top-level directory named after the plugin slug,
# holding what the plugin needs at runtime PLUS the source of everything that
# was compiled into it.
#
# That second part is a guideline requirement, not a preference. Guideline 4
# requires public, maintained access to the source and build tools behind any
# compiled or minified file. assets/*/build/index.js is minified webpack
# output, so assets/*/src and the configuration needed to regenerate it ship
# alongside. An earlier version of this script left them out on the theory
# that a smaller zip asks fewer questions; the plugin review asked the
# opposite question, and was right to.
#
# Test suites, CI configuration and node_modules still stay out. They are not
# the source of anything that ships.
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

mkdir -p "${STAGE}/assets/admin" "${STAGE}/assets/checkout" "${STAGE}/assets/messages"
cp -R assets/admin/build "${STAGE}/assets/admin/build"
cp -R assets/checkout/build "${STAGE}/assets/checkout/build"
cp -R assets/messages/build "${STAGE}/assets/messages/build"
cp -R assets/images "${STAGE}/assets/images"

# The unminified source of both bundles above, and the configuration that
# turns one into the other. Without these, the only JavaScript in the zip is
# machine-generated and unreadable, which Guideline 4 does not allow.
cp -R assets/admin/src "${STAGE}/assets/admin/src"
cp -R assets/checkout/src "${STAGE}/assets/checkout/src"
cp -R assets/messages/src "${STAGE}/assets/messages/src"
cp package.json webpack.config.js tsconfig.json postcss.config.js "${STAGE}/"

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
