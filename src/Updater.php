<?php
declare(strict_types=1);
/**
 * PrideChecker — Auto-Updater.
 *
 * Zwei Kanäle:
 *   - Release (stabil): neuestes GitHub-Release, ZIP-Anhang
 *   - Dev (Test): Gitea-Zweig „main" als Archiv
 *
 * Der Tausch läuft über Umbenennungen (schnell, atomar pro Verzeichnis)
 * mit Backup unter storage/update/backup-* und Rollback bei Fehlern.
 * config/config.php, .htaccess und storage/ werden nie angetastet.
 * Ausführen als Webserver-Benutzer (z. B. www-data): webbasiert aus dem
 * Admin oder per CLI/Cron (sudo -u www-data php bin/update.php). Das
 * Deployment gehört dem Webserver-Benutzer — Sonderrechte nicht nötig.
 */

namespace PC;

use PDO;
use PC\Repositories\SettingRepository;
use RuntimeException;
use ZipArchive;

final class Updater
{
    private ?PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo;
    }

    public static function currentVersion(): string
    {
        return PC_VERSION;
    }

    /** Kanal-Konfiguration aus den Einstellungen (mit sinnvollen Defaults). */
    public function channels(): array
    {
        $channel = SettingRepository::get('update_channel', 'release');
        return [
            'github_repo'  => SettingRepository::get('update_github_repo', 'ZeroIchiro/pridechecker'),
            'gitea_url'    => rtrim(SettingRepository::get('update_gitea_url', 'http://192.168.1.2:3001'), '/'),
            'gitea_repo'   => SettingRepository::get('update_gitea_repo', 'RaineSchroeder/PrideChecker'),
            'channel'      => in_array($channel, ['release', 'dev'], true) ? $channel : 'release',
            'auto_release' => SettingRepository::get('update_auto', '1') === '1',
            'auto_dev'     => SettingRepository::get('update_auto_dev', '0') === '1',
        ];
    }

    /** Beide Kanäle prüfen; schreibt update_last_check/-result. */
    public function check(): array
    {
        $c = $this->channels();
        $result = [
            'channel'   => $c['channel'],
            'current'   => PC_VERSION,
            'release'   => null,
            'dev'       => null,
            'available' => false,
        ];

        try {
            $data = $this->httpJson("https://api.github.com/repos/{$c['github_repo']}/releases/latest");
            $version = isset($data['tag_name']) ? ltrim((string) $data['tag_name'], "vV ") : null;
            $asset = null;
            foreach ($data['assets'] ?? [] as $a) {
                if (is_string($a['browser_download_url'] ?? null)
                    && str_ends_with(strtolower($a['name'] ?? ''), '.zip')) {
                    $asset = $a['browser_download_url'];
                    break;
                }
            }
            $result['release'] = ['version' => $version, 'asset' => $asset];
            if ($version !== null && $asset !== null
                && version_compare($version, PC_VERSION, '>')
                && $c['channel'] === 'release') {
                $result['available'] = true;
            }
        } catch (RuntimeException $e) {
            $result['release'] = ['error' => $e->getMessage()];
        }

        try {
            $data = $this->httpJson("{$c['gitea_url']}/api/v1/repos/{$c['gitea_repo']}/branches/main");
            $sha = is_array($data) ? ($data['commit']['id'] ?? null) : null;
            $result['dev'] = ['sha' => $sha];
            if (is_string($sha) && $sha !== '' && $sha !== $this->setting('dev_last_sha')
                && $c['channel'] === 'dev') {
                $result['available'] = true;
            }
        } catch (RuntimeException $e) {
            $result['dev'] = ['error' => $e->getMessage()];
        }

        $this->setSetting('update_last_check', date('Y-m-d H:i:s'));
        $this->setSetting('update_last_result', (string) json_encode([
            'available' => $result['available'],
            'release'   => $result['release']['version'] ?? ($result['release']['error'] ?? null),
            'dev'       => ($result['dev']['sha'] ?? null) ? substr((string) $result['dev']['sha'], 0, 10) : ($result['dev']['error'] ?? null),
        ], JSON_UNESCAPED_UNICODE));

        return $result;
    }

    /**
     * Update einspielen.
     * @return array{status:string, message:string}
     * @throws RuntimeException bei Fehlern (Rollback erfolgt intern)
     */
    public function apply(string $channel): array
    {
        if (!in_array($channel, ['release', 'dev'], true)) {
            throw new RuntimeException(pc_t('Unbekannter Update-Kanal.'));
        }

        $workDir = PC_ROOT . '/storage/update';
        if (!is_dir($workDir) && !@mkdir($workDir, 0775, true) && !is_dir($workDir)) {
            throw new RuntimeException(pc_t('Arbeitsverzeichnis storage/update ist nicht beschreibbar.'));
        }

        $check = $this->check();
        $c = $this->channels();

        if ($channel === 'release') {
            $info = $check['release'] ?? null;
            $version = is_array($info) ? ($info['version'] ?? null) : null;
            $asset = is_array($info) ? ($info['asset'] ?? null) : null;
            if ($version === null || $asset === null) {
                throw new RuntimeException(pc_t('Kein Release-Archiv gefunden — GitHub-Repository und ZIP-Anhang prüfen.'));
            }
            if (!version_compare($version, PC_VERSION, '>')) {
                $this->setSetting('release_last_version', $version);
                return ['status' => 'up_to_date', 'message' => pc_t('Bereits aktuell (Version :version).', [':version' => PC_VERSION])];
            }
            $pkg = $workDir . '/release.zip';
            $this->download($asset, $pkg);
            $newDir = $this->extract($pkg, $workDir . '/new-release');
            $this->validateRoot($newDir);
            $manifest = $this->manifestVersion($newDir, $version);
            if (version_compare($manifest, PC_VERSION, '<=')) {
                $this->setSetting('release_last_version', $manifest);
                return ['status' => 'up_to_date', 'message' => pc_t('Bereits aktuell (Version :version).', [':version' => PC_VERSION])];
            }
            $newVersion = $manifest;
            $newSha = null;
        } else {
            $info = $check['dev'] ?? null;
            $sha = is_array($info) ? ($info['sha'] ?? null) : null;
            if (!is_string($sha) || $sha === '') {
                throw new RuntimeException(pc_t('Dev-Quelle nicht erreichbar — Gitea-URL und Repository prüfen.'));
            }
            if ($sha === $this->setting('dev_last_sha')) {
                return ['status' => 'up_to_date', 'message' => pc_t('Dev-Stand bereits übernommen.')];
            }
            $pkg = $workDir . '/dev.zip';
            $this->download("{$c['gitea_url']}/api/v1/repos/{$c['gitea_repo']}/archive/{$sha}.zip", $pkg);
            $newDir = $this->extract($pkg, $workDir . '/new-dev');
            // Gitea-Archive enthalten einen obersten Ordner <repo>-<ref>/ — Inhalt nach oben ziehen.
            $newDir = $this->flattenArchiveRoot($newDir);
            $newVersion = PC_VERSION;
            $newSha = $sha;
        }

        $this->swap($newDir);

        if ($this->pdo !== null) {
            $this->runSchemaMaintenance();
        }

        if ($channel === 'release') {
            $this->setSetting('release_last_version', (string) $newVersion);
        } else {
            $this->setSetting('dev_last_sha', (string) $newSha);
        }
        $this->setSetting('update_last_result', (string) json_encode(
            ['applied' => $channel, 'version' => $newVersion, 'sha' => $newSha ? substr((string) $newSha, 0, 10) : null],
            JSON_UNESCAPED_UNICODE
        ));
        $this->setSetting('update_last_check', date('Y-m-d H:i:s'));

        $this->cleanup($workDir);
        @unlink($pkg);

        return [
            'status'  => 'applied',
            'message' => $channel === 'release'
                ? pc_t('Update auf Version :version eingespielt.', [':version' => (string) $newVersion])
                : pc_t('Dev-Stand übernommen (Commit :sha).', [':sha' => substr((string) $newSha, 0, 10)]),
        ];
    }

    /**
     * Schema prüfen/ergänzen: fehlende Tabellen aus install/schema.sql
     * anlegen, Migrationen und Standardwerte ausführen (idempotent).
     * Repariert Deployments, deren Code aktueller ist als ihr Schema —
     * apply() steigt bei „up to date“ aus und würde das Schema sonst
     * nicht anfassen.
     * @return array{status:string, message:string}
     * @throws RuntimeException wenn danach erwartete Tabellen fehlen
     */
    public function repairSchema(): array
    {
        if ($this->pdo === null) {
            throw new RuntimeException(pc_t('Für die Schema-Prüfung ist eine Datenbankverbindung nötig.'));
        }
        $expected = self::expectedTables(PC_ROOT . '/install/schema.sql');
        $missing = array_values(array_diff($expected, $this->existingTables()));

        $this->runSchemaMaintenance();

        $stillMissing = array_values(array_diff($expected, $this->existingTables()));
        if ($stillMissing !== []) {
            throw new RuntimeException(pc_t('Schema unvollständig — es fehlen weiterhin: :tables.', [':tables' => implode(', ', $stillMissing)]));
        }
        if ($missing === []) {
            return ['status' => 'ok', 'message' => pc_t('Schema war vollständig — Migrationen und Standardwerte geprüft.')];
        }
        return ['status' => 'repaired', 'message' => pc_t('Fehlende Tabellen angelegt: :tables.', [':tables' => implode(', ', $missing)])];
    }

    /** Tabellennamen aus dem Schema-Script lesen (CREATE TABLE IF NOT EXISTS …). */
    private static function expectedTables(string $schemaFile): array
    {
        $sql = (string) file_get_contents($schemaFile);
        preg_match_all('~CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([a-zA-Z0-9_]+)`?~i', $sql, $m);
        return array_values(array_unique($m[1] ?? []));
    }

    /** Alle Tabellennamen der aktuellen Datenbank. */
    private function existingTables(): array
    {
        $names = [];
        foreach ($this->pdo->query('SHOW TABLES') as $row) {
            $names[] = (string) reset($row);
        }
        return $names;
    }

    /** Schema, Migrationen und Standardwerte (idempotent). */
    private function runSchemaMaintenance(): void
    {
        Installer::applySchema($this->pdo, PC_ROOT . '/install/schema.sql');
        Installer::migrate($this->pdo);
        // Standardwerte ergänzen (idempotent, überschreibt nichts) — damit
        // neue Defaults künftiger Versionen auch per Web-Update ankommen.
        Installer::seedDefaults($this->pdo);
    }

    /**
     * Altlasten entfernen: Top-Level-Pfade, die frühere Pakete noch mitbrachten
     * (0.3.2-ZIP: docs/, tests/, README.md), die aktuelle Paketierung aber nicht
     * mehr enthält. Innerhalb der getauschten Ordner überlebt nichts — hier geht
     * es nur um die Pfade außerhalb der Swap-Liste.
     */
    private const OBSOLETE_PATHS = ['docs', 'tests', 'README.md'];

    private function removeObsoletePaths(): void
    {
        foreach (self::OBSOLETE_PATHS as $path) {
            $full = PC_ROOT . '/' . $path;
            if (is_dir($full)) {
                $this->rrmdir($full);
            } elseif (is_file($full)) {
                @unlink($full);
            }
        }
    }

    /* ---------- Internas ---------------------------------------------------- */

    private function setting(string $key, string $default = ''): string
    {
        return $this->pdo !== null ? SettingRepository::get($key, $default) : $default;
    }

    private function setSetting(string $key, string $value): void
    {
        if ($this->pdo !== null) {
            SettingRepository::set($key, $value);
        }
    }

    private function httpJson(string $url): array
    {
        $body = $this->http($url);
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException(pc_t('Unerwartete Antwort der Update-Quelle.'));
        }
        return $data;
    }

    private function http(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_USERAGENT      => 'PrideChecker-Updater/' . PC_VERSION,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);

        if ($body === false) {
            throw new RuntimeException(pc_t('Update-Quelle nicht erreichbar.') . ' (' . $error . ')');
        }
        if ($status >= 400) {
            throw new RuntimeException(pc_t('Update-Quelle antwortete mit HTTP :status.', [':status' => (string) $status]));
        }
        return (string) $body;
    }

    private function download(string $url, string $destination): void
    {
        $ch = curl_init($url);
        $fh = fopen($destination, 'wb');
        if ($fh === false) {
            throw new RuntimeException(pc_t('Update-Paket konnte nicht gespeichert werden.'));
        }
        curl_setopt_array($ch, [
            CURLOPT_FILE           => $fh,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_USERAGENT      => 'PrideChecker-Updater/' . PC_VERSION,
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        fclose($fh);

        if ($ok === false || $status >= 400 || !is_file($destination) || filesize($destination) === 0) {
            @unlink($destination);
            throw new RuntimeException(pc_t('Update-Paket konnte nicht geladen werden (HTTP :status).', [':status' => (string) $status]));
        }
    }

    private function extract(string $zipPath, string $destDir): string
    {
        if (is_dir($destDir)) {
            $this->rrmdir($destDir);
        }
        if (!@mkdir($destDir, 0775, true) && !is_dir($destDir)) {
            throw new RuntimeException(pc_t('Entpackverzeichnis konnte nicht erstellt werden.'));
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException(pc_t('Update-Paket ist kein gültiges ZIP-Archiv.'));
        }
        if (!$zip->extractTo($destDir)) {
            $zip->close();
            throw new RuntimeException(pc_t('Update-Paket konnte nicht entpackt werden.'));
        }
        $zip->close();

        return $destDir;
    }

    private function validateRoot(string $dir): void
    {
        if (!is_file($dir . '/index.php') || !is_file($dir . '/src/bootstrap.php')) {
            throw new RuntimeException(pc_t('Update-Paket hat ein unerwartetes Format (index.php/src fehlen).'));
        }
    }

    /** Gitea-Archive packen alles in <repo>-<ref>/ — eine Ebene hochziehen. */
    private function flattenArchiveRoot(string $dir): string
    {
        $entries = array_diff(scandir($dir) ?: [], ['.', '..']);
        $entries = array_values($entries);
        if (count($entries) === 1 && is_dir($dir . '/' . $entries[0])) {
            $inner = $dir . '/' . $entries[0];
            foreach (array_diff(scandir($inner) ?: [], ['.', '..']) as $item) {
                rename($inner . '/' . $item, $dir . '/' . $item);
            }
            @rmdir($inner);
        }
        if (!is_file($dir . '/index.php') || !is_file($dir . '/src/bootstrap.php')) {
            throw new RuntimeException(pc_t('Update-Paket hat ein unerwartetes Format (index.php/src fehlen).'));
        }
        return $dir;
    }

    private function manifestVersion(string $dir, string $fallback): string
    {
        return is_file($dir . '/pc-version.txt')
            ? (trim((string) file_get_contents($dir . '/pc-version.txt')) ?: $fallback)
            : $fallback;
    }

    /**
     * Code-Tausch mit Backup und Rollback. Bewahrt auf: config/config.php,
     * .htaccess, storage/, dist/ und den Rest von config/.
     */
    private function swap(string $newDir): void
    {
        // Nur Runtime-Elemente — Deployments sollen frei von Dev-Artefakten
        // bleiben (docs/tests/README leben im Entwicklungs-Repository).
        $items = ['src', 'templates', 'assets', 'languages', 'install', 'bin',
                  'index.php', 'install.php', 'config/config.example.php'];
        $workDir = dirname($newDir);
        $backup = $workDir . '/backup-' . date('YmdHis');
        $stale = $workDir . '/stale';
        if (!is_dir($backup) && !@mkdir($backup, 0775, true)) {
            throw new RuntimeException(pc_t('Backup-Verzeichnis konnte nicht erstellt werden.'));
        }
        @mkdir($stale, 0775, true);

        $moved = [];
        try {
            foreach ($items as $item) {
                if (!file_exists($newDir . '/' . $item)) {
                    continue; // Paket ohne dieses Element → lokalen Stand behalten
                }
                if (file_exists(PC_ROOT . '/' . $item)) {
                    $target = $backup . '/' . $item;
                    @mkdir(dirname($target), 0775, true);
                    if (!rename(PC_ROOT . '/' . $item, $target)) {
                        throw new RuntimeException(pc_t('Alte Dateien konnten nicht gesichert werden (:item).', [':item' => $item]));
                    }
                    $moved[] = $item;
                }
                if (!rename($newDir . '/' . $item, PC_ROOT . '/' . $item)) {
                    throw new RuntimeException(pc_t('Neue Dateien konnten nicht eingesetzt werden (:item).', [':item' => $item]));
                }
            }
        } catch (\Throwable $e) {
            // Rollback: eingesetzte neue Elemente zur Seite räumen, Backup zurück.
            foreach ($moved as $item) {
                if (file_exists(PC_ROOT . '/' . $item)) {
                    $target = $stale . '/' . $item;
                    @mkdir(dirname($target), 0775, true);
                    @rename(PC_ROOT . '/' . $item, $target);
                }
                if (file_exists($backup . '/' . $item)) {
                    @rename($backup . '/' . $item, PC_ROOT . '/' . $item);
                }
            }
            throw new RuntimeException(pc_t('Update fehlgeschlagen — vorheriger Stand wurde wiederhergestellt.') . ' (' . $e->getMessage() . ')', 0, $e);
        } finally {
            $this->rrmdir($stale);
            $this->rrmdir($newDir);
        }

        // Altlasten früherer Pakete entfernen (z. B. docs/, tests/, README.md
        // aus 0.3.2-ZIPs, die manuell entpackt wurden).
        $this->removeObsoletePaths();

        // Ältere Backups aufräumen (neuestes behalten).
        $backups = glob($workDir . '/backup-*') ?: [];
        sort($backups);
        foreach (array_slice($backups, 0, -1) as $old) {
            $this->rrmdir($old);
        }
    }

    private function cleanup(string $workDir): void
    {
        foreach (['release.zip', 'dev.zip'] as $pkg) {
            @unlink($workDir . '/' . $pkg);
        }
        foreach (['new-release', 'new-dev'] as $dir) {
            $this->rrmdir($workDir . '/' . $dir);
        }
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $entries = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($entries as $entry) {
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
