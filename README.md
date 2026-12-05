# Lernquiz Oecotrophologie

Multiple-Choice-Training nach Teilbereichen, erzeugt aus Vorlesungsmaterial. Alles andere
(offene Fragen, Rechenwege ausformulieren) wird außerhalb der App erarbeitet.

## Inhalt

| Pfad | Inhalt |
|---|---|
| `prototyp/index.html` | Prototyp: eine einzige Datei, läuft im Browser ohne Internet. Fragen sind eingebettet. |
| `web/` | Webversion mit Benutzerbereich für sr-gesundheit.de (PHP + MySQL) |
| `fragen/*.json` | Die Fragen, eine Datei pro Vorlesung bzw. Material |
| `kataloge/*.json` | Lernkataloge der Fächer: nur Nummern und eigene Kurztitel, nicht der Wortlaut |
| `format/fragenformat.schema.json` | Technische Beschreibung des Fragenformats (Version 1) |
| `prompt/PROMPT-VORLAGE.md` | Regeln für die Fragen und Prüf-Prompt (automatisch erzeugt) |
| `quellen.json` | Welche Materialien schon verarbeitet wurden |
| `werkzeuge/pruefe_fragen.py` | Prüft alle Fragendateien |
| `werkzeuge/baue_app.py` | Prüft die Fragen, baut Prototyp und Webversion, erneuert die Prompt-Vorlage |
| `werkzeuge/ergaenze_optionen.py` | Ergänzt bestehende Fragen um zusätzliche falsche Optionen (Feld `zeigen`) |
| `werkzeuge/uebernehme_freigaben.py` | Übernimmt die Freigaben aus dem Admin-Bereich ins Repository |
| `.github/workflows/deploy.yml` | Lädt `web/` nach jedem Push automatisch auf den Webspace |
| `werkzeuge/einstellungen.json` | OneDrive-Ordner, Zuordnung Ordner → Teilbereich, Artefakt, ID-Kürzel |
| `.claude/skills/neue-fragen/` | Ablauf für Claude Code: `/neue-fragen` |
| `.claude/skills/vorschlaege/` | Ablauf für Claude Code: `/vorschlaege` (Fragenvorschläge der Nutzer einarbeiten) |
| `.claude/skills/lernkatalog/` | Ablauf für Claude Code: `/lernkatalog` (Lernkatalog eines Fachs einbauen) |

## Neue Fragen

**Automatisch:** In Claude Code (Sitzung mit diesem Repository und dem Microsoft-365-Connector für OneDrive) `/neue-fragen` eingeben.
Claude zeigt neues Material aus dem OneDrive-Ordner „FH“. Du wählst aus. Dann erzeugt Claude die Fragen,
prüft sie, baut die App neu und veröffentlicht sie.

**Von Hand:** In der App „Neue Fragen von Hand mit KI erzeugen“ aufklappen und den drei Schritten folgen.

## Lernkatalog

Hat ein Fach einen Lern- oder Fragenkatalog, gibt es dazu eine Datei `kataloge/<kürzel>.json` mit den
Katalognummern und eigenen Kurztiteln. Jede Frage nennt im Feld `katalog` die Nummern, die sie abdeckt.

- **In der App:** Fach wählen → „Nur Fragen aus dem Lernkatalog“. Die Katalogliste darunter zeigt je Nummer,
  wie viele Fragen es gibt und wie viele du zuletzt richtig hattest. Mit „üben“ startest du nur diese Nummer.
  Jede Katalogfrage trägt das Abzeichen „Lernkatalog Nr. …“.
- **Admin:** Die Übersicht zeigt je Fach, wie viele Katalognummern Fragen haben. Unter *Fragen* lässt sich
  nach Lernkatalog filtern.
- **Neuen Katalog einbauen:** In Claude Code `/lernkatalog <Fach>` eingeben. Claude legt die Nummernliste an,
  ordnet die vorhandenen Fragen zu und schreibt Fragen für die Lücken (`fragen/<kürzel>_katalog.json`).
- **Stand:** Lebensmittellehre (pflanzlich), Fragenkatalog Modul G01/LB01: 78 von 78 abfragbaren Nummern
  haben Fragen (Nr. 9 ist eine Datenbankübung und nicht als Multiple Choice abfragbar).

