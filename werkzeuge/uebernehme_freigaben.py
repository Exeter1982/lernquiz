#!/usr/bin/env python3
"""Übernimmt die Freigaben aus dem Admin-Bereich ins Repository.

Aufruf:  python3 werkzeuge/uebernehme_freigaben.py lernquiz-freigaben-JJJJ-MM-TT.json

Die Datei kommt aus dem Admin-Bereich (Übersicht → „Freigaben herunterladen“).
Für jede Frage, deren ID und Version passen, wird "status" in fragen/*.json gesetzt
(entwurf, geprueft oder verworfen). Fragen mit neuerer Version bleiben unverändert.
Danach: python3 werkzeuge/baue_app.py
"""
import json
import pathlib
import sys

WURZEL = pathlib.Path(__file__).resolve().parent.parent


def main():
    if len(sys.argv) != 2:
        print(__doc__)
        return 1
    export = json.loads(pathlib.Path(sys.argv[1]).read_text(encoding="utf-8"))
    if export.get("format") != "lernquiz-freigaben":
        print("FEHLER: Das ist keine Freigaben-Datei aus dem Admin-Bereich.")
        return 1
    status = {(f["id"], int(f["version"])): f["status"] for f in export.get("freigaben", [])
              if f.get("status") in ("entwurf", "geprueft", "verworfen")}
    geaendert = 0
    for pfad in sorted((WURZEL / "fragen").glob("*.json")):
        d = json.loads(pfad.read_text(encoding="utf-8"))
        neu = 0
        for q in d.get("fragen", []):
            s = status.get((q.get("id"), q.get("version")))
            if s and q.get("status") != s:
                q["status"] = s
                neu += 1
        if neu:
            pfad.write_text(json.dumps(d, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
            print(f"{pfad.name}: {neu} Fragen aktualisiert")
            geaendert += neu
    print(f"Fertig: {geaendert} Fragen geändert." + (" Jetzt python3 werkzeuge/baue_app.py ausführen." if geaendert else ""))
    return 0


if __name__ == "__main__":
    sys.exit(main())
