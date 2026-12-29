# Fotobuch – App für Nextcloud 34

Bauauftrag für Claude Code. Stand: 28.12.2026.

## Ziel

Der User wählt einen Nextcloud-Ordner, und die App zeigt die Fotos darin als Fotobuch zum Durchblättern, mit Sortierung und Filtern. Sie läuft im Browser am PC und am Handy, für alle User des Servers.

Ein Buch ist nur eine gespeicherte Ansicht: Ordner + Filter + Sortierung + Dichte. Neue Fotos im Ordner erscheinen beim nächsten Öffnen von selbst.

## Feste Regeln

1. **User-Dateien nur lesen.** Die App erstellt, ändert, verschiebt oder löscht nie eine Datei. Ein Buch löschen entfernt nur den Datenbankeintrag.
2. **Zugriff immer über den angemeldeten User.** Ordner nur über dessen User-Ordner auflösen. Jede Buch-Abfrage prüft `user_id`. Fremde Bücher geben 404.
3. **Nie auf dem produktiven Server entwickeln.** Alles läuft in einer lokalen Test-Nextcloud mit Beispielfotos.
4. **Keine Originale im Browser laden**, nur Vorschaubilder. Viele Browser zeigen HEIC nicht an.
5. **Nichts von externen Servern laden** (kein CDN, keine Webfonts).
6. **Nur öffentliche Schnittstellen** (`OCP\…`) verwenden, keine internen (`OC\…`).

## Zielumgebung

- Nextcloud 34.0.5, offizielles Apache-Image mit zusätzlichem ffmpeg, Docker auf ARM64
- MariaDB 10.11, Redis, eigener Cron-Container
- PHP: Nextcloud 34 unterstützt 8.2 bis 8.5. Die Version im Container ist noch nicht bekannt, deshalb Code ab 8.2 lauffähig halten.
- Oberfläche auf Deutsch, Texte über die Nextcloud-Übersetzung (`l10n`)

## Umfang von Version 1

**Regal (Startseite)**
- Alle eigenen Bücher mit Titelbild und Titel
- Neu, öffnen, bearbeiten, löschen (mit Rückfrage)

**Buch einrichten**
- Ordner über den Nextcloud-Dialog wählen
- Schalter «Unterordner einschliessen», Standard: an (vom User am 28.12.2026 so festgelegt)
- Titel, Vorschlag ist der Ordnername
- Sortierung, Filter, Dichte
- Titelbild, Standard ist das erste Foto
- Anzeige «X Fotos, Y Seiten» vor dem Speichern

**Sortieren** (jeweils auf- oder absteigend)
- Aufnahmedatum (Standard: älteste zuerst), Dateiname, Dateidatum
- Bei Gleichstand nach Dateiname, dann `fileId`, damit die Reihenfolge stabil bleibt

**Filtern** (kombinierbar, alle Bedingungen müssen zutreffen)
- Zeitraum von/bis, nach Aufnahmedatum
- Nur Favoriten
- Nextcloud-Tags (mehrere Tags: einer davon genügt)
- Hoch- oder Querformat (quadratisch zählt als Querformat)

**Buchansicht**
- PC: Doppelseite. Handy im Hochformat: Einzelseite.
- Blättern per Klick, Maus, Pfeiltasten und Wischen
- Foto antippen öffnet die Grossansicht, dazu Vollbild für das Buch
- Kapitelseite pro Monat, nur bei Sortierung nach Aufnahmedatum
- Beim Drehen des Handys beim gleichen Foto bleiben

**Seitenaufteilung**
- Dichte: luftig (1 Foto pro Seite), gemischt (1 bis 3), dicht (bis 4)
- Querformat bekommt die volle Seitenbreite, zwei Hochformate stehen nebeneinander
- Fotos nie beschneiden, sondern mit Rand einpassen
- Gleiche Eingabe ergibt immer das gleiche Buch, kein Zufall (Ausnahme: «Zufällige Auswahl», siehe unten)

**Nicht in Version 1:** Teilen, Videos, PDF-Export, Bildunterschriften, Fotos von Hand anordnen, Ortsfilter (seit 1.2 dabei, siehe unten), Kamerafilter, eigene Handy-App.

## Technik