## Fragenformat in Kürze

- `typ`: `single` (genau eine Option richtig) oder `multi` (mindestens eine richtig und eine falsch).
  Bewertung bei `multi`: alles oder nichts.
- Pflichtfelder jeder Frage:
  - `id`: bleibt für immer gleich, nie wiederverwenden
  - `einheit`, `frage`
  - `optionen`: 2–6 (mit `zeigen` bis 10), jede mit `text`, `korrekt` und `erklaerung`
  - `schwierigkeit` (1–3), `niveau` (wissen/verstehen/anwenden)
  - `quelle`: aufgedruckte Foliennummer
  - `beleg` (material/fachwissen/aufzeichnung), `status` (entwurf/geprueft/verworfen), `version`
- **Fragen aus eigenen Vorlesungsaufzeichnungen** (Mitschrift, Aufarbeitung, wenn die Folien nicht nutzbar sind):
  `beleg: "aufzeichnung"`, `quelle` nennt Aufzeichnung und Abschnitt. Quiz und Prüfseite zeigen dazu
  „📝 Aus Vorlesungsaufzeichnungen, keine offiziellen Unterlagen“. Die Aufzeichnungen selbst kommen nicht ins
  Repository. Stand: Kommunizieren und Beraten V1–V4 (`fragen/kub_aufzeichnungen.json`).
- Optional: `katalog` (Nummern im Lernkatalog des Fachs), `vorschlag` (Nummer eines Nutzervorschlags), `anmerkung`,
  `zeigen` (siehe unten; der Prüfer warnt, wenn es fehlt).
- Die App mischt die Reihenfolge der Optionen bei jedem Durchgang neu. Die richtige Antwort steht dabei nie an derselben
  Stelle wie beim letzten Mal. Optionen dürfen sich deshalb nicht aufeinander beziehen.
- **Wechselnde falsche Antworten:** Hat eine Frage mehr Optionen als `zeigen`, zeigt die App jedes Mal alle richtigen
  und zufällig gewählte falsche, bevorzugt solche, die beim letzten Mal nicht dran waren. Das gilt für alle Fragen,
  auch für neue und für übernommene Vorschläge: bei `single` 6 falsche Optionen und `zeigen: 4`, bei `multi`
  2 falsche zusätzlich und `zeigen` = Zahl pro Durchgang. Gibt es keine sinnvollen weiteren falschen Optionen
  (z. B. nur drei Kategorien), steht `zeigen` auf der Zahl der Optionen: Dann bleiben sie bewusst fest.
  `python3 werkzeuge/pruefe_fragen.py` warnt bei jeder Frage ohne `zeigen`. Bestehende Fragen ergänzt
  `werkzeuge/ergaenze_optionen.py` (Eingabe: `{"<ID>": [{"text": …, "erklaerung": …}, …]}`; setzt `zeigen`,
  `version` + 1 und `status: "entwurf"`). Die Auswertung auf dem Server bleibt gleich, weil alle richtigen
  Optionen immer angezeigt werden.
- Korrektur einer Frage: `version` + 1. Entfallene Fragen: `status: "verworfen"`, nicht löschen.

## Befehle

```bash
python3 werkzeuge/pruefe_fragen.py   # nur prüfen
python3 werkzeuge/pruefe_fragen.py --abdeckung   # welche Lernkatalog-Nummern haben Fragen?
python3 werkzeuge/baue_app.py        # prüfen, Prototyp und Webversion bauen, Prompt-Vorlage erneuern
python3 werkzeuge/ergaenze_optionen.py ergaenzung.json --trocken   # zusätzliche falsche Optionen (Probelauf)
python3 werkzeuge/uebernehme_freigaben.py lernquiz-freigaben-JJJJ-MM-TT.json   # Freigaben ins Repository
```

## Webversion auf sr-gesundheit.de

Ordner `web/`: PHP 8.1 oder neuer, MySQL/MariaDB. Läuft z. B. unter `https://sr-gesundheit.de/lernquiz/`.

**So funktioniert der Zugang**

