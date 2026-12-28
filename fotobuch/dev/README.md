# Fotobuch entwickeln

Alle Befehle im Ordner `fotobuch` ausführen, nie auf dem produktiven Server. Der Bauauftrag und die Erkenntnisse stehen in `CLAUDE.md`.

## Testumgebung starten

Benötigt Docker, Composer und Node 22 oder 24.

```bash
npm ci
```

```bash
composer install
```

```bash
npm run build
```

```bash
./dev/setup.sh
```

Danach http://localhost:8080/apps/fotobuch/ öffnen, Anmeldung `admin` / `admin`. Eigene Testfotos, zum Beispiel HEIC vom iPhone, vor dem Start in `dev/photos/` legen (wird nicht eingecheckt). Sie erscheinen im Ordner «Eigene Fotos».

Für den Zugriff vom Handy im gleichen WLAN mit `FOTOBUCH_BIND=0.0.0.0 ./dev/setup.sh` starten und `http://<IP des PCs>:8080` öffnen.

Alles wieder entfernen, inklusive Testdaten:

```bash
docker compose down -v
```

## Prüfen

- `npm run test:php`: PHPUnit in der laufenden Test-Nextcloud, mit echten Dateien und zwei Test-Usern. Räumt hinter sich auf
- `npm run test:e2e`: ganzer Ablauf im Browser, am PC und am simulierten Handy, in der laufenden Test-Nextcloud. Braucht Playwright, siehe `tests/e2e/flow.cjs`
- `npm run test:e2e:hardening`: Fehlerfälle und 2000 Fotos im Browser, mit einem zweiten Test-User. Räumt hinter sich auf
- `npm test`: Tests der Seitenaufteilung
- `npm run typecheck`: Typen
- `npm run build:demo`: Buchansicht ohne Nextcloud in `dev/demo/dist`, erwartet dort `photos/1.jpg` bis `photos/24.jpg`

2000 Testbilder erzeugt `php dev/make-photos.php <Ordner> 2000`.

Die Testumgebung nimmt Nextcloud 34.0.5 wie der echte Server. Eine andere Version: `NEXTCLOUD_TAG=34-apache ./dev/setup.sh`

## Paket bauen

```bash
npm run package
```

Erzeugt `build/fotobuch.tar.gz`. Für eine neue Version vorher die Nummer in `appinfo/info.xml` und `package.json` erhöhen, sonst laden Browser alte Dateien aus dem Cache.

## Bekannte Falle

Aufnahmedaten nachzutragen ist für Fotobuch nicht nötig, siehe oben. Wer es für andere Apps trotzdem tut: `occ files:scan <user> --generate-metadata` bricht in Nextcloud 34.0.7 beim ersten defekten Bild ab, dessen EXIF-Daten sich nicht lesen lassen. Alle folgenden Dateien bleiben dann ohne Metadaten, und ein neuer Versuch meldet bis zu einer Stunde lang «Another process is already scanning». Mit `-vv` zeigt der Befehl, bei welcher Datei er stoppt.
