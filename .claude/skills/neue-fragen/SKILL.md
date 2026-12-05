---
name: neue-fragen
description: Holt neues Vorlesungsmaterial aus dem OneDrive-Ordner "FH", lässt den Nutzer auswählen, erzeugt daraus Multiple-Choice-Fragen für das Lernquiz, prüft sie, baut die App neu und veröffentlicht sie. Verwenden bei "/neue-fragen", "neue Fragen", "neues Material", "Quiz aktualisieren".
---

# Neue Fragen aus OneDrive-Material erzeugen

Ziel: Aus neuem Vorlesungsmaterial entstehen Multiple-Choice-Fragen im Format
`format/fragenformat.schema.json`. Danach wird die App neu gebaut und veröffentlicht. Der Nutzer klickt nur
aus, welches Material verarbeitet wird. Sprache gegenüber dem Nutzer: Deutsch, per du, kurz.

Einstellungen stehen in `werkzeuge/einstellungen.json`. Bereits verarbeitetes Material steht in `quellen.json`.
Ein Argument wie `/neue-fragen BWL` schränkt auf diesen Teilbereich ein.

## 1. Stand holen

- `git pull` auf dem aktuellen Branch.
- `werkzeuge/einstellungen.json` und `quellen.json` lesen.

## 2. Neues Material finden

- **Zugriff:** Microsoft-365-Connector (OneDrive).
  - Ordner auflisten: `read_resource` mit `file:///<drive_id>/<ordner_id>`, Unterordner ebenso.
  - Dateien suchen: `sharepoint_search`. Er liefert `lastModifiedDateTime` und `folderPath`.
- **Fehlt der Connector** oder findet sich der Ordner nicht: Das dem Nutzer sagen und nach dem richtigen
  Konto fragen. Nicht weiterraten.
- **Teilbereich:** Aus dem Ordnerpfad nach `ordner_zu_teilbereich` (längster passender Pfad gewinnt). Bei
  „nachfragen“ den Nutzer fragen.
  - Ordner in `ordner_ignorieren` überspringen.
  - Ordner in `ergaenzend` (z. B. Vorlesungstranskripte) nie als eigenes Material vorschlagen, nur als
    Ergänzung (siehe 4).
- **Hinweise:** Jeder Fachordner kann eine Datei `ilias-stand.md` haben. Ihr Abschnitt „Neu seit dem letzten
  Abgleich“ zeigt, was neu ist.
- **Ganze-Semester-Dateien:** Manche PDFs enthalten das ganze Semester (z. B. BWL-Skript, 175 Folien).
  - Das Inhaltsverzeichnis bzw. die Kapitelfolien lesen.
  - Jede Vorlesung als eigenen Eintrag anbieten.
  - Fertige Einheiten stehen in `quellen.json` unter `einheiten`.
- **Neu** ist eine Datei oder Einheit, die nicht in `quellen.json` steht.
- **Geändert** ist eine Datei, deren `lastModifiedDateTime` neuer ist als `geaendert` in `quellen.json`.
  Dann nur die betroffenen Einheiten anbieten.
- **Doppelte Dateien** mit gleichem Namen in anderen Ordnern (z. B. eigene bearbeitete Kopien): nur das
  Original im Fachordner anbieten.

## 3. Nutzer wählt aus

- Zuerst eine nummerierte Liste im Chat zeigen: Nr., Teilbereich, Datei bzw. Vorlesung, neu/geändert.
- Dann mit `AskUserQuestion` (multiSelect) auswählen lassen.
  - Bis zu 4 Fragen mit je bis zu 4 Einträgen, nach Teilbereich gruppiert.
  - Bei mehr als 16 Einträgen in Runden, die neuesten zuerst.
  - Über „Other“ kann der Nutzer auch Nummern eintippen („1–5, 9“).
- Nur Ausgewähltes weiterverarbeiten.

## 4. Fragen erzeugen (pro Vorlesung)

- **Lesen:** Folien mit `read_resource` lesen, in Abschnitten über `startPage`/`endPage`.
  - Jede Seite beginnt mit der **aufgedruckten Foliennummer**. Die kommt in `quelle`, nicht die PDF-Seite.
  - Der Connector liefert nur Text. Folien, deren Aussage in einer Grafik steckt und aus dem Text nicht
    eindeutig wird, nicht abfragen.
  - PDFs nie ins Repository legen.
- **Regeln:** Exakt die aus `prompt/PROMPT-VORLAGE.md`, Abschnitt „Prompt“. Kurz:
  - nur Multiple Choice: etwa ⅔ `single`, ⅓ `multi`
  - nur abfragen, was im Material steht
  - Rechenwege als `single`, mit typischen Rechenfehlern als falschen Optionen
  - falsche Optionen plausibel; alle Optionen gleich lang, die richtige nicht die längste
  - `single`: 1 richtige und 6 falsche Optionen, `zeigen: 4`. `multi`: 2 falsche zusätzlich und `zeigen`
    = Zahl pro Durchgang. So wechseln die falschen Antworten bei jedem Durchgang. Gibt es keine sinnvollen
    weiteren falschen Optionen: `zeigen` = Zahl der Optionen (bewusst fest).
  - jede Option mit eigener `erklaerung`
  - `status` immer `"entwurf"`, `version` 1
