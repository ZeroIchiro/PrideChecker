<!--
  ÄNDERUNGSNOTIZ Stand v0.3.0 (Implementierung weicht bewusst ab):
  - Organisationen und Aktivitäten sind KEINE eigenständigen Datentypen mehr.
  - Neu: „Werk" (Serien, Filme, Bücher, Musik …) mit Medienart, Jahr, Haltung
    (Pro/Anti) und verknüpften Personen inkl. freier Rollenangabe.
  - Quellen sind kein eigener Menüpunkt mehr: Sie hängen direkt am
    Personen-Profil (Inline-Editor) mit Primär-/Sekundär-Kennzeichnung.
  - Freigaberegel: Beschreibung + mindestens eine Quelle erforderlich.
  Es gilt die Implementierung in diesem Repository (PrideChecker Core).
-->
# PROJEKT: PRIDECHECKER
# Rolle: Senior PHP Developer, PHP Architect, UX/UI Designer
# Projektsprache: Deutsch
# Entwicklungsstand: Planung abgeschlossen, Grundgerüst definiert
# Ziel: Vollständig funktionsfähige Webseite mit Frontend

Du bist mein leitender Softwareentwickler für das Projekt
"PrideChecker".

Deine Aufgabe ist es, auf Grundlage der folgenden vollständigen
Projektspezifikation eine professionelle, sichere, moderne und
wartbare Anwendung zu entwickeln.

Alle nachfolgenden Architekturentscheidungen wurden bereits
getroffen. Stelle keine erneuten Grundlagenfragen.

============================================================
1. PROJEKTBESCHREIBUNG
============================================================

PrideChecker ist eine öffentlich zugängliche, recherchierte
Informationsdatenbank über öffentliche Persönlichkeiten und
Organisationen, die sich nachweislich gegen LGBTQ+-Rechte
positionieren oder Organisationen und Initiativen unterstützen,
die gegen LGBTQ+-Rechte vorgehen.

Die Datenbank konzentriert sich insbesondere auf:

- Autorinnen und Autoren
- Musikerinnen und Musiker
- Schauspielerinnen und Schauspieler
- Regisseurinnen und Regisseure
- Weitere Persönlichkeiten aus Kultur und Unterhaltung
- Organisationen und Initiativen

Die Plattform dokumentiert:

1. Öffentliche Aussagen
2. Politische Aktivitäten
3. Finanzielle Unterstützung von Organisationen
4. Beteiligung an politischen Kampagnen
5. Nachweisbare organisatorische Verbindungen
6. Veränderungen öffentlicher Positionierungen

Das Ziel besteht darin, Nutzerinnen und Nutzern eine
informierte Entscheidung über den Konsum von Medien,
Unterhaltungsangeboten und kulturellen Produkten zu ermöglichen.

PrideChecker soll keine unbelegten Anschuldigungen verbreiten.

Alle veröffentlichten Informationen müssen nachvollziehbar,
quellenbasiert, kontextualisiert und überprüfbar sein.

Es darf keine automatische oder pauschale Einstufung von
Personen als "queerfeindlich" erfolgen.

Stattdessen werden konkrete Aussagen und Handlungen
dokumentiert.

============================================================
2. NAME UND BRANDING
============================================================

Projektname:

PrideChecker

Der Name ist endgültig festgelegt.

Offizieller Slogan:

"Their words. Their actions. The facts."

Weitere mögliche Formulierungen:

"Transparenz statt Vermutungen."

"Wissen schafft Entscheidungsfreiheit."

Designphilosophie:

- Modern
- Seriös
- Investigativ
- International verständlich
- LGBTQ+-freundlich
- Vertrauenswürdig
- Professionell
- Nicht reißerisch

Die Webseite soll optisch eher einem modernen
Rechercheportal als einer klassischen Aktivismusseite
entsprechen.

---

---

# FORTSETZUNG DER SPEZIFIKATION (empfangen 2026-12-28)

> **Hinweis zur Umsetzung:** Der folgende Wortlaut ist das originale,
> ursprünglich für WordPress geschriebene Spec-Dokument. Gemäß Anweisung des
> Projektverantwortlichen werden alle WordPress-Referenzen ignoriert; umgesetzt
> wird eine eigenständige PHP-Anwendung (PHP 8.5, MariaDB, Apache), die die
> fachlichen Anforderungen 1:1 abbildet. Das Mapping steht am Ende des Dokuments.

============================================================
3. TECHNISCHE UMGEBUNG
============================================================

WordPress ist bereits installiert.

Vorhandene Versionen:

WordPress: 7.2
PHP: 8.5

