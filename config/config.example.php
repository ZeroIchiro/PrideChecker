<?php
declare(strict_types=1);
/**
 * PrideChecker Konfiguration — Vorlage.
 *
 * Kopiere diese Datei nach config/config.php und trage die echten Werte ein.
 * config.php enthält Zugangsdaten und darf niemals in ein Repository oder
 * öffentlich erreichbares Verzeichnis außerhalb von config/ gelangen.
 */

return [
    'db' => [
        'host'    => '127.0.0.1',
        'name'    => 'pridechecker',
        'user'    => 'pridechecker',
        'pass'    => 'BITTE-ERSETZEN',
        'charset' => 'utf8mb4',
    ],

    // Erstvergabe des Admin-Kontos — ausschließlich von bin/install.php gelesen.
    'install' => [
        'admin_user' => 'admin',
        'admin_pass' => 'BITTE-ERSETZEN',
    ],

    // Mailversand (SMTP mit STARTTLS) für Hinweis-Benachrichtigungen und
    // Passwort-Resets. Ohne 'host' wird kein Mail versendet.
    'mail' => [
        'host' => '',                          // z. B. 'smtp.example.org'
        'port' => 587,
        'user' => '',                          // SMTP-Benutzer
        'pass' => 'BITTE-ERSETZEN',            // SMTP-Passwort
        'from' => 'pridechecker@example.org',  // Absenderadresse
    ],

    'app' => [
        // null = automatisch erkennen; true = HTTPS erzwingen (Cookie-Flag "Secure").
        'https' => null,
    ],
];