- **Eigene Aufzeichnungen:** Lädt der Nutzer eigene Mitschriften oder Aufarbeitungen hoch (weil die Folien nicht
  lesbar sind), bei allen Fragen daraus `beleg: "aufzeichnung"` setzen. `quelle`: z. B.
  `"Aufzeichnung V2, Abschnitt „Merkmale wissenschaftlichen Arbeitens“"`. Nur Fachinhalte abfragen, keine
  persönlichen Beispiele. Offensichtliche Fehler in der Aufzeichnung nicht übernehmen, sondern dem Nutzer melden.
  Die Dateien nie ins Repository legen.
- **Ergänzungen:**
  - Gibt es zum Fach einen Fragenkatalog, ihn heranziehen (Regel 8 der Vorlage). Gibt es dazu
    `kataloge/<kuerzel>.json`, bei jeder Frage die abgedeckten Nummern in `katalog` eintragen
    (siehe `/lernkatalog`).
  - Transkripte der Vorlesung dürfen Schwerpunkte zeigen. Sie haben Hörfehler: Fakten und Zahlen immer von
    der Folie.
- **Anzahl:** `fragen_pro_vorlesung` als Richtwert. Bei kurzen Foliensätzen weniger, bei sehr langen mehr.
- **Einheit:** Nummer und Thema der Vorlesung, z. B. `"V03 Forschung und Entwicklung"`.
- **ID-Präfix:** `kuerzel[Teilbereich]` + `-` + Kurzform der Einheit, z. B. `bwl-v03`. IDs fortlaufend:
  `bwl-v03-001`. **Vorhandene IDs nie wiederverwenden** (vorher in `fragen/` nachsehen).
- **Datei:** `fragen/<kuerzel>_<einheit-kurz>.json`, z. B. `fragen/bwl_v03.json`.
- **Geändertes Material:** die bestehende Datei überarbeiten.
  - Unveränderte Fragen behalten ihre ID und Version.
  - Inhaltlich geänderte Fragen: `version` + 1, `status` zurück auf `"entwurf"`.
  - Entfallene Fragen: `status` `"verworfen"`, nicht löschen.

## 5. Selbst prüfen

- Jede Frage noch einmal gegen die Folie prüfen, die in `quelle` steht. Dafür den Prüf-Prompt aus
  `prompt/PROMPT-VORLAGE.md` nehmen. Fehler sofort korrigieren.
- `python3 werkzeuge/pruefe_fragen.py` ausführen und Fehler beheben. Warnungen zur Länge der richtigen
  Option ernst nehmen und die Optionen angleichen. Die Warnung „kein \"zeigen\"“ heißt: falsche Optionen
  fehlen.

## 6. App bauen und veröffentlichen

- `python3 werkzeuge/baue_app.py`. Das bettet alle Fragen in `prototyp/index.html` ein, schreibt
  `web/daten/fragen.json.php` für die Webversion und erneuert die Prompt-Vorlage.
- `quellen.json` ergänzen: Datei (Pfad ab `FH/`), `onedrive_id`, `geaendert`, Teilbereich, verarbeitete
  `einheiten` (mit Folienbereich, Fragendatei, ID-Präfix), Datum.
- Commit mit einer Nachricht wie `Neue Fragen: BWL V03, V04 (24 Fragen)`. Push auf den aktuellen Branch.
  - Ist das nicht `main`: einen Pull Request nach `main` anlegen.
  - Hat der Nutzer zugestimmt, ihn direkt zusammenführen.
  - Der Push auf `main` lädt die Webversion automatisch auf den Webspace (GitHub Actions, falls die
    FTP-Zugangsdaten als Secrets hinterlegt sind).
- Artefakt aktualisieren:
  1. `get_artifact` mit `artefakt_slug` aufrufen, um die aktuelle Version zu holen.
  2. `publish_files` mit `slug`, `base_version` und `prototyp/index.html` als `index.html`.
  3. Ist das Artefakt geteilt, `shared_live` mit dem Wert aus `get_artifact` mitgeben.

## 7. Rückmeldung an den Nutzer

Kurz auf Deutsch:

- je Vorlesung: Anzahl der Fragen
- Fragen mit `beleg: "fachwissen"`, die besonders geprüft werden sollten
- übersprungene Grafik-Folien, falls wichtig
- der Link zur App

Alle neuen Fragen sind Entwürfe, bis der Nutzer sie im Admin-Bereich der Webversion (Fragen prüfen) freigibt.

## Grenzen

- Nie bei ILIAS oder anderen Diensten anmelden und nie nach Passwörtern fragen.
- In OneDrive und Google Drive **nur lesen**. Nichts hochladen, umbenennen, verschieben oder löschen.
- Material (PDFs, Transkripte) nie ins Repository einchecken, nur die erzeugten Fragen.