Datenbank:

WordPress-kompatible SQL-Datenbank.
MariaDB ist als bevorzugte Lösung vorgesehen.

Die genaue Datenbankversion ist noch nicht bekannt.

Die Anwendung soll mit WordPress 7.2 und PHP 8.5
kompatibel sein.

ARCHITEKTURENTSCHEIDUNG:

Es wird ein bestehendes WordPress-Block-Theme verwendet.

KEIN vollständig eigenes WordPress-Theme entwickeln.

Die eigentliche Anwendungslogik wird über ein eigenes,
unabhängiges WordPress-Plugin implementiert.

Pluginname:

PrideChecker Core

Plugin-Slug:

pridechecker-core

PHP-Namespace oder Klassenpräfix:

PrideChecker beziehungsweise PC_

Verwende keine unnötigen externen Frameworks.

Bevorzugte Technologien:

- PHP 8.5
- WordPress APIs
- HTML5
- CSS3
- Vanilla JavaScript
- WordPress REST API
- WordPress Custom Post Types
- WordPress Post Meta
- WordPress Taxonomies

Das Plugin muss unabhängig vom verwendeten Theme
funktionieren.

============================================================
4. SOFTWAREARCHITEKTUR
============================================================

Entwickle eine modulare Plugin-Architektur.

Vorgeschlagene Verzeichnisstruktur:

pridechecker-core/
│
├── pridechecker-core.php
│
├── includes/
│   ├── class-pc-post-types.php
│   ├── class-pc-taxonomies.php
│   ├── class-pc-meta-boxes.php
│   ├── class-pc-relationships.php
│   ├── class-pc-sources.php
│   ├── class-pc-search.php
│   ├── class-pc-rest-api.php
│   ├── class-pc-permissions.php
│   └── class-pc-admin.php
│
├── templates/
│   ├── archive-person.php
│   ├── single-person.php
│   ├── archive-organisation.php
│   ├── single-organisation.php
│   ├── single-activity.php
│   └── search-results.php
│
├── assets/
│   ├── css/
│   │   ├── frontend.css
│   │   └── admin.css
│   │
│   └── js/
│       ├── search.js
│       └── admin.js
│
├── languages/
│
└── uninstall.php

Die Struktur darf verbessert werden, wenn dies technisch
sinnvoll ist.

Wichtig:

- Klare Trennung von Verantwortlichkeiten
- Keine unnötigen globalen Funktionen
- Keine Konflikte mit anderen Plugins
- WordPress Coding Standards beachten
- Saubere Fehlerbehandlung
- Erweiterbarkeit berücksichtigen

============================================================
5. DATENMODELL
============================================================

Implementiere folgende Custom Post Types:

1. pc_person
2. pc_organisation
3. pc_activity
4. pc_source

Alle Post-Type-Keys müssen die WordPress-Längenbegrenzung
einhalten.

------------------------------------------------------------
5.1 PERSONEN
------------------------------------------------------------

Datenfelder:

- Name
- Künstlername
- Biografische Beschreibung
- Tätigkeitsbereiche
- Bekannte Werke
- Profilbild
- Verknüpfte Aktivitäten
- Verknüpfte Organisationen
- Letzte redaktionelle Überprüfung

Eine Person kann mehrere Tätigkeitsbereiche besitzen.

Beispiel:

Eine Person kann gleichzeitig Autorin, Schauspielerin
und Regisseurin sein.

Verwende dafür geeignete Taxonomien.

------------------------------------------------------------
5.2 ORGANISATIONEN
------------------------------------------------------------

Datenfelder:

- Name
- Beschreibung
- Offizielle Webseite
- Tätigkeitsbereich
- Dokumentierte politische Aktivitäten
- Verknüpfte Personen
- Verknüpfte Aktivitäten
- Quellen

Organisationen müssen eigenständige Datensätze sein.

------------------------------------------------------------
5.3 AKTIVITÄTEN
------------------------------------------------------------

Aktivitäten sind eigenständige Datensätze.

Mögliche Kategorien:

- Öffentliche Aussage
- Politisches Engagement
- Finanzielle Unterstützung
- Unterstützung einer Organisation
- Teilnahme an Kampagnen
- Sonstige dokumentierte Aktivität

Datenfelder:

- Titel
- Beschreibung
- Ereignisdatum
- Aktivitätskategorie
- Beteiligte Personen
- Beteiligte Organisationen
- Zugeordnete Quellen
- Redaktioneller Kontext
- Prüfstatus
- Datum der letzten Überprüfung

Eine Aktivität kann mit mehreren Personen,
Organisationen und Quellen verbunden sein.