| Teil | Wahl |
| --- | --- |
| App-ID / Namespace | `fotobuch` / `OCA\Fotobuch` |
| `info.xml` | Nextcloud `min-version="34" max-version="34"` |
| Oberfläche | Vue 3, `@nextcloud/vue` 9.x, `@nextcloud/dialogs`, `@nextcloud/router`, `@nextcloud/axios` |
| Build | Vite mit `@nextcloud/vite-config`, Node 22 oder 24 |
| Blättern | `page-flip` 2.0.7 (StPageFlip, MIT) |
| Lizenz der App | AGPL-3.0-or-later, passend zu den Nextcloud-Bibliotheken |

### Datenbank

Eine Tabelle `fotobuch_books`, angelegt per Migration:

| Spalte | Inhalt |
| --- | --- |
| `id` | Primärschlüssel |
| `user_id` | Besitzer, mit Index |
| `title` | Titel |
| `folder_id` | `fileId` des Ordners, damit Umbenennen nichts kaputt macht |
| `cover_file_id` | Titelbild, darf leer sein |
| `settings` | JSON: `recursive`, `sort`, `direction`, `density`, `filters` |
| `created_at`, `updated_at` | Zeitstempel |

`settings` beim Speichern auf dem Server prüfen, unbekannte Werte ablehnen. Wird ein User gelöscht, auch seine Bücher löschen.

### Schnittstellen

| Aufruf | Zweck |
| --- | --- |
| `GET /api/books` | Eigene Bücher |
| `POST /api/books` | Anlegen |
| `GET`, `PUT`, `DELETE /api/books/{id}` | Lesen, ändern, löschen |
| `GET /api/books/{id}/photos` | Gefilterte, sortierte Fotoliste |
| `POST /api/preview-list` | Gleiche Liste für ungespeicherte Einstellungen |
| `POST /api/places` | Orte eines Ordners mit Anzahl Fotos (seit 1.2) |

Pro Foto liefert die Liste `fileId`, `name`, `takenAt`, `width`, `height`. `takenAt` ist die Ortszeit der Aufnahme ohne Zeitzone (`2026-07-31T23:30:00`) und wird nirgends umgerechnet. Filtern und Sortieren macht der Server, die Aufteilung auf Seiten der Browser.

### Fotos finden

- Ordner: `IRootFolder::getUserFolder($uid)->getFirstNodeById($folderId)`, danach prüfen, dass es ein lesbarer `Folder` ist
- Ohne Unterordner `getDirectoryListing()`, mit Unterordnern `searchByMime('image')`
- Metadaten gesammelt holen: `IFilesMetadataManager::getMetadataForFiles()`, nicht pro Datei einzeln
- Favoriten: `ITagManager`. Tags: `ISystemTagObjectMapper` und `ISystemTagManager`

### Metadaten

Die Werte schreibt die mitgelieferte App «Photos». Sie muss aktiv sein.

| Schlüssel | Inhalt |
| --- | --- |
| `photos-original_date_time` | Zeitstempel. Photos nimmt EXIF, sonst den Dateinamen, sonst das Dateidatum |
| `photos-size` | `width` und `height`, EXIF-Drehung ist schon eingerechnet |

Fallen:

- **Die Werte können fehlen**, zum Beispiel bei älteren Dateien. Dann das Dateidatum nehmen und die Datei trotzdem anzeigen.
- **HEIC besonders prüfen.** Photos ermittelt die Grösse mit PHP-Bordmitteln, die HEIC je nach PHP-Version nicht lesen. Fehlt `photos-size`, die Masse aus dem Vorschaubild nehmen und zwischenspeichern.
- **Aufnahmedatum bei HEIC** mit echten iPhone-Dateien vergleichen. Ist es nur das Dateidatum, EXIF ersatzweise mit Imagick lesen.
- **Zeitzone:** Hat das Foto keine Zeitzone im EXIF, wird die Ortszeit in der PHP-Zeitzone gelesen. Fotos kurz vor und nach Monatswechsel testen, sonst landen sie im falschen Kapitel.

### Vorschaubilder

