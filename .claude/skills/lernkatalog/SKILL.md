---
name: lernkatalog
description: Holt den Lern- bzw. Fragenkatalog eines Fachs aus OneDrive, legt ihn als Nummernliste in kataloge/ an, ordnet die vorhandenen Fragen den Katalognummern zu und schließt Lücken mit neuen Fragen aus den Folien. Danach zeigt die App den Filter „Nur Fragen aus dem Lernkatalog“. Verwenden bei "/lernkatalog", "Lernkatalog", "Fragenkatalog einbauen", "Katalogfragen".
---

# Lernkatalog eines Fachs in die App bringen

Viele Fächer haben einen Lern- oder Fragenkatalog: eine nummerierte Liste offener Fragen, die für die
Klausur zählen. Die App lernt nur Multiple Choice. Deshalb kommt der Katalog nicht wörtlich in die App,
sondern als **Nummernliste mit eigenen Kurztiteln**. Jede Quizfrage nennt im Feld `katalog` die Nummern,
die sie abdeckt. Sprache gegenüber dem Nutzer: Deutsch, per du, kurz.

Ein Argument wie `/lernkatalog BWL` nennt das Fach. Ohne Argument: nach dem Fach fragen.

## 1. Stand holen

- `git pull` auf dem aktuellen Branch.
- `werkzeuge/einstellungen.json` (Kürzel, OneDrive-Ordner), `quellen.json` und die Regeln in
  `prompt/PROMPT-VORLAGE.md` lesen.
- Gibt es schon `kataloge/<kuerzel>.json`, nur prüfen, ob der Katalog neuer ist (Stand, Datei), und dann
  bei Schritt 3 weitermachen.

## 2. Katalog finden und anlegen

- **Suchen:** mit dem Microsoft-365-Connector (`sharepoint_search`) im Fachordner nach „Fragenkatalog“,
  „Lernkatalog“, „Lernfragen“, „Wiederholungsfragen“. Nennt der Nutzer eine Datei, diese nehmen.
  - Mehrere Treffer oder unsicher, ob es ein Katalog ist (z. B. Übungsfragen am Ende einer Vorlesung):
    den Nutzer fragen. Nicht raten.
  - Nichts gefunden: dem Nutzer sagen und nach dem Ort fragen.
- **Lesen** mit `read_resource`, nur lesen.
- **Datei `kataloge/<kuerzel>.json` anlegen**, Aufbau wie `kataloge/lmp.json`:
  ```json
  {"format": "lernquiz-katalog", "teilbereich": "…", "titel": "Titel des Katalogs", "stand": "JJJJ-MM-TT",
   "datei": "FH/…/Datei.pdf", "onedrive_id": "…",
   "hinweis": "Nur Nummern und eigene Kurztitel, nicht der Wortlaut des Katalogs.",
   "eintraege": [{"nr": "1", "abschnitt": "…", "thema": "eigener Kurztitel, 2–6 Wörter"}]}
  ```
  - `nr` als Zeichenkette, so wie im Katalog (auch „3.2“ oder „4a“).
  - `thema`: **eigener** Kurztitel, nie den Fragetext abschreiben.
  - Nicht als Multiple Choice abfragbar (z. B. Rechercheaufgaben, Zeichnungen, Datenbanken bedienen):
    `"mc": false` und ein kurzer `"hinweis"`.
  - `teilbereich` genau wie in `format/fragenformat.schema.json`.

## 3. Vorhandene Fragen zuordnen

- Alle Fragen des Fachs in `fragen/*.json` lesen und jeder Frage die Katalognummern zuordnen, die sie
  wirklich abdeckt: `"katalog": ["24"]` bzw. mehrere Nummern.
- Nur zuordnen, wenn die Frage einen wesentlichen Teil der Katalogfrage abfragt. Lieber keine Nummer als
  eine schiefe.
- Das ist nur Metadatum: **keine** `version` erhöhen, `status` nicht ändern. Freigaben bleiben gültig.
- Feld `katalog` in jeder Frage nach `version` einfügen, JSON mit `indent=2` und `ensure_ascii=False`
  schreiben, damit der Diff klein bleibt.

## 4. Lücken schließen

- `python3 werkzeuge/pruefe_fragen.py --abdeckung` zeigt die Nummern ohne Frage.
- Für jede abfragbare Nummer ohne Frage 1–3 neue Fragen aus den Folien erzeugen:
  - Regeln exakt wie in `prompt/PROMPT-VORLAGE.md` (Abschnitt „Prompt“): etwa ⅔ `single`, ⅓ `multi`,
    Optionen gleich lang, die richtige nicht die längste, jede Option mit eigener `erklaerung`.
    `single`: 6 falsche Optionen und `zeigen: 4`; `multi`: 2 falsche zusätzlich und `zeigen` = Zahl pro Durchgang.
  - Fakten und Zahlen nur von der Folie, `quelle` = aufgedruckte Foliennummer.
  - Steht die Antwort nicht auf den Folien: `beleg: "fachwissen"` mit `anmerkung`.
  - Folien, deren Aussage nur in einer Grafik steckt, nicht abfragen; im Bericht nennen.
  - `status: "entwurf"`, `version: 1`, `katalog` setzen.
- **Datei:** `fragen/<kuerzel>_katalog.json`, `material.titel` „<Modul> – Ergänzungen zum Fragenkatalog“.
  `einheit` exakt wie in den vorhandenen Fragen des Fachs, damit die Fragen in der App zusammen erscheinen.
- **IDs:** `<kuerzel>-kat-001`, fortlaufend. Vorhandene IDs nie wiederverwenden.

## 5. Prüfen, bauen, veröffentlichen

- Jede neue Frage mit dem Prüf-Prompt aus `prompt/PROMPT-VORLAGE.md` gegen die Folie prüfen.
- `python3 werkzeuge/pruefe_fragen.py`: Fehler beheben (auch unbekannte Katalognummern),
  Längen-Warnungen ernst nehmen. Danach `--abdeckung` erneut.
- `python3 werkzeuge/baue_app.py`. Das bettet die Kataloge in Prototyp und Webversion ein.
- Commit, z. B. `Lernkatalog BWL: 42 Nummern, 30 Fragen zugeordnet, 12 neue Fragen`. Push auf den
  aktuellen Branch (nicht `main`: Pull Request nach `main`). Der Push auf `main` lädt die Webversion hoch.
- Artefakt aktualisieren wie in `.claude/skills/neue-fragen/SKILL.md`, Schritt 6.

## 6. Rückmeldung an den Nutzer

Kurz auf Deutsch:

- gefundener Katalog (Datei), Anzahl Nummern, davon nicht als Multiple Choice abfragbar
- Abdeckung vorher → nachher
- neue Fragen (Entwürfe), Fragen mit `beleg: "fachwissen"`
- Nummern, die offen bleiben, mit Grund

In der App: Fach wählen → „Nur Fragen aus dem Lernkatalog“ oder in der Katalogliste einzelne Nummern üben.

## Grenzen

- Nie bei ILIAS oder anderen Diensten anmelden und nie nach Passwörtern fragen.
- In OneDrive und Google Drive **nur lesen**. Nichts hochladen, umbenennen, verschieben oder löschen.
- Material (PDFs, Transkripte) nie ins Repository einchecken, nur die erzeugten Fragen.
- Den Wortlaut des Katalogs nicht ins Repository übernehmen: nur Nummern und eigene Kurztitel.
