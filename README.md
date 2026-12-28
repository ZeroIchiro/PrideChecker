# PrideChecker

**Their words. Their actions. The facts.**

PrideChecker ist eine öffentlich zugängliche, recherchierte
Informationsdatenbank über öffentliche Persönlichkeiten und Organisationen,
die sich nachweislich gegen LGBTQ+-Rechte positionieren. Die Plattform
dokumentiert öffentliche Aussagen, politische Aktivitäten, finanzielle
Unterstützungen und nachweisbare Verbindungen — quellenbasiert,
kontextualisiert und überprüfbar. Es werden keine unbelegten Anschuldigungen
verbreitet und keine automatischen Einstufungen vorgenommen.

## Technik

- Eigenständige PHP-Anwendung (PHP 8.5, kein Framework, keine externen Abhängigkeiten)
- MariaDB 10.6+ (utf8mb4), ausschließliche Prepared Statements
- Apache mit `mod_rewrite` (Frontcontroller), responsives dunkles Design (CSS Custom Properties, Vanilla JavaScript)
- Struktur: `src/` (Namespace `PC\`), `templates/`, `assets/`, `install/schema.sql`, `bin/`
- **Zweisprachig (de/en):** Umschalter im Seitenkopf, `?lang=en` setzt die Wahl
  in der Session, ohne Parameter wird `Accept-Language` ausgewertet; Deutsch
  ist Fallback. Kataloge: `languages/de.php` (Fließtexte) und `languages/en.php`.
  Inhalte (Personen/Organisationen/Aktivitäten) bleiben in der erfassten Sprache.

## Datentypen

| Datentyp | Tabelle | Zweck |
|---|---|---|
| Personen | `pc_persons` | Autor:innen, Musiker:innen, Schauspiel, Regie, … |
| Organisationen | `pc_organisations` | Eigenständige Datensätze mit Webseite + Bereichen |
| Aktivitäten | `pc_activities` | Aussagen, Engagement, Finanzierung, Kampagnen |
| Quellen | `pc_sources` | Belege mit Primär-/Sekundär-Kennzeichnung und Archiv-URL |

Jeder Eintrag trägt eine **Haltung** (Pro/Anti, grün/rot markiert): „Anti"
dokumentiert Aussagen und Handlungen gegen LGBTQ+-Rechte, „Pro" dokumentiert
öffentlich bekundete Unterstützung — so werden langfristig beide Richtungen
erfasst, filterbar in Listen, Suche und API.

Alle Beziehungen (Person↔Aktivität, Organisation↔Aktivität, Aktivität↔Quelle,
Person↔Organisation) laufen über Pivot-Tabellen mit Fremdschlüsseln —
doppelte oder ungültige Zuordnungen sind technisch ausgeschlossen.

## Redaktioneller Workflow

`Entwurf → In Prüfung → Freigegeben` (Rückschritte: Überarbeitung erforderlich, Archiviert).
Öffentlich sichtbar ist ausschließlich `Freigegeben`. Finanzielle Unterstützungen
und Organisationsunterstützungen können nur mit mindestens einer freigegebenen
Quelle veröffentlicht werden. Rollen: `author` (Entwürfe, Einreichen),
`editor` (Freigaben), `admin` (alles, inkl. Löschen).

## Installation

Web-Installer (empfohlen): `install.php` im Browser aufrufen — prüft die
Voraussetzungen, legt Datenbank (optional), Schema, Standarddaten und das
Admin-Konto an und sperrt sich danach selbst. Alternativ per CLI:

```bash
cp config/config.example.php config/config.php   # Werte eintragen
php bin/install.php                              # Schema + Seeds + Admin-Konto
```

Details: [`docs/INSTALL.md`](docs/INSTALL.md).

## Aktualisierungen (Auto-Updater)

- Zwei Kanäle: **Release** (GitHub-Releases, stabil) und **Dev** (Gitea-Zweig `main`)
- Prüfen: Einstellungen → „Jetzt prüfen“ oder CLI `php bin/update.php --check`
- Automatisch: Cron-Zeile `17 4 * * * cd /pfad/zu/pridechecker && php bin/update.php --auto >> storage/update/cron.log 2>&1`
  (als Dateibesitzer ausführen, z. B. Benutzer `raine`)
- Verhalten: Release-Updates werden automatisch eingespielt, wenn „Release-Updates automatisch
  einspielen“ aktiv ist; Dev-Updates nur bei aktiviertem experimentellen Schalter und **niemals**
  bei uncommitteten lokalen Änderungen (`--force` erzwingt)
- Sicherheit: Vorheriger Stand wandert nach `storage/update/backup-*` (Rollback bei Fehlern),
  `config/config.php` und `.htaccess` bleiben unangetastet, DB-Migrationen laufen automatisch,
  jede Version kann über die Release-Verweise (Tag/Commit) zurückverfolgt werden

## Tests

```bash
python3 tests/e2e_test.py http://localhost/pridechecker
```

Die Suite deckt 65 Prüfpunkte ab (öffentliche Seiten, Login/CSRF, CRUD,
Workflow-Regeln, Suche, Spamschutz, XSS-Escaping, Sprachumschalter) und räumt
ihre Testdaten selbst wieder auf. Manuelle Prüfschritte: [`docs/TESTANLEITUNG.md`](docs/TESTANLEITUNG.md).

## Stand Version 0.2.0

Implementiert: vier Datentypen, gemeinsames Admin-Menü, strukturierte
Eingabemasken mit AJAX-Auswahlfeldern, Beziehungsmodell, Quellenverwaltung,
Freigabeworkflow mit Rollen, öffentliche Seite inkl. Startseiten-Struktur,
Suche (Seite + JSON-API), Hinweis-/Korrekturformulare mit Spamschutz,
deutsch/englische Oberfläche, Haltungs-Schalter Pro/Anti mit Filtern,
Web-Installer und Auto-Updater (GitHub-Release-Kanal, Gitea-Dev-Kanal).

Bewusst nicht Teil von 0.1.0 (für spätere Versionen vorgemerkt):
Datei-Uploads für Profilbilder (derzeit URL-Feld), Verwaltungsoberfläche für
Tätigkeitsbereiche (derzeit über `pc_fields`), E-Mail-Versand bei neuen
Meldungen.
