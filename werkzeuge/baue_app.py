#!/usr/bin/env python3
"""Baut die App neu: prüft alle Fragendateien und bettet sie in prototyp/index.html ein.

Aufruf:  python3 werkzeuge/baue_app.py

1. Prüft fragen/*.json (wie werkzeuge/pruefe_fragen.py). Bei Fehlern: Abbruch, nichts wird verändert.
2. Ersetzt den Inhalt von <script type="application/json" id="daten"> in prototyp/index.html.
   Fragen mit "status": "verworfen" werden nicht eingebettet.
3. Erzeugt prompt/PROMPT-VORLAGE.md neu (node werkzeuge/baue_prompt.js), falls node vorhanden ist.
"""
import json
import pathlib
import re
import shutil
import subprocess
import sys

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from pruefe_fragen import WURZEL, pruefe  # noqa: E402

APP = WURZEL / "prototyp" / "index.html"
MARKE = re.compile(r'(<script type="application/json" id="daten">)(.*?)(</script>)', re.S)


def main():
    dateien = sorted((WURZEL / "fragen").glob("*.json"))
    anzahl, fehler, warnungen = pruefe(dateien)
    for w in warnungen:
        print("WARNUNG", w)
    if fehler:
        for f in fehler:
            print("FEHLER ", f)
        print("Abbruch: App wurde nicht neu gebaut.")
        return 1

    inhalt = []
    for pfad in dateien:
        d = json.loads(pfad.read_text(encoding="utf-8"))
        d["fragen"] = [q for q in d["fragen"] if q.get("status") != "verworfen"]
        if d["fragen"]:
            inhalt.append(d)
    daten = json.dumps(inhalt, ensure_ascii=False, separators=(",", ":")).replace("</", "<\\/")

    html = APP.read_text(encoding="utf-8")
    if len(MARKE.findall(html)) != 1:
        print('FEHLER: <script type="application/json" id="daten"> nicht genau einmal in index.html gefunden.')
        return 1
    html = MARKE.sub(lambda m: m.group(1) + daten + m.group(3), html)
    APP.write_text(html, encoding="utf-8")
    eingebettet = sum(len(d["fragen"]) for d in inhalt)
    print(f"App gebaut: {eingebettet} Fragen aus {len(inhalt)} Dateien → {APP.relative_to(WURZEL)}")

    if shutil.which("node"):
        subprocess.run(["node", str(WURZEL / "werkzeuge" / "baue_prompt.js")], check=True)
    else:
        print("Hinweis: node fehlt, prompt/PROMPT-VORLAGE.md wurde nicht neu erzeugt.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
