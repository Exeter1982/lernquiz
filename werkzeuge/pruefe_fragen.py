#!/usr/bin/env python3
"""Prüft alle Fragendateien in fragen/ (oder die angegebenen Dateien).

Aufruf:  python3 werkzeuge/pruefe_fragen.py [datei.json ...]
         python3 werkzeuge/pruefe_fragen.py --abdeckung   (zeigt, welche Lernkatalog-Nummern Fragen haben)

Fehler (Abbruch, Exit-Code 1):
  - verstößt gegen format/fragenformat.schema.json
  - "single" ohne genau eine richtige Option, "multi" ohne richtige oder ohne falsche Option
  - doppelte IDs, auch dateiübergreifend
  - verbotene Formulierungen ("Alle genannten", "Keine der genannten", ...)
  - "zeigen" größer als die Zahl der Optionen, größer als 6 oder zu klein für alle richtigen plus falsche
  - "katalog" nennt eine Nummer, die es im Lernkatalog des Teilbereichs (kataloge/*.json) nicht gibt
  - Lernkatalog-Datei fehlerhaft (doppelte Nummern, unbekannter Teilbereich)
Warnungen (kein Abbruch):
  - Frage ohne "zeigen": Sie zeigt jedes Mal dieselben falschen Antworten. Falsche Optionen ergänzen
    (werkzeuge/ergaenze_optionen.py) oder, wenn es keine sinnvollen weiteren gibt, "zeigen" = Zahl der Optionen
  - richtige Option bei "single" deutlich länger als alle falschen (mit "zeigen": als die meisten falschen)
  - "quelle" nennt eine PDF-Seite statt einer Folie
  - "beleg": "fachwissen" ohne "anmerkung"
  - "beleg": "aufzeichnung", aber "quelle" sagt nicht, aus welcher Aufzeichnung
"""
import json
import pathlib
import re
import sys

WURZEL = pathlib.Path(__file__).resolve().parent.parent
SCHEMA = WURZEL / "format" / "fragenformat.schema.json"
KATALOGE = WURZEL / "kataloge"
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


def lade_kataloge(fehler=None):
    """Lernkataloge aus kataloge/*.json: {teilbereich: katalog}. Probleme landen in fehler."""
    fehler = [] if fehler is None else fehler
    schema = json.loads(SCHEMA.read_text(encoding="utf-8"))
    erlaubt = set(schema["properties"]["teilbereich"]["enum"])
    kataloge = {}
    for pfad in sorted(KATALOGE.glob("*.json")) if KATALOGE.is_dir() else []:
        name = f"kataloge/{pfad.name}"
        try:
            k = json.loads(pfad.read_text(encoding="utf-8"))
        except Exception as e:  # noqa: BLE001
            fehler.append(f"{name}: kein gültiges JSON ({e})")
            continue
        tb = k.get("teilbereich")
        if k.get("format") != "lernquiz-katalog" or tb not in erlaubt:
            fehler.append(f"{name}: \"format\" muss \"lernquiz-katalog\" sein und \"teilbereich\" ein bekannter Teilbereich")
            continue
        if tb in kataloge:
            fehler.append(f"{name}: für {tb} gibt es schon einen Lernkatalog")
            continue
        nummern = set()
        for e in k.get("eintraege", []):
            nr = str(e.get("nr", ""))
            if not nr or not e.get("thema") or nr in nummern:
                fehler.append(f"{name}: Eintrag {nr or '?'} ohne Thema oder doppelt")
            nummern.add(nr)
        if not nummern:
            fehler.append(f"{name}: keine Einträge")
            continue
        kataloge[tb] = k
    return kataloge


