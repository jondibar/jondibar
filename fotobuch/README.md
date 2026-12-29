# Fotobuch

App für Nextcloud 34: zeigt die Fotos eines Ordners als Buch zum Durchblättern, am PC und am Handy. Originaldateien werden nur gelesen, nie verändert.

Ein Buch ist eine gespeicherte Ansicht: Ordner, Filter, Sortierung und Fotos pro Seite. Neue Fotos im Ordner erscheinen beim nächsten Öffnen von selbst. Jeder User sieht nur seine eigenen Bücher.

Bei grossen Ordnern hilft die «Zufällige Auswahl»: Du gibst die Anzahl Fotos vor, zum Beispiel 100 aus 2000. Sie bleibt gleich, bis du auf «Neu mischen» tippst.

Mit «Alle Orte» im Formular filterst du nach Land und Ort. Die App liest dafür die GPS-Daten der Fotos und sucht den nächsten Ort in einer mitgelieferten Liste. Es geht nichts ins Internet. Fotos ohne GPS-Daten übernehmen den Ort des zeitlich nächsten Fotos vom selben Tag, das kann auch einmal falsch sein.

## Voraussetzungen

- Nextcloud 34 mit PHP 8.2 oder neuer
- Die mitgelieferte App «Photos» ist aktiv
- Für iPhone-Fotos (HEIC): Imagick mit HEIC-Unterstützung (im offiziellen Image enthalten) und die HEIC-Vorschau, siehe unten

## Installieren

Die Befehle gelten für den Container `nextcloud-app-1`. Zuerst ein Backup machen. Danach `fotobuch.tar.gz` auf den Server kopieren und dort im gleichen Ordner ausführen:

```bash
docker exec -i -u www-data nextcloud-app-1 tar xz -C /var/www/html/custom_apps < fotobuch.tar.gz
```

```bash
docker exec -u www-data nextcloud-app-1 php occ app:enable fotobuch
```

`/var/www/html` oder `custom_apps` muss auf dem Server gespeichert sein, sonst ist die App nach dem nächsten Update des Containers weg. Das zeigt dieser Befehl, einer der beiden Pfade muss als `Destination` vorkommen:

```bash
docker inspect nextcloud-app-1 --format '{{json .Mounts}}'
```

## HEIC-Vorschau einschalten

Ab Werk ist sie aus, iPhone-Fotos erscheinen dann als Platzhalter. Zuerst nachsehen, was eingestellt ist:

```bash
docker exec -u www-data nextcloud-app-1 php occ config:system:get enabledPreviewProviders
```

**Steht `OC\Preview\HEIC` in der Liste,** ist nichts zu tun.

**Zeigt der Befehl eine Liste ohne HEIC,** diesen Eintrag ergänzen. Die übrigen bleiben erhalten:

```bash
docker exec -u www-data nextcloud-app-1 php occ config:system:set enabledPreviewProviders 99 --value='OC\Preview\HEIC'
```

**Zeigt der Befehl nichts,** die Vorgabe samt HEIC setzen. Nur HEIC zu setzen, würde alle anderen Vorschaubilder abschalten:

```bash
i=0; for p in PNG JPEG GIF BMP XBitmap Krita WebP MarkDown TXT OpenDocument HEIC; do
  docker exec -u www-data nextcloud-app-1 php occ config:system:set enabledPreviewProviders $i --value="OC\\Preview\\$p"; i=$((i+1))
done
```

## Aktualisieren

Die Bücher liegen in der Datenbank und bleiben erhalten. Den alten Ordner entfernen:

```bash
docker exec -u www-data nextcloud-app-1 rm -r /var/www/html/custom_apps/fotobuch
```

Das neue Archiv entpacken und einschalten wie beim Installieren. Danach die Aktualisierung abschliessen:

```bash
docker exec -u www-data nextcloud-app-1 php occ upgrade
```

Zum Schluss den Container neu starten. Sonst arbeitet PHP noch mit alten Dateien aus dem Zwischenspeicher, und die Bücher zeigen Fehler:

```bash
docker restart nextcloud-app-1
```

## Abschalten

Die Bücher bleiben erhalten und sind nach dem Einschalten wieder da:

```bash
docker exec -u www-data nextcloud-app-1 php occ app:disable fotobuch
```

## Gut zu wissen

- Das erste Öffnen eines grossen Ordners dauert länger, weil Nextcloud die Vorschaubilder erst erzeugt.
- Fehlen Aufnahmedatum oder Bildmasse, liest die App sie selbst aus der Datei. Ohne Aufnahmedatum zählt das Dateidatum.
- Vor einem Update auf Nextcloud 35 braucht es eine angepasste Version der App.

Lizenz: AGPL-3.0-or-later. Ortsdaten: [GeoNames](https://www.geonames.org), [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Entwicklung und Tests: `dev/README.md` im Repository.
