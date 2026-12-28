<?php
declare(strict_types=1);
/**
 * PrideChecker — Installation (nur CLI).
 *
 *   php bin/install.php
 *
 * Legt Schema, Standard-Tätigkeitsbereiche, Einstellungen und (falls
 * noch kein Benutzer existiert) das Admin-Konto aus config/config.php
 * an. Wiederholtes Ausführen ist ungefährlich (IF NOT EXISTS + Seeds
 * nur bei leerer Tabelle). Die gemeinsame Logik liegt in src/Installer.php;
 * dieselben Schritte bietet der Web-Installer unter install.php an.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Nur über die Kommandozeile ausführen.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use PC\Database;
use PC\Installer;
use PC\Repositories\UserRepository;

try {
    $pdo = Database::pdo();
} catch (RuntimeException $e) {
    fwrite(STDERR, "FEHLER: Datenbankverbindung fehlgeschlagen.\n  {$e->getMessage()}\n");
    exit(1);
}

try {
    $count = Installer::applySchema($pdo, PC_ROOT . '/install/schema.sql');
    echo "✓ Schema angelegt/aktualisiert ({$count} Statements)\n";
    Installer::migrate($pdo);
    echo "✓ Migrationen geprüft\n";
    Installer::seedDefaults($pdo);
    echo "✓ Tätigkeitsbereiche geprüft/ergänzt\n";
    echo "✓ Einstellungen geprüft/ergänzt\n";
} catch (RuntimeException $e) {
    fwrite(STDERR, "FEHLER: {$e->getMessage()}\n");
    exit(1);
}

$install = PC_CONFIG['install'] ?? [];
$adminUser = \PC\Validator::text((string) ($install['admin_user'] ?? 'admin'), 64);
$adminPass = (string) ($install['admin_pass'] ?? '');

if (UserRepository::count() > 0) {
    echo "• Benutzer existieren bereits — kein Konto angelegt\n";
} elseif (strlen($adminPass) < 8) {
    fwrite(STDERR, "HINWEIS: Kein Admin-Konto angelegt. Setze in config/config.php "
        . "install.admin_pass auf mindestens 8 Zeichen und führe bin/install.php erneut aus.\n");
} else {
    UserRepository::ensureAdmin($adminUser, $adminPass);
    echo "✓ Admin-Konto „{$adminUser}“ angelegt (Passwort aus config.php)\n";
}

\PC\RateLimiter::prune();
echo "Fertig. Version " . PC_VERSION . "\n";
