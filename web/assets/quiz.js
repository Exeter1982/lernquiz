/* Lernquiz: Quiz-Oberfläche. Lädt die Fragen der eigenen Fächer über api.php. */
(() => {
"use strict";
const SCHWIERIG = {1: "leicht", 2: "mittel", 3: "schwer"};
const app = document.getElementById("app");
const esc = s => String(s).replace(/[&<>"']/g, c => ({"&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"}[c]));
const mischen = a => { a = [...a]; for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; } return a; };
const plural = (n, eins, mehr) => n + " " + (n === 1 ? eins : mehr);

let csrf = (document.querySelector("meta[name=csrf]") || {}).content || "";
let faecher = [];
let kataloge = {};
let symbole = {};
let spiel = null;
let wdh = {};          // Wiederholungsplan: Fragen-ID → {s: Stufe, f: fällig am}
let klausuren = {};    // Fach → Datum
let heute = new Date().toISOString().slice(0, 10);
let gefestigtAb = 3;
const symbol = tb => symbole[tb] || "📘";
const speicher = {
  get(k, d) { try { const v = localStorage.getItem("lernquiz.web." + k); return v ? JSON.parse(v) : d; } catch (e) { return d; } },
  set(k, v) { try { localStorage.setItem("lernquiz.web." + k, JSON.stringify(v)); } catch (e) {} }
};
const fragen = new Map();
let fortschritt = {};
let sitzung = null;
let hinweis = "";

/* ---------- Server ---------- */
async function api(aktion, daten) {
  const opt = { credentials: "same-origin", headers: { "Accept": "application/json" } };
  if (daten !== undefined) {
    opt.method = "POST";
    opt.headers["Content-Type"] = "application/json";
    opt.headers["X-CSRF"] = csrf;
    opt.body = JSON.stringify(daten);
  }
  const r = await fetch("api.php?aktion=" + encodeURIComponent(aktion), opt);
  if (r.status === 401) { location.href = "login.php"; throw new Error("abgemeldet"); }
  let j = {};
  try { j = await r.json(); } catch (e) { /* leer */ }
  if (!r.ok) throw new Error(j.fehler || ("Fehler " + r.status));
  return j;
}

/* ---------- eigener Bestätigungsdialog ---------- */
function bestaetige(text, ja) {
  return new Promise(res => {
    const d = document.createElement("div");
    d.className = "overlay";
    d.innerHTML = "<div class=\"dialog\" role=\"dialog\" aria-modal=\"true\" aria-labelledby=\"dlgText\"><p id=\"dlgText\">" + esc(text) + "</p><div class=\"zeile rechts\"><button class=\"btn zweit\" data-a=\"0\">Abbrechen</button><button class=\"btn\" data-a=\"1\">" + esc(ja) + "</button></div></div>";
    document.body.appendChild(d);
    const taste = e => { if (e.key === "Escape") fertig(false); };
    const fertig = v => { d.remove(); document.removeEventListener("keydown", taste); res(v); };
    document.addEventListener("keydown", taste);
    d.addEventListener("click", e => { const b = e.target.closest("button[data-a]"); if (b) fertig(b.dataset.a === "1"); else if (e.target === d) fertig(false); });
    d.querySelector("[data-a=\"1\"]").focus();
  });
}

/* ---------- Hilfsfunktionen ---------- */
const aktiveFragen = tb => [...fragen.values()].filter(q => q.teilbereich === tb);
const istRichtig = (q, gew) => q.optionen.every((o, k) => o.korrekt === gew.has(k));

/* ---------- Verteiltes Wiederholen und Klausurtermine ---------- */
const istFaellig = q => !!wdh[q.id] && wdh[q.id].f <= heute;
const istNeu = q => !wdh[q.id] && !fortschritt[q.id];
const stufe = q => wdh[q.id] ? wdh[q.id].s : 0;
const tageBis = d => Math.round((Date.parse(d + "T12:00:00Z") - Date.parse(heute + "T12:00:00Z")) / 86400000);
const datumDe = d => d.split("-").reverse().join(".");
const inTagen = t => t <= 0 ? "heute" : t === 1 ? "morgen" : "in " + t + " Tagen";

function klausurInfo(tb) {
  const d = klausuren[tb];
  if (!d || tageBis(d) < 0) return null;
  const qs = aktiveFragen(tb), tage = tageBis(d);
  // Richtige Antworten mit Abstand, die noch fehlen, bis jede Frage gefestigt ist
  const noetig = qs.reduce((n, q) => n + Math.max(0, gefestigtAb - stufe(q)), 0);
  return { datum: d, tage, n: qs.length, gefestigt: qs.filter(q => stufe(q) >= gefestigtAb).length, proTag: tage > 0 ? Math.ceil(noetig / tage) : 0 };
}

// Tagesmix: zuerst fällige (die am längsten fälligen zuerst), dann neue, dann die bald fälligen; alles aus allen Fächern gemischt
function tagesmix(n, nurFaellig) {
  const alle = [...fragen.values()];
  const nachTermin = (a, b) => wdh[a.id].f.localeCompare(wdh[b.id].f);
  let liste = mischen(alle.filter(istFaellig)).sort(nachTermin).slice(0, n);
  if (!nurFaellig && liste.length < n) liste = liste.concat(mischen(alle.filter(istNeu)).slice(0, n - liste.length));
  if (!nurFaellig && liste.length < n) liste = liste.concat(mischen(alle.filter(q => wdh[q.id] && !istFaellig(q))).sort(nachTermin).slice(0, n - liste.length));
  return mischen(liste);
}

function mixGroesse() {
  if (!spiel) return 10;
  const rest = spiel.heute.ziel - spiel.heute.beantwortet;
  return rest > 0 ? Math.max(5, rest) : 10;
}

function speichereErgebnis(q, gew, richtig, sicher) {
  const e = fortschritt[q.id] || { r: 0, f: 0 };
  if (richtig) e.r++; else e.f++;
  e.letzte = richtig; e.v = q.version;
  fortschritt[q.id] = e;
  const s = sitzung;
  const p = api("ergebnis", { id: q.id, gewaehlt: [...gew].sort((a, b) => a - b), sicher }).then(r => {
    if (r && r.wiederholung) {
      wdh[q.id] = { s: r.wiederholung.s, f: r.wiederholung.f };
      zeigePlan(s, q, r.wiederholung);
    }
    if (r && r.spiel) verarbeiteSpiel(s, q, r.spiel);
  }, err => {
    hinweis = "Fortschritt konnte nicht gespeichert werden (" + err.message + ").";
  });
  if (s) s.ausstehend.push(p);
}

// Nächste Wiederholung neben der Auflösung anzeigen (nur Lernmodus)
function zeigePlan(s, q, w) {
  if (!s || s.modus !== "lernen" || sitzung !== s || s.liste[s.i] !== q || s.phase !== "fertig") return;
  const b = document.querySelector("#auswertung .banner");
  const text = w.grund === "frueh" ? "📅 nächste Wiederholung wie geplant " + inTagen(w.tage) : "📅 wieder dran: " + inTagen(w.tage);
  if (b) b.insertAdjacentHTML("beforeend", "<span class=\"punkte plan\">" + text + "</span>");
}

function feedbackHtml(q, reihenfolge, gew) {
  return "<ul class=\"opts " + q.typ + "\">" + reihenfolge.map(k => {
    const o = q.optionen[k], g = gew.has(k);
    let cls = "neutral", icon = "", label = "Falsche Option, nicht gewählt";
    if (o.korrekt && g) { cls = "richtig"; icon = "✓"; label = "Richtig gewählt"; }
    else if (!o.korrekt && g) { cls = "falsch"; icon = "✗"; label = "Falsch gewählt"; }
    else if (o.korrekt && !g) { cls = "verpasst"; icon = "✓"; label = "Richtig, aber nicht gewählt"; }
    return "<li><div class=\"opt gesperrt " + cls + "\" data-icon=\"" + icon + "\"><span class=\"mark\" aria-hidden=\"true\">" + icon + "</span><span>" + esc(o.text) + "</span></div>" +
      "<p class=\"erkl\"><b>" + label + ".</b> " + esc(o.erklaerung) + "</p></li>";
  }).join("") + "</ul>";
}

function auswertung(q, gew, sicher) {
  if (istRichtig(q, gew)) return { cls: "ok", text: sicher === false ? "Richtig geraten!" : "Richtig!" };
  if (q.typ === "single") return { cls: "bad", text: sicher === false ? "Leider falsch." : "Leider falsch, obwohl du sicher warst." };
  const r = q.optionen.filter((o, k) => o.korrekt && gew.has(k)).length;
  const alle = q.optionen.filter(o => o.korrekt).length;
  const f = q.optionen.filter((o, k) => !o.korrekt && gew.has(k)).length;
  return { cls: "bad", text: "Nicht ganz: " + r + " von " + alle + " richtigen Optionen gewählt" + (f ? ", " + f + " falsche dazu." : ".") };
}

const quelleHtml = q => "<p class=\"quelle\">Quelle: " + esc(q.quelle) + (q.materialTitel ? " · " + esc(q.materialTitel) : "") + "</p>";

function metaHtml(q) {
  let h = "<span class=\"badge\">" + esc(q.einheit) + "</span><span class=\"badge\">" + SCHWIERIG[q.schwierigkeit] + "</span>";
  if (imKatalog(q)) h += "<span class=\"badge kat\" title=\"" + esc(katalogVon(q.teilbereich).titel) + "\">Lernkatalog Nr. " + esc(q.katalog.join(", ")) + "</span>";
  if (q.beleg === "fachwissen") h += "<span class=\"badge warn\">Antwort nicht direkt aus den Folien</span>";
  if (q.beleg === "aufzeichnung") h += "<span class=\"badge auf\" title=\"Die Frage stammt aus eigenen Aufzeichnungen zur Vorlesung, nicht aus Folien oder Skript.\">📝 Aus Vorlesungsaufzeichnungen, keine offiziellen Unterlagen</span>";
  if (q.status === "entwurf") h += "<span class=\"badge warn\">Entwurf, ungeprüft</span>";
  return "<div class=\"meta\">" + h + "</div>";
}

/* ---------- Lernkatalog ---------- */
const katalogVon = tb => (kataloge[tb] && Array.isArray(kataloge[tb].eintraege) && kataloge[tb].eintraege.length) ? kataloge[tb] : null;
const imKatalog = q => Array.isArray(q.katalog) && q.katalog.length > 0 && !!katalogVon(q.teilbereich);

function katZeile(tb, qs) {
  const n = katalogVon(tb) ? qs.filter(imKatalog).length : 0;
  return n ? "<span class=\"katzeile\">Lernkatalog: " + plural(n, "Frage", "Fragen") + "</span>" : "";
}

function katalogHtml(tb, qs) {
  const kat = katalogVon(tb), kq = qs.filter(imKatalog);
  if (!kat || !kq.length) return "";
  const abfragbar = kat.eintraege.filter(e => e.mc !== false);
  const mitFragen = abfragbar.filter(e => kq.some(q => q.katalog.includes(e.nr))).length;
  const gruppen = [];
  kat.eintraege.forEach(e => {
    const g = gruppen[gruppen.length - 1], name = e.abschnitt || "";
    if (g && g.name === name) g.e.push(e); else gruppen.push({ name, e: [e] });
  });
  const zeile = e => {
    const n = kq.filter(q => q.katalog.includes(e.nr));
    const r = n.filter(q => fortschritt[q.id] && fortschritt[q.id].letzte === true).length;
    const info = e.mc === false ? "nicht als Multiple Choice"
      : n.length ? r + " von " + n.length + " richtig · <button type=\"button\" class=\"link\" data-nr=\"" + esc(e.nr) + "\">üben</button>" : "noch keine Frage";
    return "<li" + (n.length ? "" : " class=\"ohne\"") + "><b>" + esc(e.nr) + "</b><span>" + esc(e.thema) + "</span><span class=\"kz\">" + info + "</span></li>";
  };
  return "<fieldset><legend>Lernkatalog</legend>" +
    "<label class=\"wahl\"><input type=\"checkbox\" name=\"nurKatalog\" value=\"1\"><span>Nur Fragen aus dem Lernkatalog <span class=\"kleintext\">(" + kq.length + ")</span></span></label>" +
    "<details class=\"katliste\"><summary>" + esc(kat.titel) + ": " + mitFragen + " von " + abfragbar.length + " Nummern mit Fragen</summary>" +
    "<p class=\"kleintext\" style=\"margin:6px 0 0\">„richtig“ zählt Fragen, die du zuletzt richtig beantwortet hast. Mit „üben“ startest du nur die Fragen zu dieser Nummer.</p>" +
    gruppen.map(g => (g.name ? "<p class=\"abschnitt\">" + esc(g.name) + "</p>" : "") + "<ol>" + g.e.map(zeile).join("") + "</ol>").join("") +
    "</details></fieldset>";
}

/* ---------- Spielstand: Punkte, Level, Tagesziel, Abzeichen ---------- */
const zahl = n => Number(n).toLocaleString("de-DE");

function standHtml() {
  if (!spiel) return "";
  const lv = spiel.level, h = spiel.heute;
  const proz = lv.bis > lv.von ? Math.round(100 * (lv.xp - lv.von) / (lv.bis - lv.von)) : 100;
  const rest = Math.max(0, h.ziel - h.beantwortet);
  return "<section class=\"card stand\"><div class=\"stand-kopf\"><span class=\"level\">Level " + lv.level + "</span>" +
    "<span class=\"kleintext\">" + zahl(lv.xp) + " Punkte · noch " + zahl(lv.bis - lv.xp) + " bis Level " + (lv.level + 1) + "</span></div>" +
    "<div class=\"fortschritt\" role=\"progressbar\" aria-label=\"Fortschritt zum nächsten Level\" aria-valuemin=\"0\" aria-valuemax=\"100\" aria-valuenow=\"" + proz + "\"><i style=\"width:" + proz + "%\"></i></div>" +
    "<div class=\"stand-werte\">" +
    "<div><b>🔥 " + spiel.serie + "</b><span>" + (spiel.serie === 1 ? "Tag" : "Tage") + " Lernserie</span></div>" +
    "<div><b>" + (h.geschafft ? "✅ " : "") + h.beantwortet + " / " + h.ziel + "</b><span>" + (h.geschafft ? "Tagesziel geschafft" : "Tagesziel: noch " + plural(rest, "Frage", "Fragen")) + "</span></div>" +
    "<div><b>" + zahl(spiel.woche) + "</b><span>Punkte diese Woche</span></div>" +
    "<div><b>" + (spiel.rang ? "Platz " + spiel.rang.platz : "–") + "</b><span>" + (spiel.rang ? "von " + spiel.rang.von + " diese Woche" : spiel.rangliste ? "Rangliste: diese Woche noch ohne Punkte" : "Rangliste: nicht dabei") + "</span></div>" +
    "</div>" + gruppeHtml(spiel.gruppe) + "<p class=\"kleintext\" style=\"margin:10px 0 0\"><a href=\"rangliste.php\">Rangliste, Abzeichen und Tagesziel</a></p></section>";
}

function gruppeHtml(g) {
  if (!g) return "";
  if (!g.ziel) return "<div class=\"gruppe\"><div class=\"stand-kopf\"><b>👥 Gruppenziel der Woche</b></div>" +
    "<p class=\"kleintext\" style=\"margin:0\">Diese Woche hat noch niemand gelernt. Mit deiner ersten Antwort startet das Ziel. Geschafft: +" + g.bonus + " Punkte für alle, die mitlernen.</p></div>";
  const proz = Math.min(100, Math.round(100 * g.stand / g.ziel));
  return "<div class=\"gruppe\"><div class=\"stand-kopf\"><b>👥 Gruppenziel der Woche</b><span class=\"kleintext\">" + zahl(g.stand) + " / " + zahl(g.ziel) + " Fragen" + (g.geschafft ? " · ✅ geschafft" : "") + "</span></div>" +
    "<div class=\"fortschritt\" role=\"progressbar\" aria-label=\"Gruppenziel der Woche\" aria-valuemin=\"0\" aria-valuemax=\"100\" aria-valuenow=\"" + proz + "\"><i style=\"width:" + proz + "%\"></i></div>" +
    "<p class=\"kleintext\" style=\"margin:0\">" + plural(g.dabei, "Person", "Personen") + " diese Woche dabei. " + (g.geschafft ? "Wer jetzt noch lernt, bekommt die +" + g.bonus + " Punkte auch." : "Wer anfängt zu lernen, macht das Ziel etwas größer. Geschafft: +" + g.bonus + " Punkte für alle, die diese Woche mitlernen.") + "</p></div>";
}

function toast(html) {
  let box = document.getElementById("toasts");
  if (!box) {
    box = document.createElement("div");
    box.id = "toasts"; box.className = "toasts";
    box.setAttribute("role", "status"); box.setAttribute("aria-live", "polite");
    document.body.appendChild(box);
  }
  const t = document.createElement("div");
  t.className = "toast"; t.innerHTML = html;
  box.appendChild(t);
  setTimeout(() => { t.classList.add("weg"); setTimeout(() => t.remove(), 400); }, 4500);
}

function spielHinweise(sp) {
  if (sp.zielErreicht) toast("✅ <b>Tagesziel geschafft!</b> +" + sp.bonus + " Punkte");
  if (sp.team) toast("👥 <b>Gruppenziel geschafft!</b> +" + sp.team + " Punkte");
  if (sp.levelAuf) toast("⭐ <b>Level " + sp.stand.level.level + "</b> erreicht!");
  (sp.neueAbzeichen || []).forEach(a => toast(esc(a.icon) + " Neues Abzeichen: <b>" + esc(a.name) + "</b>"));
}

function punkteHtml(sp) {
  const folge = sp.folge >= 3 ? "<span class=\"punkte folge\">🔥 " + sp.folge + " in Folge</span>" : "";
  if (sp.punkte > 0) return "<span class=\"punkte\">+" + sp.punkte + " Punkte" + (sp.korrektur ? ", Fehler ausgebügelt" : "") + "</span>" + folge;
  if (sp.schonGewertet) return "<span class=\"punkte leer\">heute schon gewertet</span>" + folge;
  return "";
}

// Antwort des Servers verbuchen. Im Prüfungsmodus wird nichts angezeigt, was die Lösung verrät.
function verarbeiteSpiel(s, q, sp) {
  spiel = sp.stand;
  if (!s) return;
  const r = s.runde;
  r.punkte += sp.punkte + sp.bonus + (sp.team || 0); r.bonus += sp.bonus; r.team += sp.team || 0;
  if (sp.levelAuf) r.level = sp.stand.level.level;
  r.abzeichen.push(...(sp.neueAbzeichen || []));
  if (s.modus !== "lernen") return;
  if (sitzung === s && s.liste[s.i] === q && s.phase === "fertig") {
    const b = document.querySelector("#auswertung .banner");
    if (b) b.insertAdjacentHTML("beforeend", punkteHtml(sp));
  }
  spielHinweise(sp);
}

function rundeHtml(s) {
  const r = s.runde;
  if (!spiel) return "";
  const lv = spiel.level, h = spiel.heute;
  const proz = lv.bis > lv.von ? Math.round(100 * (lv.xp - lv.von) / (lv.bis - lv.von)) : 100;
  return "<h2>Diese Runde: +" + zahl(r.punkte) + " Punkte</h2>" +
    (r.bonus || r.team ? "<p class=\"kleintext\" style=\"margin-top:-6px\">davon " + [r.bonus ? r.bonus + " Punkte Bonus fürs Tagesziel" : "", r.team ? r.team + " fürs Gruppenziel" : ""].filter(Boolean).join(" und ") + "</p>" : "") +
    (r.level ? "<p><b>⭐ Level " + r.level + " erreicht!</b></p>" : "") +
    (r.abzeichen.length ? "<ul class=\"abzeichen\">" + r.abzeichen.map(a => "<li class=\"hat\"><span class=\"symbol\" aria-hidden=\"true\">" + esc(a.icon) + "</span><span><b>" + esc(a.name) + "</b><small>" + esc(a.text) + "</small></span></li>").join("") + "</ul>" : "") +
    "<div class=\"stand-kopf\" style=\"margin-top:10px\"><span class=\"level\">Level " + lv.level + "</span><span class=\"kleintext\">noch " + zahl(lv.bis - lv.xp) + " Punkte bis Level " + (lv.level + 1) + "</span></div>" +
    "<div class=\"fortschritt\"><i style=\"width:" + proz + "%\"></i></div>" +
    "<p class=\"kleintext\" style=\"margin:0\">" + (h.geschafft ? "✅ Tagesziel für heute geschafft" : "Tagesziel: " + h.beantwortet + " von " + h.ziel + " Fragen") + " · 🔥 " + spiel.serie + " " + (spiel.serie === 1 ? "Tag" : "Tage") + " Lernserie · <a href=\"rangliste.php\">Rangliste</a></p>";
}

/* ---------- Startseite ---------- */
function zeigeStart() {
  sitzung = null;
  if (!faecher.length) {
    app.innerHTML = "<section class=\"card\"><h1>Willkommen</h1><p>Dir sind noch keine Fächer zugeordnet. Der Admin schaltet sie für dich frei.</p></section>";
    return;
  }
  const karten = faecher.map(tb => {
    const qs = aktiveFragen(tb), n = qs.length;
    const bearb = qs.filter(q => fortschritt[q.id]).length;
    const sub = n ? plural(n, "Frage", "Fragen") + " · " + bearb + " bearbeitet" : "noch keine Fragen";
    const f = qs.filter(istFaellig).length, k = klausurInfo(tb);
    const zusatz = [f ? "📅 " + f + " fällig" : "", k ? "🗓 Klausur " + inTagen(k.tage) : ""].filter(Boolean).join(" · ");
    return "<button class=\"tb\" data-tb=\"" + esc(tb) + "\"" + (n ? "" : " aria-disabled=\"true\"") + "><strong><span class=\"symbol\" aria-hidden=\"true\">" + symbol(tb) + "</span>" + esc(tb) + "</strong><span>" + sub + "</span>" + katZeile(tb, qs) + (zusatz ? "<span class=\"zusatz\">" + zusatz + "</span>" : "") + "</button>";
  }).join("");
  const entwuerfe = [...fragen.values()].some(q => q.status === "entwurf");
  app.innerHTML =
    (hinweis ? "<div class=\"banner bad\" role=\"status\">" + esc(hinweis) + "</div>" : "") +
    (entwuerfe ? "<div class=\"hinweis\">Fragen mit dem Hinweis „Entwurf“ sind noch nicht geprüft. Fehler bitte über „Frage melden“ mitteilen.</div>" : "") +
    heuteHtml() + standHtml() +
    "<h1 class=\"seitentitel\">Fach wählen</h1><div class=\"grid\">" + karten + "</div>" +
    "<section class=\"card\"><h2>Frage vorschlagen</h2><p class=\"kleintext\" style=\"margin-top:0\">Dir fehlt eine Frage? Frage und richtige Antwort genügen. Angenommene Vorschläge werden zu Quizfragen.</p>" +
    "<div class=\"zeile\"><button class=\"btn zweit\" id=\"vorschlagen\">Frage vorschlagen</button><button class=\"link\" id=\"meineV\">Meine Vorschläge</button></div></section>" +
    "<p class=\"fusstext\">Dein Lernfortschritt wird in deinem Konto gespeichert und gilt auf allen Geräten. <button class=\"link\" id=\"reset\">Fortschritt zurücksetzen</button></p>";
  hinweis = "";
  app.querySelectorAll(".tb").forEach(bt => bt.addEventListener("click", () => { if (bt.getAttribute("aria-disabled") !== "true") zeigeEinstellungen(bt.dataset.tb); }));
  const mix = document.getElementById("mix"), nurF = document.getElementById("nurFaellig"), hoch = document.getElementById("zielHoch");
  if (mix) mix.addEventListener("click", () => starteSitzung("", tagesmix(+mix.dataset.n, false), "lernen"));
  if (nurF) nurF.addEventListener("click", () => starteSitzung("", tagesmix(+nurF.dataset.n, true), "lernen"));
  if (hoch) hoch.addEventListener("click", () => {
    hoch.disabled = true;
    api("tagesziel", { ziel: +hoch.dataset.ziel }).then(r => { spiel = r.spiel || spiel; zeigeStart(); }, err => { hinweis = err.message; zeigeStart(); });
  });
  document.getElementById("vorschlagen").addEventListener("click", () => zeigeVorschlag(""));
  document.getElementById("meineV").addEventListener("click", () => zeigeVorschlag("", true));
  document.getElementById("reset").addEventListener("click", () => bestaetige("Deinen gesamten Lernfortschritt wirklich löschen? Punkte, Lernserie und Abzeichen bleiben erhalten.", "Löschen").then(ja => {
    if (!ja) return;
    api("zuruecksetzen", {}).then(() => { fortschritt = {}; wdh = {}; zeigeStart(); }, err => { hinweis = err.message; zeigeStart(); });
  }));
}

// Karte „Heute lernen“: fällige Wiederholungen, Tagesmix aus allen Fächern, Empfehlung zu Klausurterminen
function heuteHtml() {
  const alle = [...fragen.values()];
  if (!alle.length) return "";
  const faellig = alle.filter(istFaellig).length, neu = alle.filter(istNeu).length;
  const n = Math.min(mixGroesse(), alle.length), nf = Math.min(faellig, Math.max(20, mixGroesse()));
  return "<section class=\"card heute\"><h2>Heute lernen</h2><div class=\"stand-werte\">" +
    "<div><b>📅 " + zahl(faellig) + "</b><span>" + (faellig === 1 ? "Frage" : "Fragen") + " zur Wiederholung fällig</span></div>" +
    "<div><b>✨ " + zahl(neu) + "</b><span>noch nie bearbeitet</span></div></div>" +
    "<div class=\"zeile\" style=\"margin-top:12px\"><button class=\"btn\" id=\"mix\" data-n=\"" + n + "\">🔀 Tagesmix starten (" + n + ")</button>" +
    (faellig ? "<button class=\"btn zweit\" id=\"nurFaellig\" data-n=\"" + nf + "\">Nur fällige (" + nf + (faellig > nf ? " von " + zahl(faellig) : "") + ")</button>" : "") + "</div>" +
    "<p class=\"kleintext\" style=\"margin:10px 0 0\">" + (faellig ? "" : "Heute ist nichts fällig. ") +
    "Der Tagesmix nimmt zuerst fällige, dann neue Fragen aus allen deinen Fächern und mischt sie. Richtig beantwortete Fragen kommen nach 1, 3, 7, 14, 30 und 60 Tagen wieder, falsche und geratene schon am nächsten Tag.</p>" +
    empfehlungHtml() + "</section>";
}

// Empfehlung fürs Tagesziel aus den eigenen Klausurterminen
function empfehlungHtml() {
  const infos = faecher.map(tb => [tb, klausurInfo(tb)]).filter(([, k]) => k);
  if (!infos.length) return "";
  infos.sort((a, b) => a[1].tage - b[1].tage);
  const [tb, k] = infos[0];
  const summe = infos.reduce((n, [, i]) => n + i.proTag, 0);
  let h = "<p class=\"empfehlung\">" + symbol(tb) + " Nächste Klausur: <b>" + esc(tb) + " " + inTagen(k.tage) + "</b> (" + datumDe(k.datum) + "). ";
  if (k.tage === 0) return h + "Viel Erfolg!</p>";
  if (!summe) return h + "Alle Fragen deiner Klausurfächer sind gefestigt. Bleib mit den fälligen Wiederholungen dran.</p>";
  h += "Damit bis zu " + (infos.length > 1 ? "deinen Klausuren" : "deiner Klausur") + " alle Fragen gefestigt sind (dreimal mit Abstand richtig), brauchst du etwa <b>" + plural(summe, "Frage", "Fragen") + " pro Tag</b>.";
  const ziele = (spiel && spiel.tagesziele) || [];
  const vorschlag = ziele.find(z => z >= summe) || ziele[ziele.length - 1];
  if (spiel && vorschlag > spiel.heute.ziel) h += " <button type=\"button\" class=\"link\" id=\"zielHoch\" data-ziel=\"" + vorschlag + "\">Tagesziel von " + spiel.heute.ziel + " auf " + vorschlag + " erhöhen</button>";
  return h + "</p>";
}

/* ---------- Anzahl Fragen ---------- */
const ANZAHLEN = [5, 10, 20, 50, 100];

function anzahlHtml() {
  const g = String(speicher.get("anzahl", "10"));
  const eigen = /^\d+$/.test(g) && !ANZAHLEN.includes(+g) && g !== "0";
  const opts = ANZAHLEN.map(n => "<option value=\"" + n + "\"" + (g === String(n) ? " selected" : "") + ">" + n + "</option>").join("") +
    "<option value=\"0\"" + (g === "0" ? " selected" : "") + ">Alle</option><option value=\"eigen\"" + (eigen ? " selected" : "") + ">Eigene Zahl …</option>";
  return "<fieldset><legend><label for=\"anzahl\">Anzahl Fragen</label></legend><div class=\"zeile\"><select id=\"anzahl\" style=\"width:auto\">" + opts + "</select>" +
    "<input type=\"number\" id=\"anzahlEigen\" min=\"1\" max=\"9999\" step=\"1\" inputmode=\"numeric\" placeholder=\"z. B. 35\" aria-label=\"Eigene Anzahl Fragen\" style=\"width:8em\" value=\"" + (eigen ? esc(g) : "") + "\"" + (eigen ? "" : " hidden") + "></div></fieldset>";
}

function verdrahteAnzahl() {
  const sel = document.getElementById("anzahl"), ein = document.getElementById("anzahlEigen");
  sel.addEventListener("change", () => { ein.hidden = sel.value !== "eigen"; if (!ein.hidden) ein.focus(); });
}

// Gewählte Anzahl (0 = alle) oder null, wenn die eigene Zahl ungültig ist. Die Wahl wird gemerkt.
function liesAnzahl() {
  const sel = document.getElementById("anzahl");
  if (sel.value !== "eigen") { speicher.set("anzahl", sel.value); return +sel.value; }
  const n = Math.floor(+document.getElementById("anzahlEigen").value);
  if (!(n >= 1)) return null;
  speicher.set("anzahl", String(n));
  return n;
}

/* ---------- Einstellungen ---------- */
function zeigeEinstellungen(tb) {
  const qs = aktiveFragen(tb);
  const einheiten = [...new Set(qs.map(q => q.einheit))].sort((a, b) => a.localeCompare(b, "de", { numeric: true }));
  const nFalsch = qs.filter(q => fortschritt[q.id] && fortschritt[q.id].letzte === false).length;
  const nNeu = qs.filter(q => !fortschritt[q.id]).length;
  const nFaellig = qs.filter(istFaellig).length;
  const kq = qs.filter(imKatalog);
  const anz = (f) => "<span class=\"kleintext\" data-alle=\"" + qs.filter(f).length + "\" data-kat=\"" + kq.filter(f).length + "\">(" + qs.filter(f).length + ")</span>";
  app.innerHTML =
    "<p class=\"zeile\" style=\"justify-content:space-between\"><button class=\"link\" id=\"zurueck\">← Alle Fächer</button><button class=\"link\" id=\"vorschlagFach\">Frage zu diesem Fach vorschlagen</button></p>" +
    "<section class=\"card\"><h2><span class=\"symbol\" aria-hidden=\"true\">" + symbol(tb) + "</span> " + esc(tb) + "</h2>" + klausurHtml(tb, false) + "<form id=\"einst\">" +
    "<fieldset><legend>Einheiten</legend><p class=\"zeile kleintext\" style=\"margin:0 0 4px\"><button type=\"button\" class=\"link\" id=\"alleE\">alle</button><button type=\"button\" class=\"link\" id=\"keineE\">keine</button><span>Nichts angekreuzt = alle Einheiten</span></p>" + einheiten.map((e, i) =>
      "<label class=\"wahl\"><input type=\"checkbox\" name=\"einheit\" value=\"" + i + "\" checked><span>" + esc(e) + " " + anz(q => q.einheit === e) + "</span></label>").join("") + "</fieldset>" +
    "<fieldset><legend>Welche Fragen?</legend>" +
    "<label class=\"wahl\"><input type=\"radio\" name=\"auswahl\" value=\"alle\" checked><span>Alle</span></label>" +
    "<label class=\"wahl\"><input type=\"radio\" name=\"auswahl\" value=\"faellig\"" + (nFaellig ? "" : " disabled") + "><span>Heute zur Wiederholung fällig " + anz(istFaellig) + "</span></label>" +
    "<label class=\"wahl\"><input type=\"radio\" name=\"auswahl\" value=\"falsch\"" + (nFalsch ? "" : " disabled") + "><span>Zuletzt falsch beantwortet " + anz(q => fortschritt[q.id] && fortschritt[q.id].letzte === false) + "</span></label>" +
    "<label class=\"wahl\"><input type=\"radio\" name=\"auswahl\" value=\"neu\"" + (nNeu ? "" : " disabled") + "><span>Noch nie bearbeitet " + anz(q => !fortschritt[q.id]) + "</span></label></fieldset>" +
    katalogHtml(tb, qs) +
    "<fieldset><legend>Modus</legend>" +
    "<label class=\"wahl\"><input type=\"radio\" name=\"modus\" value=\"lernen\" checked><span><b>Lernmodus</b>: Auflösung und Erklärungen nach jeder Frage</span></label>" +
    "<label class=\"wahl\"><input type=\"radio\" name=\"modus\" value=\"pruefung\"><span><b>Prüfungsmodus</b>: Auswertung erst am Ende</span></label></fieldset>" +
    anzahlHtml() +
    "<p class=\"fehlerliste\" id=\"leer\" hidden style=\"padding:0\">Keine passenden Fragen. Bitte die Auswahl ändern.</p>" +
    "<div class=\"zeile rechts\"><button class=\"btn\" type=\"submit\">Los geht’s</button></div></form></section>";
  document.getElementById("zurueck").addEventListener("click", zeigeStart);
  document.getElementById("vorschlagFach").addEventListener("click", () => zeigeVorschlag(tb));
  const setzeAlle = v => app.querySelectorAll("input[name=einheit]").forEach(c => { c.checked = v; });
  document.getElementById("alleE").addEventListener("click", () => setzeAlle(true));
  document.getElementById("keineE").addEventListener("click", () => setzeAlle(false));
  const nurKat = app.querySelector("input[name=nurKatalog]");
  if (nurKat) nurKat.addEventListener("change", () => {
    app.querySelectorAll("#einst [data-kat]").forEach(z => { z.textContent = "(" + (nurKat.checked ? z.dataset.kat : z.dataset.alle) + ")"; });
    document.getElementById("leer").hidden = true;
  });
  app.querySelectorAll(".katliste [data-nr]").forEach(b => b.addEventListener("click", () => {
    const nr = b.dataset.nr, modus = new FormData(document.getElementById("einst")).get("modus");
    starteSitzung(tb, mischen(qs.filter(q => imKatalog(q) && q.katalog.includes(nr))), modus);
  }));
  verdrahteAnzahl();
  verdrahteKlausur(tb);
  document.getElementById("einst").addEventListener("submit", e => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const gewE = new Set(fd.getAll("einheit").map(i => einheiten[+i]));
    const auswahl = fd.get("auswahl"), modus = fd.get("modus"), anzahl = liesAnzahl();
    if (anzahl === null) {
      const l = document.getElementById("leer");
      l.textContent = "Bitte eine Anzahl ab 1 eingeben.";
      l.hidden = false; document.getElementById("anzahlEigen").focus(); return;
    }
    let pool = gewE.size ? qs.filter(q => gewE.has(q.einheit)) : qs;
    if (auswahl === "falsch") pool = pool.filter(q => fortschritt[q.id] && fortschritt[q.id].letzte === false);
    if (auswahl === "neu") pool = pool.filter(q => !fortschritt[q.id]);
    if (auswahl === "faellig") pool = pool.filter(istFaellig);
    if (fd.get("nurKatalog")) pool = pool.filter(imKatalog);
    if (!pool.length) {
      const l = document.getElementById("leer");
      l.textContent = "Keine passenden Fragen für diese Kombination aus Einheiten, „Welche Fragen?“" + (fd.get("nurKatalog") ? " und Lernkatalog" : "") + ". Bitte die Auswahl ändern.";
      l.hidden = false; return;
    }
    pool = mischen(pool);
    if (anzahl) pool = pool.slice(0, anzahl);
    starteSitzung(tb, pool, modus);
  });
}

/* ---------- Klausurtermin je Fach ---------- */
function klausurHtml(tb, offen) {
  const k = klausurInfo(tb);
  const kopf = k ? "🗓 Klausur " + inTagen(k.tage) + " (" + datumDe(k.datum) + ") · " + k.gefestigt + " von " + k.n + " Fragen gefestigt" +
    (k.tage > 0 ? (k.proTag ? " · etwa " + plural(k.proTag, "Frage", "Fragen") + " pro Tag" : "") : " · viel Erfolg!") : "🗓 Klausurtermin eintragen";
  return "<details class=\"klausur\" id=\"klausur\"" + (offen ? " open" : "") + "><summary>" + kopf + "</summary>" +
    "<div class=\"zeile\" style=\"margin-top:8px\"><label for=\"klausurDatum\" class=\"kleintext\">Klausur am</label>" +
    "<input type=\"date\" id=\"klausurDatum\" min=\"" + heute + "\" value=\"" + esc(klausuren[tb] || "") + "\" style=\"width:auto\">" +
    (klausuren[tb] ? "<button type=\"button\" class=\"link\" id=\"klausurWeg\">Termin entfernen</button>" : "") +
    "<span class=\"kleintext\" id=\"klausurOk\" role=\"status\"></span></div>" +
    "<p class=\"kleintext\" style=\"margin:6px 0 0\">Gefestigt heißt: dreimal mit Abstand richtig beantwortet. Aus dem Termin berechnet die App, wie viele Fragen du pro Tag brauchst. Den Termin siehst nur du.</p></details>";
}

function verdrahteKlausur(tb) {
  const feld = document.getElementById("klausurDatum"), weg = document.getElementById("klausurWeg"), ok = document.getElementById("klausurOk");
  const speichern = datum => {
    if (datum && !/^\d{4}-\d{2}-\d{2}$/.test(datum)) return;
    api("klausur", { fach: tb, datum }).then(r => {
      klausuren = r.klausuren || {};
      document.getElementById("klausur").outerHTML = klausurHtml(tb, true);
      verdrahteKlausur(tb);
      document.getElementById("klausurOk").textContent = datum ? "Gespeichert ✓" : "Entfernt ✓";
    }, err => { ok.textContent = err.message; });
  };
  feld.addEventListener("change", () => speichern(feld.value));
  if (weg) weg.addEventListener("click", () => speichern(""));
}

/* ---------- Fragen vorschlagen ---------- */
const V_STATUS = {
  offen: ["offen", ""],
  angenommen: ["angenommen, wird zur Quizfrage", "ok"],
  abgelehnt: ["abgelehnt", "bad"],
  im_quiz: ["im Quiz", "ok"]
};

function einheitenVon(tb) {
  return [...new Set(aktiveFragen(tb).map(q => q.einheit))].sort((a, b) => a.localeCompare(b, "de", { numeric: true }));
}

function zeigeVorschlag(tb, zurListe) {
  sitzung = null;
  const fach = faecher.includes(tb) ? tb : faecher[0];
  const einheitOptionen = f => "<option value=\"\">weiß nicht</option>" + einheitenVon(f).map(e => "<option>" + esc(e) + "</option>").join("");
  app.innerHTML =
    "<p><button class=\"link\" id=\"zurueck\">← Alle Fächer</button></p>" +
    "<section class=\"card\"><h2>Frage vorschlagen</h2>" +
    "<p class=\"kleintext\" style=\"margin-top:0\">Schreib die Frage und die richtige Antwort auf. Falsche Antwortmöglichkeiten und Erklärungen werden ergänzt. Vor der Aufnahme ins Quiz wird jeder Vorschlag mit den Folien abgeglichen.</p>" +
    "<form id=\"vForm\" class=\"formular\">" +
    "<label>Fach<select name=\"fach\">" + faecher.map(f => "<option" + (f === fach ? " selected" : "") + ">" + esc(f) + "</option>").join("") + "</select></label>" +
    "<label>Einheit <small>(optional)</small><select name=\"einheit\">" + einheitOptionen(fach) + "</select></label>" +
    "<label>Frage<textarea name=\"frage\" required minlength=\"10\" maxlength=\"1500\" placeholder=\"z. B. Welche Aufgabe hat das Controlling?\"></textarea></label>" +
    "<label>Richtige Antwort <small>(sind mehrere Antworten richtig: je Zeile eine)</small><textarea name=\"antwort\" required maxlength=\"1500\"></textarea></label>" +
    "<label>Quelle <small>(optional, z. B. „Folie 14“ oder „V03, Folie 14“)</small><input type=\"text\" name=\"quelle\" maxlength=\"200\"></label>" +
    "<label>Anmerkung <small>(optional, z. B. was man leicht verwechselt)</small><textarea name=\"anmerkung\" maxlength=\"1500\" style=\"min-height:64px\"></textarea></label>" +
    "<p id=\"vMeldung\" role=\"status\" style=\"margin:0\"></p>" +
    "<button class=\"btn\" type=\"submit\">Vorschlag senden</button></form></section>" +
    "<section class=\"card\" id=\"vBereich\"><h2>Meine Vorschläge</h2><div id=\"vListe\"><p class=\"kleintext\">Wird geladen …</p></div></section>";
  document.getElementById("zurueck").addEventListener("click", zeigeStart);
  const form = document.getElementById("vForm"), meldung = document.getElementById("vMeldung");
  form.fach.addEventListener("change", () => { form.einheit.innerHTML = einheitOptionen(form.fach.value); });
  form.addEventListener("submit", e => {
    e.preventDefault();
    const knopf = form.querySelector("button[type=submit]");
    const daten = {};
    ["fach", "einheit", "frage", "antwort", "quelle", "anmerkung"].forEach(k => { daten[k] = form[k].value; });
    knopf.disabled = true;
    api("vorschlagen", daten).then(() => {
      ["frage", "antwort", "quelle", "anmerkung"].forEach(k => { form[k].value = ""; });
      meldung.className = "erfolg";
      meldung.textContent = "Danke! Dein Vorschlag ist eingegangen.";
      ladeVorschlaege();
    }, err => {
      meldung.className = "fehlerliste";
      meldung.textContent = err.message;
    }).finally(() => { knopf.disabled = false; });
  });
  ladeVorschlaege();
  if (zurListe) document.getElementById("vBereich").scrollIntoView();
  else window.scrollTo(0, 0);
}

function ladeVorschlaege() {
  const ziel = document.getElementById("vListe");
  api("vorschlaege").then(d => {
    if (!document.body.contains(ziel)) return;
    const liste = d.vorschlaege || [];
    ziel.innerHTML = liste.length ? "<ul class=\"liste\">" + liste.map(v => {
      const st = V_STATUS[v.status] || [v.status, ""];
      return "<li><div class=\"meta\" style=\"margin-bottom:4px\"><span class=\"badge " + st[1] + "\">" + esc(st[0]) + "</span><span class=\"kleintext\">" + esc(v.fach) + (v.einheit ? " · " + esc(v.einheit) : "") + " · " + esc(v.datum) + "</span></div>" +
        "<b>" + esc(v.frage) + "</b><p class=\"kleintext\" style=\"margin:2px 0 0;white-space:pre-wrap\">" + esc(v.antwort) + "</p>" +
        (v.status === "abgelehnt" && v.begruendung ? "<p class=\"kleintext\" style=\"margin:4px 0 0\">Begründung: " + esc(v.begruendung) + "</p>" : "") + "</li>";
    }).join("") + "</ul>" : "<p class=\"kleintext\">Du hast noch keine Fragen vorgeschlagen.</p>";
  }, err => { ziel.innerHTML = "<p class=\"fehlerliste\" style=\"padding:0\">" + esc(err.message) + "</p>"; });
}

/* ---------- Quiz ---------- */
// Welche Antwortoptionen in welcher Reihenfolge erscheinen.
// - Hat die Frage "zeigen", erscheinen alle richtigen und zufällig gewählte falsche,
//   bevorzugt solche, die beim letzten Mal nicht dabei waren.
// - Die richtigen stehen möglichst nicht an denselben Stellen wie beim letzten Mal.
// zuletzt: Fragen-ID → zuletzt gezeigte Reihenfolge (Indizes), wird im Browser gemerkt.
function ordnung(q, zuletzt) {
  const alle = q.optionen.map((_, k) => k);
  const vorher = Array.isArray(zuletzt[q.id]) ? zuletzt[q.id].filter(k => k < alle.length) : null;
  let auswahl = alle;
  if (q.zeigen && q.zeigen < alle.length) {
    const richtige = alle.filter(k => q.optionen[k].korrekt);
    const warDa = new Set(vorher || []);
    const falsche = mischen(alle.filter(k => !q.optionen[k].korrekt)).sort((a, b) => warDa.has(a) - warDa.has(b));
    auswahl = richtige.concat(falsche.slice(0, Math.max(1, q.zeigen - richtige.length)));
  }
  const stellen = o => o.map((k, i) => q.optionen[k].korrekt ? i : -1).filter(i => i >= 0).join(",");
  const alt = vorher && vorher.length === auswahl.length ? stellen(vorher) : null;
  let o = mischen(auswahl);
  for (let i = 0; i < 30 && alt !== null && stellen(o) === alt; i++) o = mischen(auswahl);
  zuletzt[q.id] = o;
  return o;
}

// tb: Fach, oder "" für eine gemischte Runde aus mehreren Fächern
function starteSitzung(tb, liste, modus) {
  if (!liste.length) { hinweis = "Keine passenden Fragen gefunden."; zeigeStart(); return; }
  sitzung = { tb, titel: tb || "Tagesmix", sym: tb ? symbol(tb) : "🔀", modus, liste, i: 0, antworten: [], reihenfolge: new Map(), ausstehend: [], runde: { punkte: 0, bonus: 0, team: 0, level: 0, abzeichen: [] } };
  const zuletzt = speicher.get("zuletzt", {});
  liste.forEach(q => sitzung.reihenfolge.set(q.id, ordnung(q, zuletzt)));
  speicher.set("zuletzt", zuletzt);
  zeigeFrage();
}

function zeigeFrage() {
  const s = sitzung, q = s.liste[s.i];
  s.gew = new Set(); s.phase = "antworten";
  const letzte = s.i === s.liste.length - 1;
  app.innerHTML =
    "<div class=\"zeile\" style=\"justify-content:space-between\"><button class=\"link\" id=\"abbruch\">← Abbrechen</button><span class=\"kleintext\">Frage " + (s.i + 1) + " von " + s.liste.length + " · " + (s.modus === "lernen" ? "Lernmodus" : "Prüfungsmodus") + "</span></div>" +
    "<div class=\"fortschritt\" role=\"progressbar\" aria-valuemin=\"0\" aria-valuemax=\"" + s.liste.length + "\" aria-valuenow=\"" + s.i + "\"><i style=\"width:" + (100 * s.i / s.liste.length) + "%\"></i></div>" +
    "<section class=\"card\"><p class=\"fachkopf\"><span class=\"symbol\" aria-hidden=\"true\">" + symbol(q.teilbereich) + "</span>" + esc(q.teilbereich) + (s.tb ? "" : "<span class=\"badge\">Tagesmix</span>") + "</p>" + metaHtml(q) +
    "<p class=\"frage\" id=\"fragetext\">" + esc(q.frage) + "</p><div id=\"auswertung\"></div>" +
    "<p class=\"typhinweis\">" + (q.typ === "multi" ? "Mehrere Antworten können richtig sein." : "Genau eine Antwort ist richtig.") + "</p>" +
    "<div id=\"optionen\"><ul class=\"opts " + q.typ + "\" role=\"" + (q.typ === "multi" ? "group" : "radiogroup") + "\" aria-labelledby=\"fragetext\">" +
    s.reihenfolge.get(q.id).map(k => "<li><button class=\"opt\" role=\"" + (q.typ === "multi" ? "checkbox" : "radio") + "\" aria-checked=\"false\" data-k=\"" + k + "\"><span class=\"mark\" aria-hidden=\"true\"></span><span>" + esc(q.optionen[k].text) + "</span></button></li>").join("") + "</ul></div>" +
    "<div id=\"quelle\"></div>" +
    "<details class=\"melden\"><summary>Frage melden (Fehler, unklar, veraltet)</summary><textarea id=\"meldText\" maxlength=\"2000\" placeholder=\"Was stimmt nicht? Z. B. „Option 2 ist laut Skript auch richtig“\"></textarea><button class=\"btn zweit\" id=\"meldSenden\">Meldung senden</button> <span id=\"meldOk\" class=\"kleintext\" role=\"status\"></span></details>" +
    "</section>" +
    "<div class=\"aktionen\"><span class=\"sicherfrage\" id=\"sicherFrage\">" + (s.modus === "lernen" ? "Wie sicher bist du?" : letzte ? "Wie sicher? Dann abgeben" : "Wie sicher? Dann weiter") + "</span>" +
    "<button class=\"btn zweit\" id=\"geraten\" disabled title=\"Taste G\">🤔 Geraten</button><button class=\"btn\" id=\"haupt\" disabled title=\"Eingabetaste\">✓ Sicher</button></div>";

  document.getElementById("abbruch").addEventListener("click", () => {
    if (!s.antworten.length) { zeigeStart(); return; }
    bestaetige("Sitzung abbrechen? Bereits beantwortete Fragen bleiben im Fortschritt gespeichert.", "Abbrechen").then(ja => { if (ja) zeigeStart(); });
  });
  app.querySelectorAll("button.opt").forEach(b => b.addEventListener("click", () => waehle(+b.dataset.k)));
  document.getElementById("haupt").addEventListener("click", () => hauptAktion(true));
  document.getElementById("geraten").addEventListener("click", () => hauptAktion(false));
  const senden = document.getElementById("meldSenden"), ok = document.getElementById("meldOk");
  senden.addEventListener("click", () => {
    const feld = document.getElementById("meldText"), t = feld.value.trim();
    if (!t) { ok.textContent = "Bitte kurz beschreiben, was nicht stimmt."; return; }
    senden.disabled = true;
    api("melden", { id: q.id, text: t }).then(() => {
      feld.value = "";
      ok.textContent = "Danke! Die Meldung ist beim Admin angekommen.";
    }, err => { ok.textContent = "Nicht gesendet: " + err.message; }).finally(() => { senden.disabled = false; });
  });
}

function waehle(k) {
  const s = sitzung, q = s.liste[s.i];
  if (s.phase !== "antworten") return;
  if (q.typ === "single") s.gew = new Set([k]);
  else if (s.gew.has(k)) s.gew.delete(k); else s.gew.add(k);
  app.querySelectorAll("button.opt").forEach(b => b.setAttribute("aria-checked", String(s.gew.has(+b.dataset.k))));
  document.getElementById("haupt").disabled = s.gew.size === 0;
  document.getElementById("geraten").disabled = s.gew.size === 0;
}

function weiter() {
  const s = sitzung;
  if (s.i === s.liste.length - 1) zeigeErgebnis();
  else { s.i++; zeigeFrage(); window.scrollTo(0, 0); }
}

// sicher: true = „Sicher“, false = „Geraten“. Geratene Fragen kommen früher wieder.
function hauptAktion(sicher) {
  const s = sitzung, q = s.liste[s.i], h = document.getElementById("haupt");
  if (s.phase === "fertig") { weiter(); return; }
  if (!s.gew.size) return;
  const richtig = istRichtig(q, s.gew);
  s.antworten.push({ q, gew: new Set(s.gew), richtig, sicher });
  speichereErgebnis(q, s.gew, richtig, sicher);
  if (s.modus !== "lernen") { weiter(); return; }
  const a = auswertung(q, s.gew, sicher);
  document.getElementById("optionen").innerHTML = feedbackHtml(q, s.reihenfolge.get(q.id), s.gew);
  document.getElementById("auswertung").innerHTML = "<div class=\"banner " + a.cls + "\" role=\"status\">" + esc(a.text) + "</div>" +
    (!richtig && sicher ? "<p class=\"hinweis\">Lies die Erklärungen genau: Irrtümer, bei denen man sich sicher war, merkt man sich danach besonders gut.</p>" : "");
  ["geraten", "sicherFrage"].forEach(id => { const el = document.getElementById(id); if (el) el.remove(); });
  document.getElementById("quelle").innerHTML = quelleHtml(q);
  s.phase = "fertig";
  h.textContent = s.i === s.liste.length - 1 ? "Zum Ergebnis" : "Nächste Frage";
  h.focus();
}

/* ---------- Ergebnis ---------- */
function zeigeErgebnis() {
  const s = sitzung, n = s.antworten.length, r = s.antworten.filter(a => a.richtig).length;
  const proz = Math.round(100 * r / n);
  const nochmal = s.antworten.filter(a => !a.richtig || a.sicher === false).map(a => a.q);
  const mitGeraten = s.antworten.some(a => a.richtig && a.sicher === false);
  const sich = s.antworten.filter(a => a.sicher !== false), ger = s.antworten.filter(a => a.sicher === false);
  const irrtum = sich.filter(a => !a.richtig).length;
  app.innerHTML =
    "<section class=\"card\"><p class=\"kleintext\">" + s.sym + " " + esc(s.titel) + " · " + (s.modus === "lernen" ? "Lernmodus" : "Prüfungsmodus") + "</p>" +
    "<p class=\"score\">" + r + " / " + n + "</p><p class=\"sub\">" + proz + " % richtig" + (proz >= 80 ? ". Sehr gut!" : proz >= 50 ? ". Weiter so!" : ". Die falsch beantworteten Fragen lohnen eine Wiederholung.") + "</p>" +
    "<p class=\"kleintext kalibrierung\">Sicher: " + sich.filter(a => a.richtig).length + " von " + sich.length + " richtig · Geraten: " + ger.filter(a => a.richtig).length + " von " + ger.length + " richtig</p>" +
    (irrtum ? "<p class=\"hinweis\" style=\"margin:8px 0 0\">⚠ " + plural(irrtum, "Frage", "Fragen") + " falsch, obwohl du sicher warst. Schau dir dort die Erklärungen an: Solche Irrtümer merkt man sich danach besonders gut.</p>" : "") +
    "<div class=\"zeile\" style=\"margin-top:14px\">" + (nochmal.length ? "<button class=\"btn\" id=\"wdh\">" + (mitGeraten ? "Falsche und geratene" : "Falsche") + " wiederholen (" + nochmal.length + ")</button>" : "") + "<button class=\"btn zweit\" id=\"start\">Zur Übersicht</button></div></section>" +
    "<section class=\"card runde\" id=\"runde\" aria-live=\"polite\"><p class=\"kleintext\" style=\"margin:0\">Punkte werden berechnet …</p></section>" +
    "<section class=\"card\"><h2>Alle Fragen dieser Runde</h2><ul class=\"liste\">" +
    s.antworten.map(a => "<li><details><summary><span class=\"icon " + (a.richtig ? "ok\" aria-label=\"richtig\">✓" : "bad\" aria-label=\"falsch\">✗") + "</span><span>" +
      (s.tb ? "" : "<span aria-hidden=\"true\">" + symbol(a.q.teilbereich) + "</span> ") + esc(a.q.frage) +
      (a.sicher === false ? " <span class=\"badge\">🤔 geraten</span>" : !a.richtig ? " <span class=\"badge warn\">sicher, aber falsch</span>" : "") + "</span></summary>" +
      feedbackHtml(a.q, s.reihenfolge.get(a.q.id), a.gew) + quelleHtml(a.q) + "</details></li>").join("") +
    "</ul></section>";
  document.getElementById("start").addEventListener("click", zeigeStart);
  const w = document.getElementById("wdh");
  if (w) w.addEventListener("click", () => starteSitzung(s.tb, mischen(nochmal), "lernen"));
  Promise.allSettled(s.ausstehend).then(() => {
    const el = document.getElementById("runde");
    if (!el || sitzung !== s) return;
    const html = rundeHtml(s);
    if (html) el.innerHTML = html; else el.remove();
  });
  window.scrollTo(0, 0);
}

/* ---------- Tastatur ---------- */
document.addEventListener("keydown", e => {
  if (!sitzung || !document.getElementById("haupt") || document.querySelector(".overlay")) return;
  const tag = (e.target.tagName || "").toLowerCase();
  if (tag === "textarea" || tag === "input" || tag === "select") return;
  if (e.ctrlKey || e.metaKey || e.altKey) return;
  // preventDefault: Sonst löst dieselbe Taste den Knopf, der danach den Fokus bekommt, gleich noch einmal aus
  if (/^[1-6]$/.test(e.key)) {
    const b = app.querySelectorAll("button.opt")[+e.key - 1];
    if (b) { e.preventDefault(); waehle(+b.dataset.k); }
  } else if (e.key === "g" || e.key === "G") {
    const g = document.getElementById("geraten");
    if (g && !g.disabled) { e.preventDefault(); g.click(); }
  } else if (e.key === "Enter" && tag !== "button" && tag !== "summary") {
    const h = document.getElementById("haupt");
    if (h && !h.disabled) { e.preventDefault(); h.click(); }
  }
});

/* ---------- Start ---------- */
api("start").then(d => {
  csrf = d.csrf || csrf;
  faecher = d.faecher || [];
  kataloge = d.kataloge && typeof d.kataloge === "object" ? d.kataloge : {};
  symbole = d.symbole && typeof d.symbole === "object" ? d.symbole : {};
  spiel = d.spiel || null;
  wdh = d.wiederholung && typeof d.wiederholung === "object" ? d.wiederholung : {};
  klausuren = d.klausuren && typeof d.klausuren === "object" ? d.klausuren : {};
  if (/^\d{4}-\d{2}-\d{2}$/.test(d.heute || "")) heute = d.heute;
  if (d.gefestigt) gefestigtAb = d.gefestigt;
  (d.fragen || []).forEach(q => fragen.set(q.id, q));
  fortschritt = d.fortschritt || {};
  zeigeStart();
  if (d.teamBonus) toast("👥 <b>Gruppenziel geschafft!</b> +" + d.teamBonus + " Punkte für dich");
  (d.neueAbzeichen || []).forEach(a => toast(esc(a.icon) + " Neues Abzeichen: <b>" + esc(a.name) + "</b>"));
}, err => {
  app.innerHTML = "<div class=\"banner bad\" role=\"alert\">Fragen konnten nicht geladen werden: " + esc(err.message) + "</div>";
});
})();
