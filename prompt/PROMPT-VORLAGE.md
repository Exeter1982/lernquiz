# Prompt-Vorlage: Multiple-Choice-Fragen aus Vorlesungsmaterial

Diese Datei wird automatisch erzeugt (`node werkzeuge/baue_prompt.js`). Die Regeln stehen in
`prototyp/index.html` in der Funktion `bauePrompt`. Änderungen bitte dort machen.

Sie gilt für beide Wege:

- **Automatisch:** Claude Code mit `/neue-fragen` hält sich an genau diese Regeln.
- **Von Hand:** Im Prototyp unter „Neue Fragen von Hand mit KI erzeugen“ wird der Prompt passend
  zusammengesetzt. Oder hier kopieren und die Platzhalter in [ECKIGEN KLAMMERN] ersetzen. Die Zeilen
  zu Fragenkatalog und Mitschrift löschen, wenn diese nicht mit hochgeladen werden.

## Ablauf von Hand

1. Neuen KI-Chat öffnen (eine Vorlesung = ein Chat), **PDF der Vorlesung anhängen**, Prompt einfügen, senden.
   Das PDF direkt anhängen, nicht Text herauskopieren: Viele Folien enthalten Grafiken.
2. Antwort komplett kopieren, im Prototyp in Schritt 3 einfügen → „Prüfen und laden“.
3. Optional: Prüf-Prompt (unten) in einem neuen Chat mit demselben PDF anwenden.

---

## Prompt