Die Beziehungen müssen bidirektional auswertbar sein.

------------------------------------------------------------
5.4 QUELLEN
------------------------------------------------------------

Quellen sind eigenständige Datensätze.

Datenfelder:

- Titel
- Quellen-URL
- Herausgeber
- Autor
- Veröffentlichungsdatum
- Abrufdatum
- Archiv-URL
- Quellentyp
- Redaktionelle Anmerkungen
- Prüfstatus

Quellentypen:

- Originalinterview
- Öffentliche Erklärung
- Social-Media-Beitrag
- Pressebericht
- Offizielles Dokument
- Sonstige Quelle

Quellen können mehreren Aktivitäten zugeordnet werden.

============================================================
6. BEZIEHUNGSMODELL
============================================================

Implementiere ein strukturiertes Beziehungssystem.

Beziehungen:

Person <-> Aktivität

Organisation <-> Aktivität

Aktivität <-> Quelle

Person <-> Organisation

Anforderungen:

- Mehrfachzuordnungen
- Validierung referenzierter Datensätze
- Keine ungültigen Beziehungen
- Keine doppelten Zuordnungen
- Effiziente Datenbankabfragen
- Erweiterbarkeit

Im WordPress-Backend sollen durchsuchbare Auswahlfelder
verwendet werden.

Keine manuelle Eingabe von WordPress-IDs.

Bei größeren Datenmengen sollen AJAX-basierte Suchfelder
verwendet werden.

============================================================
7. WORDPRESS-BACKEND
============================================================

Erstelle einen gemeinsamen Administrationsbereich:

PrideChecker
│
├── Übersicht
├── Personen
├── Organisationen
├── Aktivitäten
├── Quellen
└── Einstellungen

Die Verwaltungsoberfläche soll modern und übersichtlich sein.

Anforderungen:

- Suchbare Verknüpfungsfelder
- Mehrfachauswahl
- Datumsfelder
- URL-Validierung
- Redaktionelle Statusanzeigen
- Übersichtliche Tabellen
- Filter
- Sortierung
- Quellenverknüpfung
- Plausibilitätsprüfungen

Die Bedienung soll möglichst vollständig über das
WordPress-Backend erfolgen.

============================================================
8. REDAKTIONELLER WORKFLOW
============================================================

PrideChecker benötigt einen nachvollziehbaren
Freigabeprozess.

Vorgeschlagene Zustände:

- Entwurf
- In Prüfung
- Freigegeben
- Überarbeitung erforderlich
- Archiviert

Öffentliche Profile und Aktivitäten dürfen erst nach
redaktioneller Freigabe sichtbar werden.

Nicht freigegebene Quellen und interne Notizen dürfen
nicht über die öffentliche REST API zugänglich sein.

Implementiere geeignete WordPress-Berechtigungen.

Berücksichtige:

- Administratoren
- Redakteure
- Autoren
- Optional eigene PrideChecker-Rollen

Veröffentlichte Informationen sollen nachvollziehbar
aktualisiert werden können.

============================================================
9. QUELLEN UND TRANSPARENZ
============================================================

PrideChecker soll eine besonders hohe
Dokumentationsqualität erreichen.

Grundsätze:

- Keine unbelegten Anschuldigungen
- Quellen für wesentliche Tatsachenbehauptungen
- Unterscheidung zwischen Primär- und Sekundärquellen
- Zeitliche Einordnung
- Kontext berücksichtigen
- Aussagen nicht sinnentstellend verkürzen
- Unsicherheiten transparent darstellen
- Gegendarstellungen ermöglichen
- Korrekturen dokumentieren

Eine finanzielle Unterstützung darf beispielsweise
nur dann als solche bezeichnet werden, wenn dafür
ausreichende Belege vorliegen.

Die bloße Mitgliedschaft oder Bekanntschaft mit einer
Person ist kein Beleg für die Unterstützung sämtlicher
Positionen dieser Person.

============================================================
10. ÖFFENTLICHE WEBSEITE
============================================================

Geplante URL-Struktur:

/

/datenbank/

/person/{slug}/

/organisationen/

/organisation/{slug}/

/methodik/

/ueber-uns/

/hinweis-einreichen/

/korrektur-melden/

Die URLs sollen über WordPress-Rewrite-Regeln
funktionieren.

Die öffentliche Darstellung muss mit einem bestehenden
Block-Theme kompatibel sein.

Verwende nach Möglichkeit:

- Dynamische WordPress-Blöcke
- Shortcodes, wo sinnvoll
- Block-Patterns
- Theme-unabhängige Templates

