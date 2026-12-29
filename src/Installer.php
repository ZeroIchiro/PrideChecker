<?php
declare(strict_types=1);
/**
 * PrideChecker — Installationslogik (CLI + Web-Installer).
 *
 * Bewusst ohne Abhängigkeiten zur Anwendung (kein PC\Database, keine
 * Konfiguration): Die Klasse läuft auch, wenn config/config.php noch
 * nicht existiert. Alles empfängt ein PDO bzw. Pfade als Parameter.
 */

namespace PC;

use PDO;
use RuntimeException;

final class Installer
{
    /** @return list<array{label:string, ok:bool, detail:string}> */
    public static function requirements(string $root): array
    {
        return [
            ['label' => 'PHP-Version ≥ 8.2', 'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
             'detail' => PHP_VERSION],
            ['label' => 'PDO-MySQL-Erweiterung', 'ok' => extension_loaded('pdo_mysql'),
             'detail' => extension_loaded('pdo_mysql') ? 'vorhanden' : 'php-mysql installieren'],
            ['label' => 'mbstring-Erweiterung', 'ok' => extension_loaded('mbstring'),
             'detail' => extension_loaded('mbstring') ? 'vorhanden' : 'php-mbstring installieren'],
            ['label' => 'openssl-Erweiterung', 'ok' => extension_loaded('openssl'),
             'detail' => extension_loaded('openssl') ? 'vorhanden' : 'php-openssl installieren'],
            ['label' => 'Schema-Datei vorhanden', 'ok' => is_file($root . '/install/schema.sql'),
             'detail' => 'install/schema.sql'],
            ['label' => 'config/ beschreibbar', 'ok' => is_writable($root . '/config'),
             'detail' => is_writable($root . '/config')
                 ? 'beschreibbar'
                 : 'Webserver-Benutzer braucht Schreibrecht (chown/chmod), z. B. chown :www-data + chmod g+w'],
        ];
    }

    /** SQL-Datei in Einzelstatements zerlegen; Kommentarzeilen vorher entfernen. */
    public static function prepareStatements(string $schema): array
    {
        // Kommentarzeilen zuerst entfernen, sonst würde der erste CREATE-Block
        // zusammen mit seinem Kommentar-Header als "nur Kommentar" aussortiert.
        $schema = preg_replace('~^\s*--.*$~m', '', $schema) ?? $schema;

        return array_values(array_filter(
            array_map('trim', preg_split('~;\s*[\r\n]~', $schema) ?: []),
            static fn (string $s): bool => $s !== ''
        ));
    }

    public static function applySchema(PDO $pdo, string $schemaFile): int
    {
        $content = file_get_contents($schemaFile);
        if ($content === false) {
            throw new RuntimeException('install/schema.sql nicht lesbar.');
        }

        $count = 0;
        foreach (self::prepareStatements($content) as $statement) {
            try {
                $pdo->exec($statement);
                $count++;
            } catch (\PDOException $e) {
                throw new RuntimeException(
                    'Schema-Fehler bei: ' . substr($statement, 0, 120) . '… — ' . $e->getMessage(),
                    0,
                    $e
                );
            }
        }
        return $count;
    }

