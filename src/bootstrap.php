<?php
declare(strict_types=1);
/**
 * PrideChecker — Bootstrap.
 *
 * Autoloader (Namespace PC\ → src/), Konfiguration, Session und
 * grundlegende Sicherheits-Header. Wird ausschließlich vom
 * Frontcontroller (index.php) bzw. von bin/*.php eingebunden.
 */

define('PC_ROOT', dirname(__DIR__));
define('PC_VERSION', '0.3.10');

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Berlin');
error_reporting(E_ALL);
ini_set('display_errors', '0'); // Fehler landen im Log, nie im Ausgabestrom.
ini_set('log_errors', '1');

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'PC\\')) {
        return;
    }
    $file = PC_ROOT . '/src/' . str_replace('\\', '/', substr($class, 3)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

if (!is_file(PC_ROOT . '/config/config.php')) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "PrideChecker ist nicht konfiguriert.\n" .
            "Kopiere config/config.example.php zu config/config.php und setze die Werte.\n" .
            "Anleitung: docs/INSTALL.md\n");
        exit(1);
    }
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "PrideChecker ist nicht konfiguriert. Siehe docs/INSTALL.md.";
    exit(1);
}

$pcConfig = require PC_ROOT . '/config/config.php';
if (!is_array($pcConfig)) {
    throw new RuntimeException('config/config.php muss ein Array zurückgeben.');
}
define('PC_CONFIG', $pcConfig);
unset($pcConfig);

// Funktionen (pc_e, pc_url, …) können nicht über den Autoloader geladen werden.
require_once __DIR__ . '/Support.php';

PC\Session::start();
PC\I18n::init();

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()');
    header('Content-Type: text/html; charset=utf-8');
    if (\PC\Session::isHttps()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    // CSP: keine Inline-Scripts im Projekt (nur externe Dateien); Inline-Styles
    // sind bewusst erlaubt. frame-ancestors verhindert Klickjacking-Rahmen.
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
}
