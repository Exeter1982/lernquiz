#!/usr/bin/env python3
"""Ergänzt Fragen um zusätzliche falsche Antwortoptionen.

Die App zeigt danach pro Durchgang alle richtigen und zufällig gewählte falsche Optionen
(Feld "zeigen"), so sieht man nicht immer dieselben falschen Antworten.

Eingabe: eine JSON-Datei {"<Fragen-ID>": [{"text": "…", "erklaerung": "…"}, …], …}
Jede neue Option ist falsch (korrekt: false). "zeigen" wird auf die bisherige Zahl der Optionen gesetzt,
falls die Frage es noch nicht hat. Geänderte Fragen bekommen version + 1 und status "entwurf".

Aufruf: python3 werkzeuge/ergaenze_optionen.py ergaenzung.json [--trocken]
"""
import json
import sys
from pathlib import Path

WURZEL = Path(__file__).resolve().parent.parent


def main():
    args = [a for a in sys.argv[1:] if not a.startswith("--")]
    trocken = "--trocken" in sys.argv
    if len(args) != 1:
        print(__doc__)
        sys.exit(2)
    ergaenzung = json.loads(Path(args[0]).read_text(encoding="utf-8"))
    offen = dict(ergaenzung)
    geaendert = 0
    for datei in sorted((WURZEL / "fragen").glob("*.json")):
        d = json.loads(datei.read_text(encoding="utf-8"))
        neu_in_datei = False
        for q in d.get("fragen", []):
            zusatz = offen.pop(q["id"], None)
            if not zusatz:
                continue
            vorhanden = {o["text"].strip().lower() for o in q["optionen"]}
            neue = []
            for o in zusatz:
                text, erkl = o["text"].strip(), o["erklaerung"].strip()
                if text.lower() in vorhanden:
                    print(f"{q['id']}: Option schon vorhanden, übersprungen: {text}")
                    continue
                vorhanden.add(text.lower())
                neue.append({"text": text, "korrekt": False, "erklaerung": erkl})
            if not neue:
                continue
            if "zeigen" not in q:
                q["zeigen"] = len(q["optionen"])
            q["optionen"].extend(neue)
            q["version"] = int(q.get("version", 1)) + 1
            if q.get("status") == "geprueft":
                q["status"] = "entwurf"
            # "zeigen" direkt hinter "optionen" einsortieren, damit die Dateien lesbar bleiben
            reihenfolge = []
            for k in q:
                if k != "zeigen":
                    reihenfolge.append(k)
                if k == "optionen":
                    reihenfolge.append("zeigen")
            q_neu = {k: q[k] for k in reihenfolge}
            q.clear()
            q.update(q_neu)
            geaendert += 1
            neu_in_datei = True
        if neu_in_datei and not trocken:
            datei.write_text(json.dumps(d, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    for qid in offen:
        print(f"Unbekannte Fragen-ID: {qid}")
    print(f"{geaendert} Fragen ergänzt{' (Probelauf, nichts gespeichert)' if trocken else ''}.")
    sys.exit(1 if offen else 0)


if __name__ == "__main__":
    main()