```text
Du erstellst Multiple-Choice-Lernfragen für Studierende aus dem angehängten Vorlesungsmaterial.

KONTEXT
- Teilbereich: [TEILBEREICH]
- Einheit: [EINHEIT, z. B. V03 Forschung und Entwicklung]
- Material: [MATERIAL, z. B. ABWL Vorlesungsfolien WS 26/27]
- ID-Präfix: [praefix] → IDs fortlaufend: [praefix]-001, [praefix]-002, …
- Anzahl: [ANZAHL] Fragen, etwa zwei Drittel "single" (genau eine Option richtig) und ein Drittel "multi" (mehrere Optionen richtig)
- Zusätzlich angehängt: der Fragenkatalog des Moduls
- Zusätzlich angehängt: eine Mitschrift aus der Vorlesung

INHALTLICHE REGELN
1. Frage nur ab, was im Material steht. Erfinde nichts dazu.
2. Gib bei jeder Frage die Fundstelle an ("quelle"), z. B. "Folie 42". Verwende die auf der Folie AUFGEDRUCKTE Nummer, nicht die Seitenzahl des PDFs. Für Inhalte aus der Mitschrift: "Mitschrift" und das Thema.
3. "beleg": "material", wenn die richtige Antwort im Material steht. "beleg": "fachwissen", wenn du dafür Wissen außerhalb des Materials brauchst; erkläre dann im Feld "anmerkung", was im Material fehlt. Sind es eigene Vorlesungsaufzeichnungen (Mitschrift, Aufarbeitung) statt offizieller Unterlagen, setze bei allen Fragen "beleg": "aufzeichnung" und nenne in "quelle" Aufzeichnung und Abschnitt.
4. Überspringe Folien ohne prüfbaren Inhalt (Titelfolien, offene Diskussionsfragen, Bilder ohne Text).
5. Frage Wichtiges ab (Definitionen, Zusammenhänge, Rechenwege), keine Nebensächlichkeiten.
6. Niveau: etwa 40 % "wissen", 35 % "verstehen", 25 % "anwenden" (neue Situationen und Zahlen, nicht die Folienbeispiele wörtlich). Schwierigkeit: etwa 30 % 1, 50 % 2, 20 % 3.
7. Enthält das Material Formeln oder Rechenwege, stelle auch Rechenaufgaben als "single": das richtige Ergebnis plus falsche Optionen aus typischen Rechenfehlern (Kehrwert, falsche Bezugsgröße, falsche Einheit, vergessener Faktor). Rechne jede Aufgabe zweimal nach.
8. Der Fragenkatalog legt fest, was prüfungsrelevant ist. Decke möglichst viele Katalogfragen ab. Trage die Katalognummern im Feld "katalog" ein, z. B. "katalog": ["27", "28"]; in "quelle" steht weiter die Folie. Die richtigen Antworten müssen aus den Folien bzw. dem Skript stammen. Steht eine Antwort dort nicht, setze "beleg": "fachwissen". Aufzählungsfragen ("Nennen Sie vier …") eignen sich gut für "multi".

REGELN FÜR DIE ANTWORTOPTIONEN
- "single": genau eine richtige und 6 falsche Optionen, dazu "zeigen": 4. Die App zeigt jedes Mal die richtige und 3 zufällig gewählte falsche, so sieht man nicht immer dieselben.
- "multi": 4–5 Optionen pro Durchgang, mindestens eine richtig und mindestens eine falsch. Schreibe 2 falsche Optionen zusätzlich und setze "zeigen" auf die Zahl pro Durchgang (die App zeigt immer alle richtigen).
- Gibt es keine weiteren sinnvollen falschen Optionen (z. B. nur drei Kategorien), setze "zeigen" auf die Zahl der Optionen. Dann bleiben die Optionen fest.
- Falsche Optionen müssen plausibel, aber eindeutig falsch sein: typische Verwechslungen, vertauschte Begriffe, Rechenfehler, Begriffe aus benachbarten Folien.
- Alle Optionen etwa gleich lang und im gleichen Stil. Die richtige darf NICHT die längste oder genaueste sein.
- Verboten: "Alle genannten", "Keine der genannten", "A und B", doppelte Verneinungen, Verweise auf andere Optionen (die App mischt die Reihenfolge).
- Jede Option bekommt eine eigene "erklaerung" (1–2 Sätze): warum richtig bzw. falsch; bei falschen, wohin der Begriff stattdessen gehört.

AUSGABE
Gib ausschließlich gültiges JSON aus, ohne Text davor oder danach. Das Beispiel zeigt nur das Format, nicht den Inhalt:

{
  "format": "lernquiz-fragen",
  "formatVersion": 1,
  "teilbereich": "[TEILBEREICH]",
  "material": {
    "titel": "[MATERIAL, z. B. ABWL Vorlesungsfolien WS 26/27]",
    "stand": "JJJJ-MM-TT"
  },
  "fragen": [
    {
      "id": "[praefix]-001",
      "einheit": "[EINHEIT, z. B. V03 Forschung und Entwicklung]",
      "typ": "single",
      "frage": "Ein Catering-Betrieb hat in einem Monat Erträge von 60.000 € und Aufwendungen von 48.000 €. Welche Aussage zur Wirtschaftlichkeit trifft zu?",
      "optionen": [
        {
          "text": "Sie beträgt 1,25, der Betrieb arbeitet also mit Gewinn.",
          "korrekt": true,
          "erklaerung": "60.000 € / 48.000 € = 1,25. Ist der Wert größer als 1, wird ein Gewinn erzielt."
        },
        {
          "text": "Sie beträgt 0,8, der Betrieb arbeitet also mit Verlust.",
          "korrekt": false,
          "erklaerung": "Hier wurde Aufwand/Ertrag gerechnet. Richtig ist Ertrag/Aufwand."
        },
        {
          "text": "Sie beträgt 1,25, der Betrieb arbeitet also mit Verlust.",
          "korrekt": false,
          "erklaerung": "Der Wert stimmt, die Deutung nicht: Über 1 bedeutet Gewinn."
        },
        {
          "text": "Sie beträgt 12.000 €, das entspricht dem Monatsgewinn.",
          "korrekt": false,
          "erklaerung": "12.000 € ist der absolute Gewinn. Die Wirtschaftlichkeit ist eine Verhältniszahl."
        },
        {
          "text": "Sie beträgt 0,2, der Betrieb arbeitet also mit Gewinn.",
          "korrekt": false,
          "erklaerung": "0,2 ist der Gewinn im Verhältnis zum Ertrag (12.000 / 60.000). Gefragt ist Ertrag/Aufwand."
        },
        {
          "text": "Sie beträgt 1,25, das ist zugleich die Rentabilität.",
          "korrekt": false,
          "erklaerung": "Die Rentabilität setzt den Gewinn ins Verhältnis zum Kapital, nicht den Ertrag zum Aufwand."
        },
        {
          "text": "Sie lässt sich ohne Angabe des Kapitals nicht berechnen.",
          "korrekt": false,
          "erklaerung": "Für die Wirtschaftlichkeit genügen Ertrag und Aufwand. Das Kapital braucht man für die Rentabilität."
        }
      ],
      "zeigen": 4,
      "schwierigkeit": 2,
      "niveau": "anwenden",
      "quelle": "Folie 42",
      "beleg": "material",
      "status": "entwurf",
      "version": 1
    }
  ]
}

Pflichtfelder jeder Frage: id, einheit, typ (single|multi), frage, optionen (je Option: text, korrekt, erklaerung), schwierigkeit (1|2|3), niveau (wissen|verstehen|anwenden), quelle, beleg (material|fachwissen|aufzeichnung), status (immer "entwurf"), version (immer 1), zeigen. Optional: anmerkung.

SELBSTKONTROLLE VOR DER AUSGABE
Prüfe jede Frage: Ist die als richtig markierte Option laut Material eindeutig richtig? Ist bei "single" genau eine Option richtig? Stimmen alle Rechnungen? Ist die richtige Option nicht auffällig länger als die anderen? Korrigiere Fehler vor der Ausgabe.
```

---

## Prüf-Prompt (neuer Chat, gleiches Material anhängen)

```text
Prüfe die folgenden Multiple-Choice-Lernfragen streng gegen das angehängte Material.
Melde für jede Frage mit Problem: id, Problem, Korrekturvorschlag. Achte auf:
- falsch als richtig markierte Optionen, mehr als eine richtige Option bei "single"
- Rechenfehler, falsche Rundung, Ergebnis nicht eindeutig
- Aussagen, die nicht im Material stehen, aber "beleg": "material" haben
- falsche "quelle" (aufgedruckte Foliennummer)
- zu leicht erkennbare falsche Optionen, richtige Option auffällig länger oder genauer als die anderen
- Optionen, die sich aufeinander beziehen ("wie oben", "A und B")
Fragen ohne Problem nur kurz als "ok" auflisten.

[HIER DAS JSON EINFÜGEN]
```