def pruefe(dateien):
    validator = lade_validator()
    fehler, warnungen, ids, anzahl = [], [], {}, 0
    kataloge = lade_kataloge(fehler)
    eintraege = {tb: {str(e["nr"]): e for e in k["eintraege"]} for tb, k in kataloge.items()}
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
            # "zeigen": nur ein Teil der falschen Optionen erscheint pro Durchgang.
            # "zeigen" = Zahl der Optionen heißt: bewusst feste Optionen (es gibt keine sinnvollen weiteren falschen).
            zeigen = q.get("zeigen")
            if zeigen is not None:
                if not isinstance(zeigen, int) or isinstance(zeigen, bool) or zeigen > 6 or zeigen > len(opts):
                    fehler.append(f"{wo}: \"zeigen\" muss eine Zahl bis 6 sein und höchstens so groß wie die Zahl der Optionen ({len(opts)})")
                elif zeigen < len(richtig) + (2 if q.get("typ") == "single" else 1):
                    fehler.append(f"{wo}: \"zeigen\" ist zu klein: alle richtigen Optionen plus mindestens {2 if q.get('typ') == 'single' else 1} falsche")
                elif zeigen < len(opts) and q.get("typ") == "single" and len(richtig) == 1 and falsch:
                    # Aus den falschen wird zufällig gewählt: Die richtige darf auch nicht länger sein als die meisten falschen
                    lr = len(richtig[0].get("text", ""))
                    laengen = sorted(len(o.get("text", "")) for o in falsch)
                    median = laengen[len(laengen) // 2]
                    if median and lr > median * LAENGE_FAKTOR and lr - median >= 5:  # kurze Zahlen nicht anmahnen
                        warnungen.append(f"{wo}: richtige Option ist länger als die meisten falschen ({lr} vs. Median {median} Zeichen)")
            elif len(opts) > 6:
                fehler.append(f"{wo}: mehr als 6 Optionen gehen nur mit \"zeigen\"")
            elif q.get("status") != "verworfen":
                warnungen.append(f"{wo}: kein \"zeigen\", die falschen Antworten sind immer dieselben"
                                 " (falsche Optionen ergänzen oder \"zeigen\" = Zahl der Optionen für feste Optionen)")
            gesehen = set()
            for o in opts:
                t = re.sub(r"\s+", " ", o.get("text", "")).strip().lower()
                if t in gesehen:
                    fehler.append(f"{wo}: Option doppelt: {o.get('text', '')[:60]}")
                gesehen.add(t)
            if re.search(r"\b(PDF|Seite|S\.)\s*\d", q.get("quelle", "")):
                warnungen.append(f"{wo}: \"quelle\" nennt eine Seite, bitte aufgedruckte Foliennummer prüfen")
            if q.get("beleg") == "fachwissen" and not q.get("anmerkung"):
                warnungen.append(f"{wo}: \"fachwissen\" ohne \"anmerkung\"")
            if q.get("beleg") == "aufzeichnung" and not re.search(r"aufzeichnung|mitschrift|aufarbeitung", q.get("quelle", ""), re.I):
                warnungen.append(f"{wo}: \"aufzeichnung\": \"quelle\" soll die Aufzeichnung nennen (z. B. \"Aufzeichnung V2, Abschnitt …\")")
            if q.get("katalog"):
                tb = d.get("teilbereich")
                if tb not in eintraege:
                    fehler.append(f"{wo}: \"katalog\" gesetzt, aber für {tb} gibt es keinen Lernkatalog in kataloge/")
                else:
                    for nr in q["katalog"]:
                        e = eintraege[tb].get(str(nr))
                        if e is None:
                            fehler.append(f"{wo}: Lernkatalog-Nummer {nr} gibt es im Katalog für {tb} nicht")
                        elif e.get("mc") is False:
                            warnungen.append(f"{wo}: Lernkatalog-Nummer {nr} ist als nicht abfragbar markiert")
    return anzahl, fehler, warnungen


def abdeckung(dateien):
    """Gibt je Lernkatalog aus, welche Nummern Fragen haben (verworfene zählen nicht)."""
    kataloge = lade_kataloge()
    treffer = {tb: {} for tb in kataloge}
    for pfad in dateien:
        try:
            d = json.loads(pfad.read_text(encoding="utf-8"))
        except Exception:  # noqa: BLE001
            continue
        tb = d.get("teilbereich")
        for q in d.get("fragen", []):
            if tb in treffer and q.get("status") != "verworfen":
                for nr in q.get("katalog", []):
                    treffer[tb].setdefault(str(nr), []).append(q.get("id"))
    if not kataloge:
        print("Keine Lernkataloge in kataloge/.")
    for tb, k in kataloge.items():
        abfragbar = [e for e in k["eintraege"] if e.get("mc") is not False]
        fehlt = [e for e in abfragbar if str(e["nr"]) not in treffer[tb]]
        print(f"{tb}: {len(abfragbar) - len(fehlt)} von {len(abfragbar)} abfragbaren Nummern haben Fragen"
              f" ({len(k['eintraege']) - len(abfragbar)} nicht abfragbar)")
        for e in fehlt:
            print(f"  ohne Frage: {e['nr']} {e.get('thema', '')}")


def main(argv):
    if "--abdeckung" in argv:
        abdeckung(sorted((WURZEL / "fragen").glob("*.json")))
        return 0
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
