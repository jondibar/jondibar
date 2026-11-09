# Video Reels für Nextcloud

Spielt alle Videos aus einem gewählten Ordner (inkl. Unterordner) als vertikalen
Vollbild-Feed ab – wie Reels/Shorts.

## Bedienung

| Aktion | Touch / Maus | Tastatur |
|---|---|---|
| Nächstes Video | nach oben wischen, Mausrad runter | `↓`, `PageDown`, `J` |
| Vorheriges Video | nach unten wischen, Mausrad hoch | `↑`, `PageUp`, `K` |
| Pause / Weiter | Tippen | `Leertaste`, `Enter` |
| 5 s vor / zurück | Fortschrittsbalken anklicken | `→` / `←` |
| Ton an/aus | Lautsprecher-Button | `M` |
| Zufallswiedergabe | Shuffle-Button | `S` |
| Vollbild | Vollbild-Button | `F` |
| HD ↔ SD (mobile Daten) | HD/SD-Button | `Q` |

Der Ordner wird pro Nutzer über den Ordner-Button oben rechts festgelegt.
Am Ende der Liste geht es nahtlos wieder von vorne los.

## Warum es schnell ist

* Es liegen immer 4 `<video>`-Elemente bereit (vorheriges, aktuelles, die nächsten zwei);
  die Nachbarn werden mit `preload="auto"` vorgepuffert.
* Beim Wechsel wird `play()` sofort aufgerufen, die Wisch-Animation läuft parallel.
* Videos werden direkt per WebDAV (`/remote.php/dav/files/…`) mit HTTP-Range-Requests gestreamt –
  kein Kopieren, Spulen funktioniert sofort.
* Die Videoliste kommt aus dem Datei-Cache (`searchByMime`), wird zusätzlich im Browser
  zwischengespeichert und beim Öffnen sofort angezeigt, während im Hintergrund aktualisiert wird.
* Shuffle/Listen-Aktualisierung lädt das gerade laufende Video nie neu.

## SD-Modus für mobile Daten

Handyvideos haben oft 15–40 Mbit/s – mehr, als ein Heim-Upload unterwegs liefern kann.
Die App erzeugt deshalb im Hintergrund kleine Versionen (max. 720p, H.264, ~1–2 Mbit/s,
`faststart`) und legt sie im App-Datenordner ab (nicht in deinen Dateien, ca. 5–15 % der Originalgrösse).
Mit dem **HD/SD**-Button oben rechts wählst du, welche Version abgespielt wird.
Videos ohne fertige SD-Version laufen im SD-Modus in Originalqualität. Videos, die schon
klein genug sind (H.264, ≤ 720p, ≤ 2,5 Mbit/s), werden nicht kopiert.

Zusätzlich lädt die App auf langsamen Verbindungen immer zuerst das aktuelle Video und
erst danach die Nachbarn.

### Voraussetzungen (Docker)

1. **ffmpeg im Nextcloud-Container** – prüfen:
   ```bash
   docker exec "$NC" sh -c 'command -v ffmpeg'
   ```
   Nextcloud AIO bringt ffmpeg mit. Beim offiziellen `nextcloud`-Image fehlt es meist; dann ein
   eigenes Image bauen:
   ```dockerfile
   FROM nextcloud:34-apache
   RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg \
       && rm -rf /var/lib/apt/lists/*
   ```
   (bei `*-fpm-alpine`: `RUN apk add --no-cache ffmpeg`). Anderer Pfad:
   `occ config:app:set videoreels ffmpeg_path --value=/pfad/zu/ffmpeg`

2. **System-Cron** für Nextcloud-Hintergrundjobs (AIO: automatisch; offizielles Image:
   `cron`-Container bzw. „Cron“ unter *Verwaltung → Grundeinstellungen*). Der Job läuft alle
   10 Minuten für max. 8 Minuten und arbeitet neue Videos nach und nach ab.

3. **Erstes Umwandeln sofort starten** (empfohlen, kann bei vielen Videos lange dauern):
   ```bash
   docker exec -it -u www-data "$NC" php occ videoreels:transcode
   ```
   Optionen: `--user=NAME`, `--minutes=30`. Abbrechen und erneut starten ist jederzeit möglich.

## Installation

Kein Build-Schritt nötig.

```bash
# auf dem Nextcloud-Server
cp -r videoreels /var/www/nextcloud/custom_apps/
chown -R www-data:www-data /var/www/nextcloud/custom_apps/videoreels
sudo -u www-data php /var/www/nextcloud/occ app:enable videoreels
```

Danach erscheint **Reels** in der App-Navigation.

Voraussetzungen: Nextcloud 32–34, PHP ≥ 8.2.

## Hinweise

* **Apple Live Photos** werden nicht angezeigt. Ihr Videoteil (`IMG_1234.MOV`) wird erkannt
  über die Live-Photo-Verknüpfung von Nextcloud oder ein gleichnamiges Foto
  (`.HEIC`/`.JPG`) im selben Ordner.

* Welche Formate laufen, entscheidet der Browser (MP4/H.264 und WebM überall;
  `.mov`/HEVC je nach Browser). Nicht abspielbare Videos zeigen einen Hinweis und
  können einfach weggewischt werden.
* Browser erlauben Autoplay mit Ton erst nach einer Interaktion. Falls blockiert,
  startet das Video stumm und der erste Tipp/Tastendruck schaltet den Ton ein.
* Nach einem Update der App einmal `occ upgrade` ausführen, damit Hintergrundjob und
  `occ`-Befehl registriert werden.
* Neue Videos erscheinen, sobald Nextcloud sie im Datei-Cache hat (bei Upload über
  Nextcloud sofort, bei direkt ins Dateisystem kopierten Dateien nach `occ files:scan`).
