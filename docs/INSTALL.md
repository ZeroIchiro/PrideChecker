# Installation — PrideChecker 0.1.0

## Voraussetzungen

- PHP 8.5 mit `pdo_mysql`, `mbstring`, `openssl`, `curl` (geprüft: 8.5.4)
- MariaDB 10.6+ (geprüft: 11.8.6, andere MySQL-kompatible Datenbanken sollten funktionieren)
- Apache 2.4 mit `mod_rewrite` und `AllowOverride All` für das Projektverzeichnis
- Schreibrechte für den Webserver-Benutzer nur auf `config/` (nicht nötig, wenn config.php vorliegt)

## 1. Datenbank anlegen

Als DB-Administrator ausführen (Passwort ersetzen):

```sql
CREATE DATABASE pridechecker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pridechecker'@'localhost' IDENTIFIED BY '<STARKES-PASSWORT>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER
  ON pridechecker.* TO 'pridechecker'@'localhost';
FLUSH PRIVILEGES;
```

Der Anwendungsbenutzer braucht die DDL-Rechte nur für `bin/install.php` und
`bin/uninstall.php`; für den laufenden Betrieb reichen SELECT/INSERT/UPDATE/DELETE.

## 2. Konfiguration

```bash
cd /pfad/zu/pridechecker
cp config/config.example.php config/config.php   # Werte eintragen
chmod 640 config/config.php                       # Besitzer: Betreiber, Gruppe: Webserver
```

- `db.*` — Zugangsdaten aus Schritt 1
- `install.admin_user` / `install.admin_pass` — Erstzugang (mindestens 8 Zeichen);
  wird nur beim ersten `bin/install.php`-Lauf verwendet, danach kann der Eintrag
  aus config.php entfernt werden
- `app.ip_salt` — zufällige Zeichenkette für den IP-Hash im Spamschutz
  (z. B. `openssl rand -hex 16`)
- `app.https` — `true` erzwingt Secure-Cookies, wenn die Seite hinter HTTPS läuft

`config/config.php` enthält Zugangsdaten und darf nicht in Repositories
gelangen. `.htaccess` blockiert den Direktzugriff auf `config/`, `src/`,
`templates/`, `install/`, `bin/`, `docs/` und `dist/`.

## 3. Apache

`mod_rewrite` aktivieren und dem Projektverzeichnis `AllowOverride All` geben,
z. B. `/etc/apache2/conf-available/pridechecker.conf`:

```apache
<Directory /pfad/zu/pridechecker>
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

Dann `a2enmod rewrite && a2enconf pridechecker && systemctl reload apache2`.
Die Installation funktioniert sowohl im Docroot (`/`) als auch in Unterordnern
(z. B. `https://host/pridechecker/`) — die Basis-URL wird automatisch erkannt.

## 4. Schema und Seeds

```bash
php bin/install.php
```

Legt alle Tabellen (`install/schema.sql`), Standard-Tätigkeitsbereiche,
Einstellungen und — falls keine Benutzer existieren — das Admin-Konto an.
Wiederholtes Ausführen ist ungefährlich.

## 5. Erste Anmeldung

`https://<host>/<pfad>/admin/` mit den Zugangsdaten aus config.php aufrufen.
Erste Schritte: Quellen anlegen → Personen/Organisationen → Aktivitäten
verknüpfen → über „Zur Prüfung einreichen“ in den Freigabeprozess geben →
als Redakteur freigeben.

## Update / Deinstallation

- **Deinstallation:** `php bin/uninstall.php --yes` (löscht alle `pc_*`-Tabellen)
- **Schema-Änderungen:** `install/schema.sql` ist idempotent (IF NOT EXISTS);
  Spaltenänderungen künftiger Versionen werden über Migrationsskripte in
  `bin/` kommen

## Betriebshinweise

- Fehler landen im Apache-/PHP-Errorlog (`display_errors` ist aus)
- `pc_login_attempts` wächst langsam; `bin/install.php` räumt Einträge ab, die
  älter als 7 Tage sind — bei dauerhaftem Betrieb den Aufruf per Cron monthly
  einplanen
- Backup: `mysqldump pridechecker` genügt; Anwendungscode ist zustandslos
