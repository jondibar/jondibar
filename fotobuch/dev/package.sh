#!/usr/bin/env bash
# Builds the archive for the server: build/fotobuch.tar.gz
# Only what the app needs at runtime, so no sources, tests, source maps or node_modules.
set -euo pipefail
cd "$(dirname "$0")/.."

[ -d node_modules ] || npm ci
rm -rf js css build
npx vue-tsc --noEmit
npx vite build --logLevel warn

mkdir -p build/fotobuch
cp -r appinfo css img js l10n lib places templates LICENSE README.md build/fotobuch/
find build/fotobuch -name '*.map' -delete
# The maps are gone, so do not refer to them either
find build/fotobuch/js -name '*.mjs' -exec sed -i '/^\/\/# sourceMappingURL=/d' {} +
find build/fotobuch -type d -exec chmod 755 {} +
find build/fotobuch -type f -exec chmod 644 {} +

# PHP notices an update by the dates of the files, so changes that are not committed yet get the current time
if [ -z "$(git status --porcelain .)" ]; then date=$(git log -1 --format=%ct); else date=$(date +%s); fi

# 33 is www-data in the official image. Fixed order and dates: same sources, same archive.
tar --sort=name --owner=33 --group=33 --numeric-owner --mtime="@$date" \
	-C build -cf - fotobuch | gzip -n9 > build/fotobuch.tar.gz
echo "build/fotobuch.tar.gz: $(du -h build/fotobuch.tar.gz | cut -f1), Version $(sed -n 's/.*<version>\(.*\)<.*/\1/p' appinfo/info.xml)"
