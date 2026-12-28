<?php
declare(strict_types=1);
/**
 * PrideChecker — Update-Dienst (nur CLI; für Cron und manuelle Läufe).
 *
 *   php bin/update.php --check        Beide Kanäle prüfen, Status ausgeben
 *   php bin/update.php --auto         Prüfen und gemäß Einstellungen einspielen
 *                                     (Release wenn update_auto=1, Dev wenn
 *                                     update_auto_dev=1)
 *   php bin/update.php --apply=release|dev
 *                                     Update erzwingen/kanalfest einspielen
 *
 * Empfohlener Cron (als Webserver-Benutzer ausführen — der Benutzer, dem
 * das Deployment gehört; z. B. www-data, bei ISPConfig web2):
 *   17 4 * * * cd /pfad/zu/pridechecker && sudo -u <webserver-benutzer> php bin/update.php --auto >> storage/update/cron.log 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Nur über die Kommandozeile ausführen.\n");
}

require dirname(__DIR__) . '/src/bootstrap.php';

use PC\Database;
use PC\Updater;

$argv = $_SERVER['argv'] ?? [];
$mode = 'check';
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--auto') {
        $mode = 'auto';
    } elseif (str_starts_with($arg, '--apply=')) {
        $mode = 'apply';
        $applyChannel = substr($arg, 8);
    }
}

try {
    $pdo = Database::pdo();
} catch (RuntimeException $e) {
    fwrite(STDERR, "FEHLER: Datenbank nicht erreichbar — {$e->getMessage()}\n");
    exit(1);
}

$updater = new Updater($pdo);

/** Lokale, uncommittete Änderungen? (Dev-Swap würde sie überschreiben.) */
function gitDirty(): bool
{
    exec('git status --porcelain 2>/dev/null', $out, $rc);
    return $rc === 0 && $out !== [];
}

try {
    if ($mode === 'check') {
        $result = $updater->check();
        printf("Installiert: %s\n", $result['current']);
        printf("Release-Kanal (GitHub): %s\n", $result['release']['version'] ?? ('Fehler: ' . ($result['release']['error'] ?? '?')));
        printf("Dev-Kanal (Gitea main): %s\n", ($result['dev']['sha'] ?? null) ? substr((string) $result['dev']['sha'], 0, 10) : ('Fehler: ' . ($result['dev']['error'] ?? '?')));
        printf("Kanal: %s — Update %s\n", $result['channel'], $result['available'] ? 'VERFÜGBAR' : 'nicht nötig');
        exit(0);
    }

    if ($mode === 'auto') {
        $result = $updater->check();
        $channels = $updater->channels();
        if ($result['available'] && $channels['channel'] === 'release' && $channels['auto_release']) {
            $outcome = $updater->apply('release');
            echo $outcome['message'] . "\n";
            exit(0);
        }
        if (($result['dev']['sha'] ?? '') !== '' && $channels['auto_dev']) {
            if (gitDirty() && !in_array('--force', $argv, true)) {
                echo "ÜBERSPRUNGEN: Dev-Update bei uncommitteten Änderungen gesperrt (--force erzwingt).\n";
                exit(0);
            }
            $outcome = $updater->apply('dev');
            echo $outcome['message'] . "\n";
            exit(0);
        }
        echo 'Kein automatisches Update: ';
        echo $result['available'] ? 'Kanal-Updates sind deaktiviert (Einstellungen).' : 'alles aktuell.';
        echo "\n";
        exit(0);
    }

    // --apply=release|dev
    $channel = $applyChannel ?? '';
    if ($channel === 'dev' && gitDirty() && !in_array('--force', $argv, true)) {
        fwrite(STDERR, "ABBRUCH: Es gibt uncommittete Änderungen im Code — ein Dev-Update würde "
            . "sie überschreiben. Erst committen oder mit --force erzwingen.\n");
        exit(1);
    }
    $outcome = $updater->apply($channel);
    echo $outcome['message'] . "\n";
    exit(0);
} catch (RuntimeException $e) {
    fwrite(STDERR, "FEHLER: {$e->getMessage()}\n");
    exit(1);
}