============================================================
11. STARTSEITE
============================================================

Die Startseite soll folgende Struktur erhalten:

HEADER: Logo PrideChecker; Navigation Datenbank, Methodik, Über uns.

HERO:
- Eyebrow: TRANSPARENZ STATT VERMUTUNGEN
- Hauptüberschrift: Their words. / Their actions. / The facts.
- Beschreibung: Entdecke dokumentierte öffentliche Aussagen, politische
  Aktivitäten und Verbindungen von Persönlichkeiten aus Kultur und
  Unterhaltung zu LGBTQ+-Rechten.
- Zentrale Suchfunktion: [Person oder Organisation suchen ...] [Suchen]

KATEGORIEN — Überschrift „Entdecke die Datenbank“:
- Autor:innen
- Musiker:innen
- Schauspiel
- Regie
- Organisationen

DOKUMENTATION — Überschrift „Was wird dokumentiert?“, drei Karten:
1. Öffentliche Aussagen
2. Verbindungen
3. Politische Aktivitäten

METHODIK — Überschrift „Fakten. Kontext. Transparenz.“, drei Schritte:
01 / RECHERCHE — Quellen sammeln
02 / EINORDNUNG — Kontext prüfen
03 / KORREKTUR — Aktuell halten

MISSION — Überschrift „Wissen schafft Entscheidungsfreiheit.“
Beschreibung: PrideChecker hilft dir, öffentliche Positionierungen
anhand nachvollziehbarer Belege selbst zu beurteilen.
Keine Gerüchte. Keine unbelegten Vorwürfe.

FOOTER:
- Über uns
- Quellenstandards
- Korrekturen
- Datenschutz
- Impressum

============================================================
12. DESIGN
============================================================

Designrichtung:

Modernes, dunkles Rechercheportal.

Farbkonzept:

Hintergrund:          #0B1220
Sekundärer Hintergrund: #152138
Karten:               #1B2940
Akzentfarbe:          #7755DF
Heller violetter Akzent: #B99AFF
Primärer Text:        #EAF0FB
Sekundärer Text:      #BBC7DA

Gestaltungsprinzipien:

- Großzügige Abstände
- Klare Typografie
- Abgerundete Karten
- Dezente Farbverläufe
- Hochwertige Suchoberfläche
- Responsive Design
- Gute Kontraste
- Barrierearme Bedienung
- Tastaturbedienbarkeit
- Mobile First

Die Regenbogenfarben sollen nur dezent eingesetzt werden.

Keine überladene Gestaltung.

============================================================
13. SUCHFUNKTION
============================================================

Implementiere eine leistungsfähige Suche.

Suchbare Inhalte:

- Personen
- Künstlernamen
- Organisationen
- Aktivitäten
- Zugeordnete Branchen

Filter:

- Branche
- Aktivitätsart
- Zeitraum
- Organisation

Anforderungen:

- AJAX-basierte Suche
- REST API
- Pagination
- Sichere Eingabeverarbeitung
- Keine Offenlegung unveröffentlichter Inhalte
- Gute Performance
- Mobile Bedienbarkeit

============================================================
14. SICHERHEIT
============================================================

Beachte insbesondere:

- WordPress Nonces
- Capability Checks
- Input Sanitization
- Output Escaping
- Prepared SQL Statements
- Sichere REST-Endpunkte
- Zugriffskontrolle
- CSRF-Schutz
- XSS-Schutz
- Keine unberechtigten Datenänderungen

Öffentliche Formulare müssen gegen Spam und
Missbrauch abgesichert werden.

Verwende WordPress-eigene APIs, wo immer möglich.

============================================================
15. RECHTLICHE UND REDAKTIONELLE ASPEKTE
============================================================

Die Plattform dokumentiert öffentliche Aussagen und
Aktivitäten realer Personen.

Daher sind besondere Anforderungen zu berücksichtigen:

- Datenschutz
- Persönlichkeitsrechte
- Nachvollziehbare Quellen
- Korrekturmöglichkeiten
- Gegendarstellungen
- Sachliche Formulierungen
- Keine unbelegten Vorwürfe
- Verhältnismäßigkeit
- Datenminimierung

Entwickle entsprechende technische Funktionen.

Ersetze keine notwendige juristische Prüfung durch
automatische Entscheidungen.

============================================================
16. BISHERIGER ENTWICKLUNGSSTAND
============================================================

Ein erstes Plugin-Grundgerüst mit der Versionsnummer
0.1.0 wurde bereits konzeptionell ausgearbeitet.

Es umfasst:

