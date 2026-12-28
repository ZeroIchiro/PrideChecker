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
 * nur bei leerer Tabelle).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Nur über die Kommandozeile ausführen.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use PC\Database;
use PC\Repositories\UserRepository;

try {
    $pdo = Database::pdo();
} catch (RuntimeException $e) {
    fwrite(STDERR, "FEHLER: Datenbankverbindung fehlgeschlagen.\n  {$e->getMessage()}\n");
    exit(1);
}

/* --- Schema ------------------------------------------------------------- */
$schema = file_get_contents(PC_ROOT . '/install/schema.sql');
if ($schema === false) {
    fwrite(STDERR, "FEHLER: install/schema.sql nicht lesbar.\n");
    exit(1);
}

// Kommentarzeilen zuerst entfernen, sonst würde der erste CREATE-Block
// zusammen mit seinem Kommentar-Hedaer als "nur Kommentar" aussortiert.
$schema = preg_replace('~^\s*--.*$~m', '', $schema) ?? $schema;

$statements = array_values(array_filter(
    array_map('trim', preg_split('~;\s*[\r\n]~', $schema) ?: []),
    static fn (string $s): bool => $s !== ''
));

foreach ($statements as $statement) {
    try {
        $pdo->exec($statement);
    } catch (PDOException $e) {
        fwrite(STDERR, "FEHLER beim Schema:\n  " . substr($statement, 0, 120) . "…\n  {$e->getMessage()}\n");
        exit(1);
    }
}
echo "✓ Schema angelegt/aktualisiert\n";

/* --- Standard-Tätigkeitsbereiche ---------------------------------------- */
$defaultFields = [
    'person' => [
        ['Autor:innen', 10],
        ['Musiker:innen', 20],
        ['Schauspiel', 30],
        ['Regie', 40],
        ['Kultur & Unterhaltung (sonstige)', 90],
    ],
    'organisation' => [
        ['Interessengruppe / Lobbyorganisation', 10],
        ['Stiftung / Denkfabrik', 20],
        ['Religiöse Organisation', 30],
        ['Unternehmen', 40],
        ['Sonstige Organisation', 90],
    ],
];

foreach ($defaultFields as $kind => $fields) {
    foreach ($fields as [$name, $sort]) {
        $exists = Database::value(
            'SELECT COUNT(*) FROM pc_fields WHERE kind = ? AND name = ?',
            [$kind, $name]
        );
        if ((int) $exists === 0) {
            $slug = \PC\Slugger::unique('pc_fields', \PC\Slugger::slugify($name));
            Database::run(
                'INSERT INTO pc_fields (kind, slug, name, sort) VALUES (?, ?, ?, ?)',
                [$kind, $slug, $name, $sort]
            );
        }
    }
}
echo "✓ Tätigkeitsbereiche geprüft/ergänzt\n";

/* --- Einstellungen ------------------------------------------------------ */
$defaults = [
    'site_name'        => 'PrideChecker',
    'slogan'           => 'Their words. Their actions. The facts.',
    'contact_email'    => '',
    'items_per_page'   => '20',
    'search_min_chars' => '2',
];
foreach ($defaults as $name => $value) {
    Database::run(
        'INSERT INTO pc_settings (name, value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE value = IF(VALUES(value) IS NULL, value, value)',
        [$name, $value]
    );
}
echo "✓ Einstellungen geprüft/ergänzt\n";

/* --- Admin-Konto --------------------------------------------------------- */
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
