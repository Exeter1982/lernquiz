/* Lernquiz: kleine Helfer für den Admin-Bereich */
(() => {
"use strict";
// Sicherheitsabfrage vor Sperren, Entfernen, Löschen
document.querySelectorAll("form[data-bestaetigen]").forEach(f => f.addEventListener("submit", e => {
  if (!window.confirm(f.dataset.bestaetigen)) e.preventDefault();
}));

// Link kopieren
document.querySelectorAll("[data-kopieren]").forEach(b => b.addEventListener("click", () => {
  const feld = document.getElementById(b.dataset.kopieren), text = b.textContent;
  const fertig = t => { b.textContent = t; setTimeout(() => { b.textContent = text; }, 2500); };
  const markieren = () => { feld.focus(); feld.select(); fertig("Markiert, bitte kopieren"); };
  if (navigator.clipboard) navigator.clipboard.writeText(feld.value).then(() => fertig("Kopiert ✓"), markieren);
  else markieren();
}));

// Nutzer suchen
const suche = document.getElementById("nutzerSuche");
if (suche) suche.addEventListener("input", () => {
  const s = suche.value.trim().toLowerCase();
  document.querySelectorAll(".nutzer[data-suche]").forEach(n => { n.hidden = s !== "" && !n.dataset.suche.includes(s); });
});

// Fragen: alle wählen
const alle = document.getElementById("alleWaehlen");
if (alle) alle.addEventListener("change", () => {
  document.querySelectorAll("input[name='ausw[]']").forEach(c => { c.checked = alle.checked; });
});

// Fachwechsel im Filter: Einheit zurücksetzen und sofort anzeigen
document.querySelectorAll("select[data-absenden]").forEach(s => s.addEventListener("change", () => {
  const f = s.form, e = f.querySelector("select[name=einheit]");
  if (e) e.value = "";
  f.submit();
}));
})();