- **Nur auf Einladung.** Du trägst im Admin-Bereich Mailadressen ein (beliebige Adressen). Andere können sich
  nicht anmelden, es gibt keine Registrierung.
- **Einladungslink.** Zu jeder Adresse entsteht ein Link, mit dem die Person ihr Passwort festlegt.
  - Du kopierst ihn und gibst ihn weiter, oder die App mailt ihn (wenn `mail_aktiv` an ist).
  - Gültig 14 Tage, nur einmal benutzbar.
  - Passwort vergessen: Im Admin-Bereich einen neuen Link erzeugen.
- **Lerngruppe = Fach.** Du weist jeder Adresse beliebig viele Fächer zu. Jede Person sieht nur ihre Fächer.
- **Sperren oder Entfernen** wirkt sofort, auch bei gerade angemeldeten Personen.
- **Lernfortschritt** liegt im Konto und gilt auf allen Geräten.

**Admin-Bereich** (oben im Menü, nur für dich)

- *Übersicht:* Zahlen, Einstellung „Entwürfe für Nutzer sichtbar“, Freigaben herunterladen.
- *Nutzer:* einladen, Fächer zuweisen, Prüfer einsetzen, Links erzeugen, sperren, entfernen.
- *Fragen:* je Fach und Einheit prüfen, freigeben oder verwerfen.
  - Eine Freigabe gilt für genau eine Version einer Frage.
  - Wird eine Frage korrigiert (`version` + 1), ist sie wieder Entwurf.
- *Meldungen:* Fehlermeldungen der Nutzer, mit Link zur Frage. Als erledigt markieren.
- *Vorschläge:* Fragen, die Nutzer vorschlagen (siehe unten).

**Prüfer (Co-Admins)**

Mitstudierende, die sich in einem Fach gut auskennen, können die Fragen dieses Fachs prüfen und freigeben.

- **Einsetzen:** *Nutzer* → bei der Person „Als Prüfer einsetzen“ → Fächer anhaken → speichern.
  - Die Person braucht ein Konto (vorher einladen).
  - Die Prüf-Fächer bekommt sie automatisch auch als Lernfächer.
  - Wieder entfernen: alle Haken raus und speichern.
- **Was Prüfer sehen:** oben im Menü „Prüfen“. Die Seite zeigt nur ihre Fächer, mit allen Antworten, Lösungen,
  Erklärungen und der Folie (Quelle). Dazu den Stand „x von y freigegeben“ und offene Meldungen zur Frage
  (ohne Namen).
- **Was Prüfer dürfen:**
  - einzelne Fragen freigeben und eine Freigabe zurücknehmen;
  - Fehler melden (landet bei dir unter *Meldungen*, mit dem Zeichen „Prüfer“).
- **Was nur du darfst:** verwerfen, Sammelaktionen, Nutzer, Meldungen bearbeiten, Vorschläge, Einstellungen,
  Freigaben herunterladen.
- **Im Quiz** sehen Prüfer in ihren Fächern auch Entwürfe, selbst wenn „Entwürfe für Nutzer sichtbar“ aus ist.
- **Wer hat freigegeben?** Du siehst unter *Fragen* bei jeder Frage, wer sie wann freigegeben hat, und unter
  *Nutzer*, wie viele Freigaben jemand hat. Prüfer sehen nur „von dir“, „vom Admin“ oder „von einem anderen
  Prüfer“. Die Übersicht zeigt die Zahl der Prüfer je Fach.
- **Export:** Die heruntergeladenen Freigaben enthalten weiter keine Namen, nur Frage, Version, Status und Datum.
- **Datenschutz:** Neu gespeichert wird, wer wann welche Frage freigegeben, zurückgenommen oder verworfen hat,
  und wer in welchem Fach prüft. Das gehört in die Datenschutzerklärung (Abschnitt Lernquiz).

**Punkte, Level und Rangliste**

- **Punkte:** Der Server wertet jede Antwort selbst aus (die App schickt nur die gewählten Optionen).
  Richtig: 10 / 15 / 20 Punkte je nach Schwierigkeit. Pro Frage und Tag zählt die erste richtige Antwort.
  War die letzte Antwort auf eine Frage falsch und ist sie jetzt richtig: +5. Tagesziel geschafft: +50.