- Adresse über `generateUrl('/core/preview')` mit `fileId`, `x`, `y`, `a=1` (Seitenverhältnis behalten) und `forceIcon=0` (sonst kommt bei Fehlern ein Dateisymbol statt einer Fehlermeldung)
- Buchseite: etwa 1024 px. Grossansicht: etwa 2048 px. Regal: etwa 512 px.
- Nur die sichtbaren Seiten und je zwei Doppelseiten davor und danach laden
- HEIC-Vorschau ist in Nextcloud ab Werk aus. `OC\Preview\HEIC` muss in `enabledPreviewProviders` stehen und Imagick muss HEIC können. In der Testumgebung so einrichten, in der `README.md` als Voraussetzung nennen.
- Schlägt eine Vorschau fehl: Platzhalter mit Dateiname, das Buch läuft weiter

### Blättern

- `page-flip` verändert das HTML selbst und verträgt sich nicht mit Vue, wenn beide die gleichen Elemente steuern. Deshalb in **eine** Komponente `FlipBook.vue` kapseln, die Seiten einmal übergibt und beim Schliessen `destroy()` aufruft.
- Die Bibliothek wird kaum noch weiterentwickelt. Der übrige Code darf sie nicht direkt kennen, damit man sie austauschen kann.
- Ist im System «Bewegung reduzieren» eingestellt, ohne Animation blättern.
- Seitenaufteilung als reine Funktion in `src/layout/paginate.ts`, ohne Vue und ohne Netzwerk, damit sie gut testbar ist.

## Testumgebung

`docker-compose.yml` im Repo mit `nextcloud:34-apache` und `mariadb:10.11`, das Repo eingebunden als `custom_apps/fotobuch`. Zugangsdaten nur für den Test.

Benötigte Beispielfotos: JPEG hoch und quer, JPEG mit EXIF-Drehung, PNG ohne EXIF, echte HEIC-Dateien vom iPhone, eine defekte Bilddatei, ein Unterordner. Dazu ein Skript, das einen Ordner mit 2000 Testbildern erzeugt.

Echte HEIC-Dateien beim User anfragen. Gibt es noch keine, das als offen melden und nicht als getestet ausgeben.

## Etappen

Nach jeder Etappe anhalten, das Ergebnis zeigen und auf Freigabe warten.

1. **Prototyp:** Testumgebung läuft, die App erscheint im Menü, ein fest eingestellter Ordner lässt sich durchblättern.
   *Fertig, wenn* Blättern am PC und an einem echten Handy flüssig ist. Ist es das am Handy nicht, vor dem Weiterbauen eine Alternative vorschlagen.
2. **Fotoliste:** Datenbank, Schnittstellen, Sortieren, Filtern.
   *Fertig, wenn* PHPUnit-Tests jede Sortierung, jeden Filter und die Zugriffsregeln abdecken. User B darf weder Bücher noch Fotos von User A erreichen.
3. **Oberfläche:** Regal, Einrichten, Seitenaufteilung, Kapitelseiten, Grossansicht.
   *Fertig, wenn* der ganze Ablauf vom Ordner bis zum gespeicherten Buch am PC und Handy geht und `paginate.ts` getestet ist.
4. **Härten:** Leerer Ordner, gelöschter Ordner, entzogene Freigabe, defekte Bilder, 2000 Fotos.
   *Fertig, wenn* jeder Fall eine verständliche Meldung zeigt und das Buch mit 2000 Fotos nur die nötigen Vorschaubilder lädt.
5. **Paket:** Fertiges Archiv `fotobuch.tar.gz` ohne `node_modules`, Tests und Quellkarten, dazu eine kurze `README.md`.

## Installation auf dem Server

Das macht der User selbst, per SSH. Claude Code liefert nur Archiv und Anleitung.

1. Backup von `docker` und `nextcloudData` machen.
2. Prüfen, wo der App-Ordner des Containers auf dem Server liegt:
   ```bash
   docker inspect nextcloud-app-1 --format '{{json .Mounts}}'
   ```
3. Archiv dort nach `custom_apps/fotobuch` entpacken, Besitzer auf `www-data` des Containers setzen.
4. Aktivieren:
   ```bash
   docker exec -u www-data nextcloud-app-1 php occ app:enable fotobuch
   ```
5. Bei Problemen wieder abschalten, die Bücher bleiben erhalten:
   ```bash
   docker exec -u www-data nextcloud-app-1 php occ app:disable fotobuch
   ```

