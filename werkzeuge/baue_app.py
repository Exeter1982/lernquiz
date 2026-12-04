#!/usr/bin/env python3
"""Baut die App neu: prüft alle Fragendateien und bettet sie in prototyp/index.html ein.

Aufruf:  python3 werkzeuge/baue_app.py

1. Prüft fragen/*.json (wie werkzeuge/pruefe_fragen.py). Bei Fehlern: Abbruch, nichts wird verändert.
2. Ersetzt den Inhalt von <script type="application/json" id="daten"> in prototyp/index.html.
   Fragen mit "status": "verworfen" werden nicht eingebettet.
3. Schreibt web/daten/fragen.json.php für die Webversion (Benutzerbereich auf dem Webspace).
   Die Datei beginnt mit "<?php exit; ?>", damit sie im Browser nicht abrufbar ist.
4. Erzeugt prompt/PROMPT-VORLAGE.md neu (node werkzeuge/baue_prompt.js), falls node vorhanden ist.
"""
import datetime
import json
import pathlib
import re
import shutil
import subprocess
import sys

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from pruefe_fragen import WURZEL, pruefe  # noqa: E402

APP = WURZEL / "prototyp" / "index.html"
WEB = WURZEL / "web" / "daten" / "fragen.json.php"
WEB_KOPF = "<?php exit; ?>\n"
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

    schreibe_web(inhalt)

    if shutil.which("node"):
        subprocess.run(["node", str(WURZEL / "werkzeuge" / "baue_prompt.js")], check=True)
    else:
        print("Hinweis: node fehlt, prompt/PROMPT-VORLAGE.md wurde nicht neu erzeugt.")
    return 0


def schreibe_web(inhalt):
    """Fragen für die Webversion: eine flache Liste, jede Frage mit Teilbereich und Materialtitel."""
    schema = json.loads((WURZEL / "format" / "fragenformat.schema.json").read_text(encoding="utf-8"))
    teilbereiche = schema["properties"]["teilbereich"]["enum"]
    fragen = []
    for d in inhalt:
        for q in d["fragen"]:
            fragen.append(dict(q, teilbereich=d["teilbereich"], materialTitel=d["material"]["titel"]))
    alt = None
    if WEB.exists():
        try:
            alt = json.loads(WEB.read_text(encoding="utf-8").split("\n", 1)[1])
        except (IndexError, ValueError):
            alt = None
    if alt and alt.get("fragen") == fragen and alt.get("teilbereiche") == teilbereiche:
        print(f"Webversion unverändert: {WEB.relative_to(WURZEL)}")
        return
    stand = datetime.datetime.now().astimezone().isoformat(timespec="seconds")
    daten = {"format": "lernquiz-web", "stand": stand, "teilbereiche": teilbereiche, "fragen": fragen}
    WEB.parent.mkdir(parents=True, exist_ok=True)
    WEB.write_text(WEB_KOPF + json.dumps(daten, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")
    print(f"Webversion gebaut: {len(fragen)} Fragen → {WEB.relative_to(WURZEL)}")


if __name__ == "__main__":
    sys.exit(main())
