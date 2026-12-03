#!/usr/bin/env python3
"""Prüft alle Fragendateien in fragen/ (oder die angegebenen Dateien).

Aufruf:  python3 werkzeuge/pruefe_fragen.py [datei.json ...]

Fehler (Abbruch, Exit-Code 1):
  - verstößt gegen format/fragenformat.schema.json
  - "single" ohne genau eine richtige Option, "multi" ohne richtige oder ohne falsche Option
  - doppelte IDs, auch dateiübergreifend
  - verbotene Formulierungen ("Alle genannten", "Keine der genannten", ...)
Warnungen (kein Abbruch):
  - richtige Option bei "single" deutlich länger als alle falschen
  - "quelle" nennt eine PDF-Seite statt einer Folie
  - "beleg": "fachwissen" ohne "anmerkung"
"""
import json
import pathlib
import re
import sys

WURZEL = pathlib.Path(__file__).resolve().parent.parent
SCHEMA = WURZEL / "format" / "fragenformat.schema.json"
VERBOTEN = re.compile(r"\b(alle (oben )?genannten|keine der (oben )?genannten|keine davon|alle davon)\b", re.I)
# Optionen, die nur auf andere Optionen verweisen ("A und B", "Antworten 1 und 3")
# Dezimalzahlen wie "4,5" sind kein Verweis: nach dem Komma muss ein Leerzeichen folgen
VERWEIS = re.compile(r"^\s*(antwort(en)?|option(en)?)?\s*([a-f]|[1-6])(\s*(und|&)\s*|\s*,\s+)([a-f]|[1-6])\s*\.?\s*$", re.I)
LAENGE_FAKTOR = 1.35  # richtige Option mehr als 35 % länger als die längste falsche → Warnung


def lade_validator():
    try:
        import jsonschema
    except ImportError:
        print("Hinweis: Paket 'jsonschema' fehlt, Schemaprüfung entfällt (pip install jsonschema).")
        return None
    schema = json.loads(SCHEMA.read_text(encoding="utf-8"))
    return jsonschema.Draft202012Validator(schema)


def pruefe(dateien):
    validator = lade_validator()
    fehler, warnungen, ids, anzahl = [], [], {}, 0
    for pfad in dateien:
        name = pfad.name
        try:
            d = json.loads(pfad.read_text(encoding="utf-8"))
        except Exception as e:  # noqa: BLE001
            fehler.append(f"{name}: kein gültiges JSON ({e})")
            continue
        if validator:
            for err in sorted(validator.iter_errors(d), key=lambda e: list(e.path)):
                wo = "/".join(str(p) for p in err.path) or "(Datei)"
                fehler.append(f"{name} {wo}: {err.message}")
        for i, q in enumerate(d.get("fragen", []) if isinstance(d, dict) else []):
            if not isinstance(q, dict):
                continue
            anzahl += 1
            qid = q.get("id", f"Frage {i + 1}")
            wo = f"{name} {qid}"
            if qid in ids:
                fehler.append(f"{wo}: ID gibt es schon in {ids[qid]}")
            ids[qid] = name
            opts = [o for o in q.get("optionen", []) if isinstance(o, dict)]
            richtig = [o for o in opts if o.get("korrekt") is True]
            falsch = [o for o in opts if o.get("korrekt") is False]
            if q.get("typ") == "single" and len(richtig) != 1:
                fehler.append(f"{wo}: \"single\" braucht genau eine richtige Option (gefunden: {len(richtig)})")
            if q.get("typ") == "multi" and (not richtig or not falsch):
                fehler.append(f"{wo}: \"multi\" braucht mindestens eine richtige und eine falsche Option")
            texte = [q.get("frage", "")] + [o.get("text", "") for o in opts]
            if any(VERBOTEN.search(t or "") for t in texte) or any(VERWEIS.match(t or "") for t in texte[1:]):
                fehler.append(f"{wo}: verbotene Formulierung (\"Alle/Keine der genannten\", \"A und B\" …)")
            if q.get("typ") == "single" and len(richtig) == 1 and falsch:
                lr = len(richtig[0].get("text", ""))
                lf = max(len(o.get("text", "")) for o in falsch)
                if lf and lr > lf * LAENGE_FAKTOR:
                    warnungen.append(f"{wo}: richtige Option ist auffällig länger ({lr} vs. max. {lf} Zeichen)")
            if re.search(r"\b(PDF|Seite|S\.)\s*\d", q.get("quelle", "")):
                warnungen.append(f"{wo}: \"quelle\" nennt eine Seite, bitte aufgedruckte Foliennummer prüfen")
            if q.get("beleg") == "fachwissen" and not q.get("anmerkung"):
                warnungen.append(f"{wo}: \"fachwissen\" ohne \"anmerkung\"")
    return anzahl, fehler, warnungen


def main(argv):
    dateien = [pathlib.Path(a) for a in argv] or sorted((WURZEL / "fragen").glob("*.json"))
    anzahl, fehler, warnungen = pruefe(dateien)
    for w in warnungen:
        print("WARNUNG", w)
    for f in fehler:
        print("FEHLER ", f)
    print(f"{anzahl} Fragen in {len(dateien)} Dateien geprüft: {len(fehler)} Fehler, {len(warnungen)} Warnungen.")
    return 1 if fehler else 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