- **Level** aus allen Punkten (Level 2 ab 100, 3 ab 300, 4 ab 600, 5 ab 1.000 …).
- **Tagesziel** (5–100 Fragen, Standard 10) und **Lernserie** (Tage in Folge mit geschafftem Tagesziel).
- **Abzeichen** für Ausdauer, richtige Antworten in Folge, Lernserie, Level, gemeisterte Fächer und Lernkataloge
  und angenommene Fragenvorschläge.
- **Rangliste** (Seite „Rangliste“): freiwillig, mit selbst gewähltem Spielnamen. Andere sehen nur Spielname,
  Level und Punkte. Wertung für diese Woche (ab Montag neu), diesen Monat oder gesamt, für alle Fächer oder ein Fach.
- **Prüfungsmodus:** Punkte erscheinen erst in der Auswertung, damit nichts die Lösung verrät.
- **Admin:** Unter *Nutzer* stehen Punkte und Spielname. Dort lässt sich jemand aus der Rangliste nehmen
  (z. B. bei unpassendem Spielnamen) oder Punkte zurücksetzen.
- **Datenschutz:** Die Rangliste verarbeitet Spielname, Punkte und Lernaktivität je Tag. Das gehört in die
  Datenschutzerklärung (Abschnitt Lernquiz).

**Lernhilfen: Wiederholung, Sicherheit, Klausur, Gruppenziel, Erinnerung**

- **„Heute lernen“** (oben auf der Startseite): Fragen, die heute zur Wiederholung fällig sind, und der
  **Tagesmix**. Er nimmt zuerst fällige, dann neue Fragen aus allen eigenen Fächern und mischt sie.
- **Verteiltes Wiederholen:** Richtig und sicher beantwortet, kommt eine Frage nach 1, 3, 7, 14, 30 und
  60 Tagen wieder. Falsch oder geraten: am nächsten Tag. Wer eine Frage vor ihrem Termin richtig beantwortet,
  ändert den Plan nicht. Nach drei richtigen Antworten mit Abstand gilt eine Frage als **gefestigt**.
  Bisher beantwortete Fragen werden beim ersten Start übernommen (fällig am Tag nach der letzten Antwort).
- **Sicher oder geraten:** Statt „Antwort prüfen“ gibt es zwei Knöpfe, „🤔 Geraten“ (Taste G) und
  „✓ Sicher“ (Eingabetaste). Punkte gibt es für beides gleich. Falsch, obwohl sicher: Die App weist auf die
  Erklärungen hin. Die Auswertung zeigt, wie oft „sicher“ gestimmt hat.
- **Klausurtermin je Fach** (in den Einstellungen des Fachs): Countdown, gefestigte Fragen und wie viele Fragen
  pro Tag bis zur Klausur nötig sind. Auf der Startseite gibt es dazu einen Knopf, der das Tagesziel anhebt.
- **Gruppenziel der Woche:** Alle machen automatisch mit und lernen auf ein gemeinsames Ziel hin, ohne Namen.
  Das Ziel wächst, sobald jemand in der Woche anfängt zu lernen: Diese Person bringt ihr Tagesziel an 4 Tagen ein,
  wer erst spät einsteigt, an so vielen Tagen, wie die Woche noch hat (Freitag: 3, Samstag: 2, Sonntag: 1). Solange diese Woche
  noch niemand gelernt hat, gibt es kein Ziel. Einmal geschafft, bleibt die Woche geschafft, auch wenn danach noch
  jemand dazukommt. Geschafft: +25 Punkte für alle, die in der Woche mitlernen.
- **Erinnerung per Mail** (Seite „Konto“, freiwillig): zur gewählten Uhrzeit, höchstens eine Mail am Tag und
  nur, wenn das Tagesziel noch offen ist. Nach 7 Tagen ohne Lernen pausiert sie. Jede Mail hat einen
  Abmeldelink (ein Klick, ohne Anmeldung), Mailprogramme zeigen zusätzlich „Abbestellen“ an.

  Einrichtung:
  1. In `inc/config.php` auf dem Webspace `'mail_aktiv' => true` und `mail_absender` (Adresse deiner Domain).
  2. Im Netcup-Webhosting unter „Geplante Aufgaben“ eine Aufgabe anlegen: **URL abrufen**, **stündlich**.
     Den Link mit Schlüssel zeigt die Admin-Übersicht unter „Erinnerungsmails“.
  3. Die Admin-Übersicht zeigt danach den letzten Lauf und wie viele Mails verschickt wurden.
