#!/usr/bin/env bash
# Starts the test Nextcloud, enables the app and fills the folder "Fotobuch-Test".
# Own pictures (for example HEIC files from an iPhone) go into dev/photos/ first.
set -euo pipefail
cd "$(dirname "$0")/.."

run() { docker compose exec -T -u www-data nextcloud "$@"; }
occ() { run php occ "$@"; }

[ -f js/fotobuch-main.mjs ] || { echo "Zuerst bauen: npm ci && npm run build" >&2; exit 1; }

docker compose up -d
echo "Warte auf Nextcloud …"
# The web server starts last. Earlier changes would be lost, the installer still writes the config.
ready() { run curl -fs http://localhost/status.php 2>/dev/null | grep -q '"installed":true'; }
for _ in $(seq 90); do
	ready && break
	sleep 2
done
ready

# The default list plus HEIC. Setting the list replaces the defaults, so all are named.
i=0
for provider in PNG JPEG GIF BMP XBitmap Krita WebP MarkDown TXT OpenDocument HEIC; do
	occ config:system:set enabledPreviewProviders $i --value="OC\\Preview\\$provider" >/dev/null
	i=$((i + 1))
done
occ config:system:set default_language --value=de >/dev/null
occ app:enable fotobuch

target=/var/www/html/data/admin/files/Fotobuch-Test
run php custom_apps/fotobuch/dev/make-photos.php "$target"
run sh -c "if [ -d custom_apps/fotobuch/dev/photos ]; then cp -r custom_apps/fotobuch/dev/photos/. '$target/'; fi"
# One damaged picture makes Nextcloud abort the whole metadata scan, so add it afterwards
run mv "$target/defekt.jpg" /tmp/defekt.jpg
# Metadata only works for files Nextcloud already knows, hence two runs
occ files:scan admin --path=/admin/files/Fotobuch-Test --quiet
occ files:scan admin --path=/admin/files/Fotobuch-Test --generate-metadata
run mv /tmp/defekt.jpg "$target/defekt.jpg"
occ files:scan admin --path=/admin/files/Fotobuch-Test --quiet

echo "Fertig: http://localhost:8080/apps/fotobuch/ (admin / admin)"
