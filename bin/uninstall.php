<?php
declare(strict_types=1);
/**
 * PrideChecker — Deinstallation (nur CLI, bestätigungspflichtig).
 *
 *   php bin/uninstall.php --yes
 *
 * Entfernt alle pc_*-Tabellen inklusive Datensätze. Ohne --yes bricht
 * das Skript ab.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Nur über die Kommandozeile ausführen.\n");
}

if (!in_array('--yes', $argv, true)) {
    echo "Dies löscht ALLE PrideChecker-Daten endgültig.\n"
        . "Ohne Bestätigung passiert nichts. Ausführen mit: php bin/uninstall.php --yes\n";
    exit(0);
}

require dirname(__DIR__) . '/src/bootstrap.php';

use PC\Database;

$tables = [
    'pc_activity_persons', 'pc_activity_organisations', 'pc_activity_sources',
    'pc_person_organisations', 'pc_organisation_fields', 'pc_work_persons',
    'pc_work_fields', 'pc_person_fields', 'pc_sources', 'pc_works',
    'pc_activities', 'pc_organisations', 'pc_persons', 'pc_submissions',
    'pc_fields', 'pc_settings', 'pc_login_attempts', 'pc_users',
];

foreach ($tables as $table) {
    Database::run("DROP TABLE IF EXISTS {$table}");
    echo "✓ {$table} entfernt\n";
}

echo "Deinstallation abgeschlossen.\n";