- **Datenschutz:** Zusätzlich gespeichert werden der Wiederholungsplan je Frage, eigene Klausurtermine und die
  Einstellung zur Erinnerung. Für die Erinnerung wird die Mailadresse des Kontos genutzt. Das gehört in die
  Datenschutzerklärung (Abschnitt Lernquiz).

**Fragen vorschlagen**

1. Nutzer schlagen im Quiz eine Frage zu einem ihrer Fächer vor: Frage und richtige Antwort, optional
   Einheit, Quelle und Anmerkung. Unter „Meine Vorschläge“ sehen sie den Stand.
2. Du nimmst Vorschläge an oder lehnst sie ab. Eine Begründung sieht die Person. Vor dem Annehmen kannst
   du den Text bearbeiten.
3. Angenommene Vorschläge stehen oben unter „Für Claude“. Text kopieren, in Claude Code `/vorschlaege`
   eingeben, Text einfügen.
4. Claude gleicht die Antwort mit den Folien ab und ergänzt falsche Antworten und Erklärungen. Dann lädt
   Claude die Fragen hoch (`fragen/<kürzel>_vorschlaege.json`, Feld `vorschlag` = Nummer). Falsche oder
   doppelte Vorschläge meldet Claude zurück.
5. Die Fragen erscheinen als Entwurf unter *Fragen*. Der Vorschlag zeigt dann „im Quiz“.

**Einrichtung (einmalig)**

1. **Netcup-Panel (Plesk):**
   - Für die Domain PHP 8.1 oder neuer wählen.
   - SSL-Zertifikat (Let's Encrypt) und die Weiterleitung von HTTP auf HTTPS einschalten.
   - Eine MySQL-Datenbank anlegen. Name, Benutzer und Passwort notieren.
2. **Dateien hochladen.** Entweder automatisch:
   - In GitHub unter *Settings → Secrets and variables → Actions* selbst eintragen:
     `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_ZIELORDNER` (z. B. `/httpdocs/lernquiz/`, mit `/` am Ende).
   - Dann unter *Actions → Webversion hochladen → Run workflow* starten.

   Oder von Hand: den Inhalt von `web/` per FTP in den Zielordner laden.
3. **Konfiguration.** Im Zielordner `inc/config.beispiel.php` als `inc/config.php` kopieren und ausfüllen:
   - Datenbankdaten und `basis_url`
   - `install_schluessel`: ein langer, beliebiger Text
4. **Einrichten.** `https://sr-gesundheit.de/lernquiz/install.php` aufrufen. Den Schlüssel eingeben und dein
   Admin-Konto anlegen.
5. **Abschließen.** In `inc/config.php` `install_schluessel` wieder auf `''` setzen.
6. **Prüfen.** Diese Adressen dürfen nichts anzeigen (leere Seite oder „Forbidden“):
   - `…/lernquiz/inc/config.php`
   - `…/lernquiz/daten/fragen.json.php`

**Danach läuft alles automatisch.** Neue Fragen (`/neue-fragen`) landen mit dem nächsten Push auf `main` im
Webspace. Sie sind Entwürfe, bis du sie unter *Fragen* freigibst. `inc/config.php` und die Datenbank bleiben
beim Hochladen unberührt.

**Sicherheit**

- Passwörter werden nur als Hash gespeichert, Einladungslinks ebenso.
- Die Anmeldung wird nach mehreren Fehlversuchen gebremst. Alle Formulare sind gegen CSRF geschützt.
- Fragen gibt es nur für angemeldete Nutzer, und nur aus ihren Fächern.
- `inc/` und `daten/` sind per `.htaccess` gesperrt. Die Fragendatei beginnt zusätzlich mit `<?php exit; ?>`.
- Zugangsdaten stehen nur in `inc/config.php` auf dem Webspace, nie im Repository.
