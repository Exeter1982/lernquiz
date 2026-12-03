// Erzeugt prompt/PROMPT-VORLAGE.md aus der Funktion bauePrompt in prototyp/index.html.
// So gibt es die Regeln für die Fragen nur an einer Stelle.
// Aufruf: node werkzeuge/baue_prompt.js
const fs = require("fs");
const path = require("path");
const wurzel = path.resolve(__dirname, "..");
const html = fs.readFileSync(path.join(wurzel, "prototyp", "index.html"), "utf8");
const a = html.indexOf("/*PROMPT-START*/"), b = html.indexOf("/*PROMPT-END*/");
if (a < 0 || b < a) throw new Error("Markierungen PROMPT-START/PROMPT-END nicht gefunden");
const bauePrompt = new Function(html.slice(a, b) + "; return bauePrompt;")();
const voll = bauePrompt({
  teilbereich: "[TEILBEREICH]", einheit: "[EINHEIT, z. B. V03 Forschung und Entwicklung]",
  material: "[MATERIAL, z. B. ABWL Vorlesungsfolien WS 26/27]", praefix: "[praefix]", anzahl: "[ANZAHL]",
  katalog: true, mitschrift: true
});
const md = `# Prompt-Vorlage: Multiple-Choice-Fragen aus Vorlesungsmaterial

Diese Datei wird automatisch erzeugt (\`node werkzeuge/baue_prompt.js\`). Die Regeln stehen in
\`prototyp/index.html\` in der Funktion \`bauePrompt\`. Änderungen bitte dort machen.

Sie gilt für beide Wege:

- **Automatisch:** Claude Code mit \`/neue-fragen\` hält sich an genau diese Regeln.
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

\`\`\`text
${voll}
\`\`\`

---

## Prüf-Prompt (neuer Chat, gleiches Material anhängen)

\`\`\`text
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
\`\`\`
`;
fs.writeFileSync(path.join(wurzel, "prompt", "PROMPT-VORLAGE.md"), md);
console.log("prompt/PROMPT-VORLAGE.md geschrieben");