    /**
     * Migrationen (idempotent). Ab 0.3.0: Organisationen/Aktivitäten entfallen,
     * dafür kommt „Werk"; Quellen hängen direkt an Personen. Bestehende
     * Legacy-Tabellen werden entfernt, dann legt applySchema() die neue Welt an.
     */
    public static function migrate(PDO $pdo): void
    {
        // Legacy-Struktur (< 0.3.0) entfernen — Inhalte mussten ohnehin neu
        // aufgearbeitet werden; die Tabellen wurden in 0.2.x leer gehalten.
        $legacy = $pdo->query("SHOW TABLES LIKE 'pc_activities'")->fetch();
        if ($legacy !== false) {
            foreach ([
                'pc_activity_persons', 'pc_activity_organisations', 'pc_activity_sources',
                'pc_person_organisations', 'pc_organisation_fields', 'pc_sources',
                'pc_activities', 'pc_organisations',
            ] as $table) {
                $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
            }
        }

        // pc_fields: Art „organisation“ → „werk“. Erst die alten
        // Organisations-Bereiche entfernen, dann das ENUM umstellen
        // (sonst schlägt die Umwandlung an den Alt-Daten fehl).
        $pdo->exec("DELETE FROM pc_fields WHERE kind = 'organisation'");
        $kind = $pdo->query("SHOW COLUMNS FROM pc_fields LIKE 'kind'")->fetch();
        if ($kind !== false && is_string($kind['Type']) && !str_contains($kind['Type'], "'werk'")) {
            $pdo->exec("ALTER TABLE pc_fields MODIFY kind ENUM('person','werk') NOT NULL");
        }

        // pc_submissions: subject_type um „werk“ erweitern.
        $subject = $pdo->query("SHOW COLUMNS FROM pc_submissions LIKE 'subject_type'")->fetch();
        if ($subject !== false && is_string($subject['Type']) && !str_contains($subject['Type'], "'werk'")) {
            $pdo->exec("ALTER TABLE pc_submissions MODIFY subject_type ENUM('person','werk','general') NOT NULL DEFAULT 'general'");
        }

        // pc_works: Haltung entfällt (kommt über die Beteiligten). Sprache
        // des Haupttitels + strukturierte weitere Titel (Kinder-Tabelle mit
        // Sprachcode); alte Freitext-zeilen wandern ohne Sprachangabe über.
        $ws = $pdo->query("SHOW COLUMNS FROM pc_works LIKE 'stance'")->fetch();
        if ($ws !== false) {
            $pdo->exec("ALTER TABLE pc_works DROP COLUMN stance");
        }
        $tl = $pdo->query("SHOW COLUMNS FROM pc_works LIKE 'title_lang'")->fetch();
        if ($tl === false) {
            $pdo->exec("ALTER TABLE pc_works ADD COLUMN title_lang VARCHAR(8) NULL AFTER title");
        }
        $at = $pdo->query("SHOW COLUMNS FROM pc_works LIKE 'alt_titles'")->fetch();
        if ($at !== false) {
            foreach ($pdo->query("SELECT id, alt_titles FROM pc_works WHERE alt_titles IS NOT NULL AND alt_titles != ''") as $row) {
                foreach (preg_split('~\r?\n~', (string) $row['alt_titles']) as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    $pdo->prepare('INSERT IGNORE INTO pc_work_titles (werk_id, lang, title) VALUES (?, NULL, ?)')
                        ->execute([(int) $row['id'], $line]);
                }
            }
            $pdo->exec("ALTER TABLE pc_works DROP COLUMN alt_titles");
        }

        // Personen: Haltungs-Spalte (Bestandsinstallationen 0.1.x).
        $stance = $pdo->query("SHOW COLUMNS FROM pc_persons LIKE 'stance'")->fetch();
        if ($stance === false) {
            $pdo->exec("ALTER TABLE pc_persons ADD COLUMN stance ENUM('anti','pro') NOT NULL DEFAULT 'anti' AFTER stage_name");
        }

        // 0.4.0: Hinweis-Struktur (Jahr, Kategorien), Nutzer-E-Mail und
        // Passwort-Reset-Tabelle — jeweils idempotent.
        $wy = $pdo->query("SHOW COLUMNS FROM pc_submissions LIKE 'work_year'")->fetch();
        if ($wy === false) {
            $pdo->exec("ALTER TABLE pc_submissions ADD COLUMN work_year SMALLINT UNSIGNED NULL AFTER message");
        }
        $fs = $pdo->query("SHOW COLUMNS FROM pc_submissions LIKE 'field_slugs'")->fetch();
        if ($fs === false) {
            $pdo->exec("ALTER TABLE pc_submissions ADD COLUMN field_slugs TEXT NULL AFTER work_year");
        }
        $ue = $pdo->query("SHOW COLUMNS FROM pc_users LIKE 'email'")->fetch();
        if ($ue === false) {
            $pdo->exec("ALTER TABLE pc_users ADD COLUMN email VARCHAR(190) NULL AFTER role");
        }
        // 0.4.x: Haltungs-Erweiterung (Teils-Teils, Unbestätigt) — ENUM
        // erweitern, bestehende Werte bleiben erhalten.
        $stanceType = (string) (($pdo->query("SHOW COLUMNS FROM pc_persons LIKE 'stance'")->fetch() ?? [])['Type'] ?? '');
        if ($stanceType !== '' && !str_contains($stanceType, 'mixed')) {
            $pdo->exec("ALTER TABLE pc_persons MODIFY COLUMN stance ENUM('anti','pro','mixed','unconfirmed') NOT NULL DEFAULT 'anti'");
        }
        $subStanceType = (string) (($pdo->query("SHOW COLUMNS FROM pc_submissions LIKE 'stance'")->fetch() ?? [])['Type'] ?? '');
        if ($subStanceType !== '' && !str_contains($subStanceType, 'mixed')) {
            $pdo->exec("ALTER TABLE pc_submissions MODIFY COLUMN stance ENUM('anti','pro','mixed','unconfirmed') NULL");
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS pc_password_resets (
            id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id    INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            used_at    DATETIME NULL,
            KEY idx_token (token_hash),
            KEY idx_user (user_id),
            CONSTRAINT fk_pwres_user FOREIGN KEY (user_id) REFERENCES pc_users (id) ON DELETE CASCADE
        ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci");

        // 0.5/1.0: Fünf feste Tätigkeitsbereiche (Dropdown) + Präzisierungsfeld.
        $fd = $pdo->query("SHOW COLUMNS FROM pc_persons LIKE 'field_detail'")->fetch();
        if ($fd === false) {
            $pdo->exec("ALTER TABLE pc_persons ADD COLUMN field_detail VARCHAR(190) NULL AFTER stance");
        }
        $sfd = $pdo->query("SHOW COLUMNS FROM pc_submissions LIKE 'field_detail'")->fetch();
        if ($sfd === false) {
            $pdo->exec("ALTER TABLE pc_submissions ADD COLUMN field_detail VARCHAR(190) NULL AFTER field_slugs");
        }

        // Alte Tätigkeitsbereiche auf die fünf festen Kategorien abbilden —
        // nur laufen lassen, solange Alt-Slugs existieren (idempotent).
        $oldPerson = $pdo->query(
            "SELECT id FROM pc_fields WHERE kind = 'person'
             AND slug IN ('autor-innen','schauspiel','musiker-innen','regie','kultur-unterhaltung-sonstige')"
        )->fetchAll();
        if ($oldPerson !== []) {
            $newFields = [
                ['autor-in', 'Autor:in', 10],
                ['schauspieler-in', 'Schauspieler:in (inkl. Synchron)', 20],
                ['content-creator-in', 'Content Creator:in (inkl. Cosplay, Youtube, TikTok etc.)', 30],
                ['musiker-in', 'Musiker:in', 40],
                ['sonstiges', 'Sonstiges', 50],
            ];
            $upsert = $pdo->prepare(
                "INSERT INTO pc_fields (kind, slug, name, sort) VALUES ('person', ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), sort = VALUES(sort)"
            );
            foreach ($newFields as [$slug, $name, $sort]) {
                $upsert->execute([$slug, $name, $sort]);
            }

            $idBySlug = [];
            foreach ($pdo->query("SELECT id, slug FROM pc_fields WHERE kind = 'person'")->fetchAll() as $row) {
                $idBySlug[$row['slug']] = (int) $row['id'];
            }
            $mapping = [
                'autor-innen'                   => 'autor-in',
                'schauspiel'                    => 'schauspieler-in',
                'musiker-innen'                 => 'musiker-in',
                'regie'                         => 'sonstiges',
                'kultur-unterhaltung-sonstige'  => 'sonstiges',
            ];
            $move = $pdo->prepare(
                "INSERT IGNORE INTO pc_person_fields (person_id, field_id)
                 SELECT pf.person_id, ? FROM pc_person_fields pf WHERE pf.field_id = ?"
            );
            $deleteField = $pdo->prepare("DELETE FROM pc_fields WHERE kind = 'person' AND slug = ?");
            $renameSubmission = $pdo->prepare(
                "UPDATE pc_submissions
                 SET field_slugs = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', field_slugs, ','), ?, ?))
                 WHERE field_slugs LIKE ?"
            );
            foreach ($mapping as $oldSlug => $newSlug) {
                if (isset($idBySlug[$oldSlug]) && isset($idBySlug[$newSlug])) {
                    $move->execute([$idBySlug[$newSlug], $idBySlug[$oldSlug]]);
                }
                $deleteField->execute([$oldSlug]); // Pivot-Zeilen kaskadieren (FK ON DELETE CASCADE)
                $renameSubmission->execute([$oldSlug . ',', $newSlug . ',', '%' . $oldSlug . '%']);
            }
        }

        // 1.0.x: Rollen Editor/Admin (Author entfällt) + Aktiv-Kennzeichnung.
        $activeCol = $pdo->query("SHOW COLUMNS FROM pc_users LIKE 'active'")->fetch();
        if ($activeCol === false) {
            $pdo->exec("ALTER TABLE pc_users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1 AFTER email");
        }
        $roleType = (string) (($pdo->query("SHOW COLUMNS FROM pc_users LIKE 'role'")->fetch() ?? [])['Type'] ?? '');
        if ($roleType !== '' && !str_contains($roleType, "('editor','admin')")) {
            $pdo->exec("UPDATE pc_users SET role = 'editor' WHERE role = 'author'");
            $pdo->exec("ALTER TABLE pc_users MODIFY COLUMN role ENUM('editor','admin') NOT NULL DEFAULT 'editor'");
        }
    }

    /** Standard-Tätigkeitsbereiche + Medienarten + Einstellungen (idempotent). */
    public static function seedDefaults(PDO $pdo): void
    {
        $defaultFields = [
            'person' => [
                ['Autor:in', 10], ['Schauspieler:in (inkl. Synchron)', 20],
                ['Content Creator:in (inkl. Cosplay, Youtube, TikTok etc.)', 30],
                ['Musiker:in', 40], ['Sonstiges', 50],
            ],
            'werk' => [
                ['Serie', 10], ['Film', 20], ['Buch', 30],
                ['Musik', 40], ['Comic', 50], ['Spiel', 60], ['Sonstiges Werk', 90],
            ],
        ];

        $exists = $pdo->prepare('SELECT COUNT(*) FROM pc_fields WHERE kind = ? AND name = ?');
        $insert = $pdo->prepare('INSERT INTO pc_fields (kind, slug, name, sort) VALUES (?, ?, ?, ?)');

        foreach ($defaultFields as $kind => $fields) {
            foreach ($fields as [$name, $sort]) {
                $exists->execute([$kind, $name]);
                if ((int) $exists->fetchColumn() === 0) {
                    $insert->execute([$kind, self::uniqueSlug($pdo, 'pc_fields', self::slugify($name)), $name, $sort]);
                }
            }
        }

        $defaults = [
            'site_name' => 'PrideChecker',
            'slogan' => 'Their words. Their actions. The facts.',
            'contact_email' => '',
            'items_per_page' => '20',
            'search_min_chars' => '2',
        ];
        $setting = $pdo->prepare('INSERT IGNORE INTO pc_settings (name, value) VALUES (?, ?)');
        foreach ($defaults as $name => $value) {
            $setting->execute([$name, $value]);
        }
    }

    /**
     * Admin-Konto bei Erstinstallation anlegen.
     * Rückgabe: null = angelegt; sonst Kurzgrund ('exists' | 'password' | 'name').
     */
    public static function ensureAdmin(PDO $pdo, string $username, string $password): ?string
    {
        $username = trim($username);
        if ($username === '' || mb_strlen($username) > 64) {
            return 'name';
        }
        if (strlen($password) < 8) {
            return 'password';
        }
        if ((int) $pdo->query('SELECT COUNT(*) FROM pc_users')->fetchColumn() > 0) {
            return 'exists';
        }
        $stmt = $pdo->prepare("INSERT INTO pc_users (username, password_hash, role) VALUES (?, ?, 'admin')");
        $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
        return null;
    }

    /**
     * Verbindung testen. $createDb: Datenbank anlegen, falls der Benutzer
     * das darf. Gibt eine mit der Datenbank verbundene PDO zurück.
     */
    public static function connect(string $host, string $name, string $user, string $pass, bool $createDb = false): PDO
    {
        if (!preg_match('~^[A-Za-z0-9_]+$~', $name)) {
            throw new RuntimeException('Datenbankname darf nur Buchstaben, Zahlen und Unterstriche enthalten.');
        }

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            if ($createDb) {
                $bootstrap = new PDO("mysql:host={$host};charset=utf8mb4", $user, $pass, $options);
                $bootstrap->exec(
                    "CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
                );
            }
            return new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, $options);
        } catch (\PDOException $e) {
            throw new RuntimeException('Datenbankverbindung fehlgeschlagen: ' . $e->getMessage(), 0, $e);
        }
    }

