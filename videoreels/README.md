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

* Welche Formate laufen, entscheidet der Browser (MP4/H.264 und WebM überall;
  `.mov`/HEVC je nach Browser). Nicht abspielbare Videos zeigen einen Hinweis und
  können einfach weggewischt werden.
* Browser erlauben Autoplay mit Ton erst nach einer Interaktion. Falls blockiert,
  startet das Video stumm und der erste Tipp/Tastendruck schaltet den Ton ein.
* Neue Videos erscheinen, sobald Nextcloud sie im Datei-Cache hat (bei Upload über
  Nextcloud sofort, bei direkt ins Dateisystem kopierten Dateien nach `occ files:scan`).