Fehlen bei älteren Fotos die Aufnahmedaten, lassen sie sich pro User nachtragen. Das kann bei vielen Fotos lange dauern:

```bash
docker exec -u www-data nextcloud-app-1 php occ files:scan <user> --generate-metadata
```

## Später beachten

Nextcloud 35 verlangt mindestens PHP 8.3 und eine angehobene `max-version` in `info.xml`. Vor dem Update des Servers die App dort zuerst testen.

## Nachschlagen

- Änderungen in Nextcloud 34: https://docs.nextcloud.com/server/stable/developer_manual/release_notes/previous/upgrade_to_34.html
- Metadaten: https://docs.nextcloud.com/server/stable/developer_manual/digging_deeper/files-metadata.html
- StPageFlip: https://github.com/Nodlik/StPageFlip

Bei Unsicherheit über eine Schnittstelle in der Doku oder im Paket `nextcloud/ocp` nachsehen, nicht raten.

## Erkenntnisse aus Etappe 1

Geprüft mit `nextcloud:34-apache` (34.0.7, PHP 8.5, x86_64):

- Imagick im offiziellen Image liest HEIC, die Vorschau funktioniert, sobald der Provider aktiv ist. `photos-size` war für HEIC vorhanden.
- **`photos-original_date_time` ist bei HEIC nur das Dateidatum**, obwohl das EXIF ein Aufnahmedatum enthält: Photos liest EXIF nur aus JPEG, TIFF und WebP. Seit Etappe 2 liest `PhotoMetadataService` das selbst. Bisher nur mit einer künstlichen HEIC-Datei geprüft, echte iPhone-Fotos fehlen noch.
- `files:scan --generate-metadata` stoppt beim ersten defekten Bild, siehe `README.md`.
- `page-flip` hat mehrere Mängel, die `src/flip/pageFlipEngine.ts` umgeht. Sie stehen dort im Kopfkommentar.

## Erkenntnisse aus Etappe 2

- **`photos-size` ist bei HEIC im Hochformat vertauscht**, die Drehung fehlt. `PhotoMetadataService` liest HEIC deshalb immer selbst mit Imagick, ebenso Dateien ohne Metadaten. Das Ergebnis liegt als `fotobuch-image` in der Metadatentabelle von Nextcloud. Das ersetzt den Umweg über die Masse des Vorschaubilds.
- Die Monatsgrenze ist damit unabhängig von der Zeitzone. Für Kapitel in Etappe 3 einfach die ersten 7 Zeichen von `takenAt` nehmen.
- Bei Dateien aus `searchByMime()` ist `getInternalPath()` relativ zum durchsuchten Ordner. Den richtigen Pfad liefert der Mount Point.
- Fehler der Schnittstelle: 400 `{error: "invalid", field}`, 404 `{error: "book"}` oder `{error: "folder"}`. `PUT` ersetzt alle Werte des Buchs.
- Werte: `sort` ist `takenAt`, `name` oder `modified`, `density` ist `airy`, `mixed` oder `dense`.

## Erkenntnisse aus Etappe 3

- Neue Schnittstelle `GET /api/books/{id}/summary`: Titelbild, Anzahl Fotos und Ordnerpfad. Getrennt von der Bücherliste, weil sie alle Fotos des Ordners durchsehen muss. Das Regal fragt ein Buch nach dem anderen ab.
- Die Ansicht steht im Hash der Adresse (`#book/3`, `#edit/3`, `#new`), damit die Zurück-Taste am Handy geht. Kein Router nötig.
- Innerhalb von Nextcloud schliesst Escape ein `<dialog>` nicht von selbst, `PhotoViewer.vue` macht es selbst.
- Vollbild: Das Buch legt sich immer per CSS über die Seite, echtes Vollbild kommt dazu, wo der Browser es kann. Safari auf dem iPhone kann es nicht, dort ist die Lösung noch ungeprüft.
- Antippen läuft im Blätter-Adapter über `click`. Nach dem Ziehen meldet der Browser auch einen `click`, der wird verworfen.

## Erkenntnisse aus Etappe 4

