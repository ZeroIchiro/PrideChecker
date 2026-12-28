# Testanleitung — PrideChecker 0.1.0

## Automatisierte Suite

```bash
python3 tests/e2e_test.py http://localhost/pridechecker
```

Erwartetes Ergebnis: **68 bestanden, 0 fehlgeschlagen** (Stand 2026-12-28,
getestet gegen PHP 8.5.4 / MariaDB 11.8.6 / Apache 2.4). Die Suite räumt ihre
Testdatensätze (Präfix `E2E-`) selbst auf.

Abgedeckt: öffentliche Seiten (200/404), Admin-Schutz, Login (+Fehlermeldung),
CRUD für Person/Werk, Quellen inline am Profil, Workflow-Übergänge inkl. Blockierung (Belegpflicht)
finanzieller Unterstützungen ohne freigegebene Quelle, Umlaut-Slugs,
XSS-Escaping, öffentliche Suche (Seite + JSON-API, keine Entwürfe),
Hinweis-/Korrekturformular (Zeitfalle, Honeypot, Rate-Limit 3/h),
CSRF-Ablehnung, Login-Sperrschutz, Sprachumschalter DE/EN (inkl. Session-Halt
und `lang`-Attribut), Haltungs-Schalter Pro/Anti (Badges, Listen- und API-Filter,
Meldeformular, Auto-Updater (Einstellungs-Sektion, Live-Prüfung), Werk↔Person-Verknüpfung, Quellen am Profil.

## Manuelle Prüfungen

### 1. Öffentliche Seite
1. `Startseite` — Hero, Suche, Kategorien, Dokumentationskarten, Methodik-Schritte, Mission.
2. `Datenbank` — leere Liste zeigt Hinweistext; mit Daten: Karten, Filter nach Bereich, Suche, Pagination.
3. `Person` — Profil, Bereiche, Bekannte Werke, **verknüpfte Werke mit Rolle**, Quellen-Liste mit Primär-/Sekundär-Badge und Archiv-Link, „Zuletzt geprüft“, Korrektur-Link.
4. `Werke`/`Werk` — Liste mit Medienart/Haltungs-Filter; Detailseite mit Beschreibung, Jahr, beteiligten Personen (mit Haltungs-Badge und Rolle).
5. `Suche` — ohne JavaScript funktioniert das Formular (Server-Rendering); mit JavaScript erscheinen Vorschläge unter dem Suchfeld (Pfeiltasten, Enter, Escape).

### 2. Redaktion
1. Anmeldung unter `/admin/`.
2. **Quelle anlegen** (Titel, URL, Herausgeber, Datum, Typ) → „Zur Prüfung einreichen“ → „Freigeben“.
3. **Person anlegen** → Bereich via Suchfeld wählen (AJAX) → Quelle inline hinzufügen
   (Primär/Sekundär) → „Zur Prüfung einreichen“ → „Freigeben“.
4. **Werk anlegen** → Person verknüpfen (Rolle „Autorin“) → freigeben → öffentliche
   Werkseite zeigt Person + Rolle; Personenprofil zeigt das Werk.
5. Versuch „Freigeben“ **ohne** freigegebene Quelle → muss mit Blockierung abgelehnt werden.
6. Nach Freigabe der Quelle → „Freigeben“ → Datensatz erscheint öffentlich.
7. „Überarbeitung erforderlich“ ohne Notiz → Fehler; mit Notiz → Statuswechsel, Notiz landet in der internen Historie.
8. Listen: Filter nach Status/Kategorie/Quellentyp, Suche, Sortierung, Pagination.
9. Dashboard: Zähler, Plausibilitätspanel, „freigegeben, aber seitdem bearbeitet“.
10. Einstellungen (nur Admin): Seitenname, Slogan, Kontakt-E-Mail, Einträge pro Seite, Suchmindestlänge.

### 3. Formulare und Sicherheit
1. `/hinweis-einreichen` absenden (mit 3 s Abstand zum Laden) → Bestätigung; Meldung erscheint unter `/admin/hinweise`.
2. `/korrektur-melden?betreff=…` → Betreff vorbelegt.
3. Sofortiges Absenden (< 3 s) → abgewiesen. Honeypot-Feld füllen → abgewiesen. 4. Meldung innerhalb einer Stunde → abgewiesen.
4. Formular-Tampering: `pc_csrf` verändern → 403.
5. Versuch, `/admin/api/lookup` ohne Anmeldung zu erreichen → Redirect zum Login.
6. URL-Felder: `javascript:alert(1)` → Validierungsfehler.
7. Titel mit `<script>` → öffentliche Seite zeigt ihn escaped (Quelltext prüfen).
8. 5× falsches Passwort → Meldung über Sperrung; Konto bleibt 15 Minuten für diese IP gesperrt.

### 4. Datenschutz-/Minimierungs-Checks
- Rohe IP-Adressen werden nirgendwo gespeichert (nur gesalzener SHA-256-Hash).
- Name/E-Mail bei Meldungen sind optional; ohne Eingabe bleibt das Feld leer.
- Interne Notizen (`internal_note`) tauchen in keiner öffentlichen Ausgabe oder API-Antwort auf.
- Unfreigegebene Datensätze sind weder über Listen, Detailseiten noch API erreichbar.

### 5. Sprachen (de/en)
1. Header: Umschalter `DE | EN` — Klick wechselt die Sprache und hält sie in der Session.
2. `?lang=en` an eine beliebige URL hängen → Englisch; `?lang=de` → zurück.
3. Ohne Parameter entscheidet `Accept-Language` des Browsers (Standard: Deutsch).
4. `<html lang="…">` folgt der aktiven Sprache; Admin-Oberfläche ist ebenfalls übersetzt.
5. Inhalte (Personen etc.) werden in ihrer Erfassungssprache angezeigt — die Übersetzung betrifft die Oberfläche.

### 6. Haltung (Pro/Anti)
1. Redaktion: Anlegen/Bearbeiten zeigt den rot/grünen Schalter; Listen haben den Filter „Alle Haltungen/Pro/Anti" mit farbigen Badges.
2. Öffentlich: Detailseiten und Karten zeigen das Badge; `/datenbank?haltung=pro` listet nur Pro-Einträge (dito `anti`), Such-API über `haltung=`. Werke tragen keine eigene Haltung — sie zeigen die Haltung ihrer Beteiligten.
3. Meldeformular: Pflichtfeld „Ausrichtung" (Pro/Anti) — die Meldung zeigt die Haltung in der Redaktionsverwaltung.

### 6. Installer
1. **Gesperrter Zustand:** `/install.php` zeigt bei vorhandener Konfiguration nur den
   Hinweis „Bereits installiert“ — kein Formular, keine Aktionen.
2. **Volltest mit Selbstaufräumen:** `python3 tests/webinstaller_test.py` — sichert die
   Konfiguration, installiert gegen eine Wegwerf-Datenbank (`pridechecker_installtest`),
   verifiziert Schema, Standarddaten und Admin-Konto und stellt danach alles wieder her.
3. Manuell: Konfiguration entfernen + `config/` für den Webserver beschreibbar machen →
   Formular erscheint; nach Abschluss schreibt der Installer die Konfiguration und
   sperrt sich selbst.

### 7. Auto-Updater
1. Einstellungen → „Aktualisierungen“: Kanal, Auto-Schalter, GitHub/Gitea-Ziele setzen und
   „Jetzt prüfen“ drücken → Meldung mit Release-Version und Dev-Commit.
2. CLI: `php bin/update.php --check` (Status), `--apply=dev` (Tausch gegen Gitea main —
   bricht bei uncommitteten Änderungen ab, `--force` erzwingt), `--auto` (für Cron).
3. Nach dem Einspielen: Datenbank-Migrationen laufen automatisch; Test: Seite aufrufen und
   Suite erneut starten.
