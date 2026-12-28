<?php
declare(strict_types=1);
/**
 * PrideChecker — Frontcontroller.
 *
 * Alle öffentlichen und administrativen Anfragen laufen über diese Datei.
 * Sie bindet den Bootstrap und übergibt an den Router.
 */

require __DIR__ . '/src/bootstrap.php';

PC\Router::dispatch();