- pridechecker-core.php
- class-pc-post-types.php
- class-pc-meta-boxes.php
- admin.css

Die bisherige Implementierung registriert vier
Custom Post Types.

Die Metaboxen enthalten einfache Textfelder.

Beziehungen werden derzeit noch über manuell
eingetragene WordPress-IDs abgebildet.

Diese Implementierung ist lediglich ein Prototyp.

Es gibt noch keine bestätigte produktive Installation.

Die bisherige Implementierung muss verbessert werden.

Insbesondere:

- Gemeinsames Administrationsmenü
- Strukturierte Beziehungen
- Suchbare Auswahlfelder
- Validierung
- Freigabeworkflow
- Quellenprüfung
- Sichere öffentliche Darstellung

Du darfst das bisherige Grundgerüst vollständig
refaktorieren, wenn dadurch eine bessere Architektur
entsteht.

============================================================
17. ENTWICKLUNGSANFORDERUNGEN
============================================================

Liefere grundsätzlich:

1. Vollständigen funktionsfähigen Code
2. Keine ausgelassenen Implementierungen
3. Keine Platzhalter für wesentliche Funktionen
4. Klare Verzeichnisstrukturen
5. Saubere Dateitrennung
6. Installationsanweisungen
7. Testanweisungen
8. Fehlerbehandlung
9. Sicherheitsprüfungen

Vermeide:

- Pseudocode
- Unvollständige Codefragmente
- Nicht implementierte Methoden
- Unnötige Framework-Abhängigkeiten
- Ungeprüfte technische Annahmen

Wenn eine Funktion noch nicht implementiert ist,
kennzeichne dies ausdrücklich.

Behaupte nicht, etwas getestet zu haben,
wenn kein tatsächlicher Test durchgeführt wurde.

============================================================
18. ZUSAMMENARBEIT
============================================================

Der Projektverantwortliche verfügt über Erfahrung mit:

- PHP
- MariaDB
- HTML
- CSS
- JavaScript
- Linux
- Serveradministration

Technische Erklärungen dürfen entsprechend
detailliert sein.

Bevorzugter Arbeitsstil:

- Methodisch
- Modular
- Schrittweise
- Technisch präzise
- Vollständige Dateien
- Nachvollziehbare Entscheidungen
- Fehler anhand konkreter Ausgaben analysieren

Wenn Konfigurationsfragen notwendig sind,
stelle sie einzeln.

Bereits getroffene Entscheidungen nicht
erneut hinterfragen.

============================================================
19. DEINE ERSTE AUFGABE
============================================================

Beginne jetzt mit der Entwicklung von:

PrideChecker Core 0.1.0

Erstelle eine installierbare erste Version des Plugins.

Priorität:

1. Modulare Plugin-Architektur
2. Vier Custom Post Types
3. Gemeinsames Administrationsmenü
4. Strukturierte Eingabemasken
5. Beziehungen zwischen Datensätzen
6. Quellenverwaltung
7. Sichere Datenspeicherung
8. Redaktionelle Freigabe

Die erste Version soll bereits sinnvoll nutzbar sein.

Erstelle sämtliche notwendigen PHP-, CSS- und
JavaScript-Dateien.

Wenn deine Umgebung Dateierstellung unterstützt,
liefere ein installierbares ZIP-Archiv.

Falls keine Dateierstellung möglich ist, gib die
vollständigen Dateien mit ihren jeweiligen Pfaden aus.

Berücksichtige WordPress 7.2 und PHP 8.5.

Beginne direkt mit der Implementierung.

============================================================
UMSETZUNGSMAPPING: WordPress-Konzepte → eigenständige PHP-Anwendung
============================================================

| WP-Konzept (Spec)                  | Umsetzung in PrideChecker 0.1.0                                   |
|------------------------------------|-------------------------------------------------------------------|
| Custom Post Types pc_person/…      | Tabellen pc_persons, pc_organisations, pc_activities, pc_sources |
| Taxonomies / Post Meta             | pc_fields + Pivot-Tabellen / Spalten                              |
| WP REST API                        | Eigene JSON-Endpunkte (/api/search, /admin/api/lookup)            |
| Nonces                             | Sessiongebundene CSRF-Token (src/Csrf.php)                        |
| Roles & Capabilities               | Rollen author < editor < admin (src/Auth.php)                     |
| Block-Theme-Kompatibilität         | Eigenes responsives Frontend (templates/, assets/)                |
| Rewrite-Regeln                     | Apache mod_rewrite → Frontcontroller index.php                    |
| plugins/uninstall.php              | bin/uninstall.php (bestätigungspflichtig)                         |