    /** Konfigurationsdatei schreiben (config/config.php). */
    public static function writeConfig(string $path, array $values): void
    {
        $esc = static fn (string $s): string => str_replace(["\\", "'"], ["\\\\", "\\'"], $s);

        $php = <<<PHP
<?php
declare(strict_types=1);
/**
 * PrideChecker — Konfiguration (erstellt vom Installer).
 * Enthält Zugangsdaten: nicht committen, nicht öffentlich ausliefern.
 */

return [
    'db' => [
        'host'    => '{$esc($values['db_host'])}',
        'name'    => '{$esc($values['db_name'])}',
        'user'    => '{$esc($values['db_user'])}',
        'pass'    => '{$esc($values['db_pass'])}',
        'charset' => 'utf8mb4',
    ],

    'install' => [
        'admin_user' => '{$esc($values['admin_user'])}',
        'admin_pass' => '{$esc($values['admin_pass'])}',
    ],

    'app' => [
        'https'   => null,
        'ip_salt' => '{$esc($values['ip_salt'])}',
    ],
];
PHP;

        if (@file_put_contents($path, $php) === false) {
            throw new RuntimeException(
                'config/config.php konnte nicht geschrieben werden — Schreibrecht für den Webserver-Benutzer prüfen.'
            );
        }
        @chmod($path, 0640);
    }

    /* ---------- Interne Helfer (eigenständig, ohne andere PC-Klassen) ------ */

    public static function slugify(string $text): string
    {
        $text = strtr($text, [
            'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        ]);
        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($ascii) && $ascii !== '') {
                $text = $ascii;
            }
        }
        $text = mb_strtolower($text);
        $text = preg_replace('~[^a-z0-9]+~u', '-', $text) ?? '';
        return trim(mb_substr($text, 0, 120), '-') ?: 'bereich';
    }

    private static function uniqueSlug(PDO $pdo, string $table, string $base): string
    {
        $check = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE slug = ?");
        $candidate = $base;
        $i = 2;
        while (true) {
            $check->execute([$candidate]);
            if ((int) $check->fetchColumn() === 0) {
                return $candidate;
            }
            $suffix = '-' . $i++;
            $candidate = mb_substr($base, 0, 120 - mb_strlen($suffix)) . $suffix;
        }
    }
}
