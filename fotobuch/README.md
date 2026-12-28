# Fotobuch

App für Nextcloud 34: zeigt die Fotos eines Ordners als Buch zum Durchblättern. Originaldateien werden nur gelesen, nie verändert.

**Stand: Etappe 4.** Der ganze Ablauf geht: Ordner wählen, Buch einrichten, speichern, durchblättern, bearbeiten, löschen. Leere und gelöschte Ordner, beendete Freigaben, defekte Bilder und 2000 Fotos sind geprüft. Das fertige Paket für den Server fehlt noch (Etappe 5). Der Bauauftrag steht in `CLAUDE.md`.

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

## Voraussetzungen auf dem Server

- Die mitgelieferte App «Photos» ist aktiv. Sie liefert Aufnahmedatum und Bildmasse. Was fehlt, liest Fotobuch beim ersten Öffnen selbst aus den Dateien und merkt es sich in der Datenbank.
- Imagick mit HEIC-Unterstützung, im offiziellen Image enthalten.
- Für HEIC steht `OC\Preview\HEIC` in `enabledPreviewProviders`. Achtung: Die Liste ersetzt die Vorgabe, darum müssen auch alle bisherigen Einträge wie `OC\Preview\JPEG` darin stehen.

## Bekannte Falle

Aufnahmedaten nachzutragen ist für Fotobuch nicht nötig, siehe oben. Wer es für andere Apps trotzdem tut: `occ files:scan <user> --generate-metadata` bricht in Nextcloud 34.0.7 beim ersten defekten Bild ab, dessen EXIF-Daten sich nicht lesen lassen. Alle folgenden Dateien bleiben dann ohne Metadaten, und ein neuer Versuch meldet bis zu einer Stunde lang «Another process is already scanning». Mit `-vv` zeigt der Befehl, bei welcher Datei er stoppt.
