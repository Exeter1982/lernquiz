---
name: neue-fragen
description: Holt neues Vorlesungsmaterial aus dem Google-Drive-Ordner "FH", lässt den Nutzer auswählen, erzeugt daraus Multiple-Choice-Fragen für das Lernquiz, prüft sie, baut die App neu und veröffentlicht sie. Verwenden bei "/neue-fragen", "neue Fragen", "neues Material", "Quiz aktualisieren".
---

# Neue Fragen aus Drive-Material erzeugen

Ziel: Aus neuem Vorlesungsmaterial entstehen geprüfte Multiple-Choice-Fragen im Format
`format/fragenformat.schema.json`, die App wird neu gebaut und veröffentlicht. Der Nutzer klickt nur aus,
welches Material verarbeitet wird. Sprache gegenüber dem Nutzer: Deutsch, per du, kurz.

Einstellungen stehen in `werkzeuge/einstellungen.json`. Bereits verarbeitetes Material steht in `quellen.json`.

## 1. Stand holen

- `git pull` auf dem aktuellen Branch.
- `werkzeuge/einstellungen.json` und `quellen.json` lesen.

## 2. Neues Material finden

- Google-Drive-Connector: Ordner `drive_ordner_id` (falls `null`: Ordner mit dem Namen `drive_ordner_name`
  suchen; die gefundene ID in `einstellungen.json` eintragen). Alle PDFs darin und in Unterordnern auflisten.
- Die Tabelle `materialuebersicht_id` lesen (nur lesen, nie ändern). Sie ordnet Dateien einem Fach zu und
  enthält eine Spalte „Relevanz“. Dateien mit Relevanz „niedrig“ nicht vorschlagen, außer der Nutzer will es.
- **Neu** ist eine Datei, deren Drive-ID nicht in `quellen.json` steht. **Geändert** ist eine Datei, deren
  Änderungsdatum neuer ist als `drive_geaendert` in `quellen.json`.
- Findet sich der Ordner nicht: dem Nutzer sagen, dass der Ordner „FH“ im verbundenen Google-Konto nicht
  sichtbar ist, und fragen, in welchem Konto er liegt. Nicht weiterraten.

## 3. Nutzer wählt aus

- Zuerst eine nummerierte Liste im Chat zeigen: Nr., Fach, Datei, neu/geändert, Relevanz.
- Dann mit `AskUserQuestion` (multiSelect) auswählen lassen: bis zu 4 Fragen mit je bis zu 4 Dateien,
  nach Fach gruppiert. Bei mehr als 16 Dateien in Runden, wichtige (Relevanz „hoch“) zuerst. Über „Other“
  kann der Nutzer auch Nummern eintippen („1–5, 9“).
- Nur ausgewählte Dateien weiterverarbeiten.

## 4. Fragen erzeugen (pro Datei)

- PDF mit dem Drive-Connector herunterladen, in einen eigenen leeren Ordner im Scratchpad (nicht ins Repo).
- Folien mit dem Read-Tool seitenweise ansehen (`pages`, höchstens 20 Seiten je Aufruf), damit auch
  Grafiken, Tabellen und Formeln erfasst werden. Die aufgedruckte Foliennummer notieren.
- **Regeln: exakt die aus `prompt/PROMPT-VORLAGE.md`, Abschnitt „Prompt“.** Kurz:
  - nur Multiple Choice: etwa ⅔ `single`, ⅓ `multi`
  - nur abfragen, was im Material steht; `quelle` = aufgedruckte Foliennummer
  - Rechenwege als `single` mit typischen Rechenfehlern als falschen Optionen
  - falsche Optionen plausibel, alle Optionen gleich lang; richtige nicht die längste
  - jede Option mit eigener `erklaerung`
  - `status` immer `"entwurf"`, `version` 1
- Anzahl: `fragen_pro_vorlesung` (Richtwert), bei kurzen Foliensätzen weniger, bei sehr langen mehr.
- Einheit: Nummer und Thema der Vorlesung, z. B. `"V03 Forschung und Entwicklung"`.
- ID-Präfix: `kuerzel[Fach]` + `-` + Kurzform der Einheit, z. B. `bwl-v03`. IDs fortlaufend `bwl-v03-001`.
  **Vorhandene IDs nie wiederverwenden** (vorher in `fragen/` nachsehen).
- Datei: `fragen/<kuerzel>_<einheit-kurz>.json`, z. B. `fragen/bwl_v03.json`.
  - Bei geändertem Material: die bestehende Datei überarbeiten.
  - Unveränderte Fragen behalten ihre ID und Version.
  - Inhaltlich geänderte Fragen: `version` + 1, `status` zurück auf `"entwurf"`.
  - Entfallene Fragen: `status` `"verworfen"` (nicht löschen).
- Gibt es zum Fach einen Fragenkatalog im Drive, ihn mit heranziehen (Regel 8 der Vorlage).

## 5. Selbst prüfen

- Jede Frage noch einmal gegen die Folie prüfen, die in `quelle` steht: Prüf-Prompt aus
  `prompt/PROMPT-VORLAGE.md`. Fehler sofort korrigieren.
- `python3 werkzeuge/pruefe_fragen.py` ausführen. Fehler beheben. Warnungen zur Länge der richtigen
  Option ernst nehmen und die Optionen angleichen.

## 6. App bauen und veröffentlichen

- `python3 werkzeuge/baue_app.py` (bettet alle Fragen in `prototyp/index.html` ein, erneuert die Prompt-Vorlage).
- `quellen.json` ergänzen: für jede verarbeitete Datei Name, `drive_id`, `drive_geaendert`, Fach,
  Fragendatei, ID-Präfixe, Datum.
- Commit mit einer Nachricht wie `Neue Fragen: BWL V03, V04 (24 Fragen)` und Push auf den aktuellen Branch.
- Artefakt aktualisieren: `get_artifact` mit `artefakt_slug` für die aktuelle Version, dann `publish_files`
  mit `slug`, `base_version` und der Datei `prototyp/index.html` als `index.html`. Ist das Artefakt
  geteilt, `shared_live` mit dem Wert aus `get_artifact` mitgeben.

## 7. Rückmeldung an den Nutzer

Kurz auf Deutsch:

- je Datei: Anzahl der Fragen und Einheit
- Fragen mit `beleg: "fachwissen"`, die besonders geprüft werden sollten
- Warnungen der Prüfung
- der Link zur App

Alle neuen Fragen sind Entwürfe, bis der Nutzer sie freigibt.

## Grenzen

- Nie bei ILIAS oder anderen Diensten anmelden und nie nach Passwörtern fragen.
- Die Tabelle „Materialübersicht“ und andere Drive-Dateien nur lesen.
- Material (PDFs) nie ins Repository einchecken, nur die erzeugten Fragen.
