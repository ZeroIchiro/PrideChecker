# Installation — PrideChecker 0.1.0

## Voraussetzungen

- PHP 8.5 mit `pdo_mysql`, `mbstring`, `openssl`, `curl` (geprüft: 8.5.4)
- MariaDB 10.6+ (geprüft: 11.8.6, andere MySQL-kompatible Datenbanken sollten funktionieren)
- Apache 2.4 mit `mod_rewrite` und `AllowOverride All` für das Projektverzeichnis
- Schreibrechte für den Webserver-Benutzer nur auf `config/` (nicht nötig, wenn config.php vorliegt)

## 1. Datenbank anlegen

Als DB-Administrator ausführen (Passwort ersetzen). **Optional:** Der
Web-Installer (Variante A, Schritt 3) kann die Datenbank selbst anlegen,
wenn der Datenbank-Benutzer das Recht `CREATE` hat — dann entfällt dieser
Schritt.

```sql
CREATE DATABASE pridechecker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pridechecker'@'localhost' IDENTIFIED BY '<STARKES-PASSWORT>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER
  ON pridechecker.* TO 'pridechecker'@'localhost';
FLUSH PRIVILEGES;
```

Der Anwendungsbenutzer braucht die DDL-Rechte nur für `bin/install.php` und
`bin/uninstall.php`; für den laufenden Betrieb reichen SELECT/INSERT/UPDATE/DELETE.

## 2. Apache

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

## 3. Installation — Variante A: Web-Installer (empfohlen)

Im Browser `https://<host>/<pfad>/install.php` öffnen. Der Installer:

- prüft die Voraussetzungen (PHP-Version, Erweiterungen, Schreibrechte),
- nimmt Datenbank-Zugang und das Admin-Konto entgegen,
- legt auf Wunsch die Datenbank an (dafür braucht der DB-Benutzer das Recht
  `CREATE`; sonst Datenbank vorher wie in Schritt 1 anlegen),
- schreibt `config/config.php` und erstellt Schema + Standarddaten — und
  **sperrt sich danach selbst** (bei vorhandener Konfiguration zeigt er nur
  noch einen Hinweis).

Während der Installation braucht der Webserver-Benutzer Schreibrecht auf `config/`:

```bash
chgrp www-data config && chmod 775 config
```

Danach wieder entziehen (`chmod 755 config`); die Datei selbst setzt der
Installer auf 640. Der Schritt „Datenbank anlegen“ aus Schritt 1 entfällt,
wenn der Installer die Datenbank selbst erstellen darf.

## 4. Installation — Variante B: Kommandozeile

```bash
cp config/config.example.php config/config.php   # Werte eintragen
chmod 640 config/config.php                      # Besitzer: Betreiber, Gruppe: Webserver
php bin/install.php
```

Hinweise zu den Schlüsseln (`db.*`, `install.admin_user`/`admin_pass`,
`app.ip_salt`, `app.https`) stehen in der Vorlage. `config/config.php` enthält
Zugangsdaten und darf niemals in ein Repository. `.htaccess` blockiert den
Direktzugriff auf `config/`, `src/`, `templates/`, `install/`, `bin/`, `docs/`
und `dist/`.

## 5. Erste Anmeldung

`https://<host>/<pfad>/admin/` mit den Zugangsdaten aus config.php aufrufen.
Erste Schritte: Personen anlegen (Quellen direkt am Profil) → Werke anlegen → Personen verknüpfen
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