- Geprüft mit `tests/e2e/hardening.cjs`, alle Fälle aus der Etappe samt Freigabe, die bei offenem Buch endet.
- 2000 Fotos: Beim Öffnen lädt das Buch 6 Vorschaubilder. Seiten, die bei gedrückter Taste nur vorbeiziehen, laden nichts (`PASSING_MS` in `FlipBook.vue`).
- Ein gewähltes Titelbild, das es nicht mehr gibt, meldet die Schnittstelle als `null`. Dann gilt überall das erste Foto. In der Datenbank bleibt der alte Wert bis zum nächsten Speichern.
- Die Titelbildauswahl lädt bei 2000 Fotos gut 200 kleine Vorschaubilder auf einmal, so weit lädt Chrome voraus.

## Erkenntnisse aus Etappe 5

- **Immer mit der Version des Servers testen.** `getMetadataForNode()` gibt es erst seit 34.0.6, auf 34.0.5 stürzte die App damit bei HEIC ab. `getMetadata()` geht in beiden, ist aber für Nextcloud 36 abgekündigt. Die Testumgebung steht darum fest auf 34.0.5.
- Geprüft mit `nextcloud:34.0.5-apache`, MariaDB 10.11 und Redis, auf x86_64: Installation, Update und Abschalten mit den Befehlen aus `README.md`, dazu beide Browser-Tests gegen das Paket. PHPUnit läuft auch auf 34.0.7.
- Nicht geprüft: ARM64, echte iPhone-Fotos, Safari, die ganze App auf einem echten Handy.

## Zufällige Auswahl (Version 1.1)

Vom User nach Version 1 gewünscht und so festgelegt:

- Einstellung `sample`: `null` für alle Fotos oder `{count, seed}`. Bücher aus 1.0 haben den Schlüssel nicht, das zählt als `null`.
- **Bleibt gleich**, bis der User neu mischt. Dann ändert sich nur `seed`. Ein neues Foto im Ordner ersetzt höchstens ein anderes, weil jedes Foto sein Los aus einem eigenen Hash zieht.
- **Über die Tage verteilt:** erst ein Foto von jedem Tag, dann ein zweites und so weiter.
- **Keine Doppelten:** Von Fotos, die höchstens 10 Sekunden aufeinander folgen, kommt nur eines ins Buch. Das gilt nur mit Aufnahmezeit im EXIF. Ohne sie wäre es das Dateidatum, und kopierte Ordner würden auf ein Bild schrumpfen. Dort fallen nur Kopien mit gleicher Dateigrösse und gleichen Massen weg.
- Die Auswahl macht `PhotoSampler.php` nach dem Filtern und vor dem Sortieren.
- Nach einem Update muss der Container neu starten, sonst mischt der OPcache alte und neue PHP-Dateien. Steht in `README.md`.

## Ortsfilter (Version 1.2)

Vom User gewünscht und so festgelegt:

- **Auswahl:** Liste mit Ländern und Orten, die im Ordner vorkommen, mit Anzahl Fotos. Mehrere sind wählbar, eines davon genügt. Gespeichert als `filters.countries` (ISO-Codes) und `filters.places` (Nummern von GeoNames), nie als Name, weil der von der Sprache abhängt.
- **Ohne GPS-Daten** gilt der Ort des zeitlich nächsten Fotos vom selben Tag. Gesucht wird im ganzen Ordner, damit andere Filter das Ergebnis nicht ändern. Gibt es an dem Tag keines, fällt das Foto bei aktivem Ortsfilter weg.
- **Keine Anfrage ins Internet:** `PlaceService.php` sucht in `places/` (GeoNames, Orte ab etwa 1000 Einwohnern, CC BY 4.0). Neu erzeugen mit `dev/make-places.mjs`. Die Orte der Fotos-App nutzen wir nicht: Sie fehlen bei HEIC, haben kein Land und entstehen erst im Hintergrund.
- Gemessen wird ab dem geschätzten Ortsrand (Radius aus der Einwohnerzahl), sonst gewinnen Vororte gegen die Stadt. Weiter als 100 km weg gibt es keinen Ort. Nahe an einer Landesgrenze kann das Land falsch sein.
- GPS kommt aus `photos-gps`, bei HEIC und fehlenden Metadaten aus der Datei. `OWN_VERSION` erhöhen, wenn mehr gelesen wird: Dann liest die App diese Dateien einmal neu.
