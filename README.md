# Lernquiz Oecotrophologie

Multiple-Choice-Training nach Teilbereichen, erzeugt aus Vorlesungsmaterial. Alles andere
(offene Fragen, Rechenwege ausformulieren) wird außerhalb der App erarbeitet.

## Inhalt

| Pfad | Inhalt |
|---|---|
| `prototyp/index.html` | Die App: eine einzige Datei, läuft im Browser ohne Internet. Fragen sind eingebettet. |
| `fragen/*.json` | Die Fragen, eine Datei pro Vorlesung bzw. Material |
| `format/fragenformat.schema.json` | Technische Beschreibung des Fragenformats (Version 1) |
| `prompt/PROMPT-VORLAGE.md` | Regeln für die Fragen und Prüf-Prompt (automatisch erzeugt) |
| `quellen.json` | Welche Materialien schon verarbeitet wurden |
| `werkzeuge/pruefe_fragen.py` | Prüft alle Fragendateien |
| `werkzeuge/baue_app.py` | Prüft und bettet die Fragen in die App ein, erneuert die Prompt-Vorlage |
| `werkzeuge/einstellungen.json` | OneDrive-Ordner, Zuordnung Ordner → Teilbereich, Artefakt, ID-Kürzel |
| `.claude/skills/neue-fragen/` | Ablauf für Claude Code: `/neue-fragen` |

## Neue Fragen

**Automatisch:** In Claude Code (Sitzung mit diesem Repository und dem Microsoft-365-Connector für OneDrive) `/neue-fragen` eingeben.
Claude zeigt neues Material aus dem OneDrive-Ordner „FH“. Du wählst aus. Dann erzeugt Claude die Fragen,
prüft sie, baut die App neu und veröffentlicht sie.

**Von Hand:** In der App „Neue Fragen von Hand mit KI erzeugen“ aufklappen und den drei Schritten folgen.

## Fragenformat in Kürze

- `typ`: `single` (genau eine Option richtig) oder `multi` (mindestens eine richtig und eine falsch).
  Bewertung bei `multi`: alles oder nichts.
- Pflichtfelder jeder Frage:
  - `id`: bleibt für immer gleich, nie wiederverwenden
  - `einheit`, `frage`
  - `optionen`: 2–6, jede mit `text`, `korrekt` und `erklaerung`
  - `schwierigkeit` (1–3), `niveau` (wissen/verstehen/anwenden)
  - `quelle`: aufgedruckte Foliennummer
  - `beleg` (material/fachwissen), `status` (entwurf/geprueft/verworfen), `version`
- Die App mischt die Reihenfolge der Optionen. Optionen dürfen sich deshalb nicht aufeinander beziehen.
- Korrektur einer Frage: `version` + 1. Entfallene Fragen: `status: "verworfen"`, nicht löschen.

## Befehle

```bash
python3 werkzeuge/pruefe_fragen.py   # nur prüfen
python3 werkzeuge/baue_app.py        # prüfen, App bauen, Prompt-Vorlage erneuern
```

## Ausbaustufe auf sr-gesundheit.de (geplant)

- **Lerngruppe = Fach** (Teilbereich).
- Zugang nur auf Einladung: Du hinterlegst im Admin-Bereich die erlaubten Mailadressen (beliebige
  Adressen, keine Bindung an die offizielle FH-Adresse). Andere Adressen können sich nicht anmelden.
- Eingeladene bekommen einen Einladungslink und setzen damit ihr eigenes Passwort. Den Link kannst du
  auch selbst kopieren und weitergeben.
- Du weist jeder Adresse beliebig viele Fächer zu. Sichtbar sind nur die zugewiesenen Fächer.
- Adresse entfernen oder sperren beendet den Zugang sofort.
- Freigabe von Fragen nur durch dich (Admin).
- Meldungen der Nutzer landen in einer Liste im Admin-Bereich.
- Veröffentlichung später automatisch per GitHub Actions auf den Webspace.
