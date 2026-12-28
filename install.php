<?php
declare(strict_types=1);
/**
 * PrideChecker — Web-Installer (standalone, ohne App-Bootstrap).
 *
 * Läuft nur, solange config/config.php NICHT existiert; danach zeigt die
 * Datei ausschließlich eine Sperrseite an. URL: /install.php (bzw.
 * <Pfad>/install.php bei Installation in einem Unterordner).
 */

define('PC_ROOT', __DIR__);
define('PC_VERSION', '0.3.2');
require PC_ROOT . '/src/Installer.php';
require PC_ROOT . '/src/Slugger.php';

use PC\Installer;

mb_internal_encoding('UTF-8');

$configPath = PC_ROOT . '/config/config.php';
$installed = is_file($configPath);

/* ---------- Session + CSRF ---------- */
session_name('PCINSTALL');
session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function render(string $body, array $errors = [], array $values = []): never
{
    http_response_code($errors === [] ? 200 : 422);
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>PrideChecker — Installation</title>
<style>
:root { --bg:#0B1220; --alt:#152138; --card:#1B2940; --accent:#7755DF; --accentl:#B99AFF;
        --text:#EAF0FB; --muted:#BBC7DA; --border:#26354F; --danger:#E5484D; }
* { box-sizing: border-box; }
body { margin:0; padding:2rem 1rem; background:var(--bg); color:var(--text);
       font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
.wrap { width:min(760px,100%); margin:0 auto; }
h1 { font-size:1.5rem; margin:0 0 .3em; }
.lead { color:var(--muted); margin:0 0 1.5rem; }
.card { background:var(--card); border:1px solid var(--border); border-radius:14px; padding:1.4rem; margin-bottom:1.2rem; }
h2 { font-size:1.05rem; margin:0 0 .8em; }
.req { display:grid; gap:.5rem; margin:0; padding:0; list-style:none; }
.req li { display:flex; gap:.6rem; align-items:baseline; }
.ok { color:#7fd493; } .bad { color:#ff9a9d; }
label { display:block; font-weight:600; font-size:.92rem; margin:.9rem 0 .25rem; }
input[type=text],input[type=password] { width:100%; padding:.6em .8em; font:inherit; color:var(--text);
       background:var(--alt); border:1px solid var(--border); border-radius:9px; }
.hint { color:var(--muted); font-size:.82rem; margin:.2rem 0 0; }
.grid { display:grid; gap:1rem; grid-template-columns:1fr; }
@media(min-width:640px){ .grid{grid-template-columns:1fr 1fr;} }
.check { display:flex; gap:.5rem; align-items:center; margin:1rem 0 0; font-size:.9rem; }
button { margin-top:1.3rem; padding:.7em 1.4em; font:inherit; font-weight:700; color:#fff;
         background:var(--accent); border:0; border-radius:9px; cursor:pointer; }
.err { background:rgba(229,72,77,.12); border:1px solid rgba(229,72,77,.5); border-radius:9px;
       padding:.7em 1em; margin:.8rem 0; }
.foot { color:var(--muted); font-size:.8rem; margin-top:1.4rem; }
a { color:var(--accentl); }
code { background:var(--alt); padding:.1em .4em; border-radius:5px; font-size:.85em; }
ul.next { margin:.4rem 0 0; padding-left:1.2rem; }
</style>
</head>
<body>
<div class="wrap">
    <h1>PrideChecker — Installation</h1>
    <p class="lead">Richtet Datenbank, Schema, Standarddaten und das Admin-Konto ein. Version <?= e(PC_VERSION) ?></p>
    <?= $body ?>
</div>
</body>
</html>
<?php
    exit;
}

/* ---------- Gesperrt: Installation existiert bereits ---------- */
if ($installed) {
    render(
        '<div class="card">'
        . '<h2>Bereits installiert</h2>'
        . '<p>Eine Konfiguration (<code>config/config.php</code>) existiert — die Anwendung '
        . 'ist bereits eingerichtet. Der Installer bleibt aus Sicherheitsgründen inaktiv.</p>'
        . '<p><a href="' . e(pcBaseGuess()) . 'admin/">Zur Redaktions-Anmeldung</a></p>'
        . '<p class="hint">Für eine Neuinstallation: config/config.php entfernen (Datenbank bleibt '
        . 'bestehen, Schema ist idempotent) oder bin/uninstall.php nutzen.</p>'
        . '</div>'
    );
}

/* Nur für den Fall, dass install.php außerhalb des App-Baums inkludiert wird. */
if (!defined('PC_VERSION')) {
    define('PC_VERSION', '0.3.2');
}

function pcBaseGuess(): string
{
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($dir === '/' || $dir === '.') ? '/' : $dir . '/';
}

/* ---------- Voraussetzungen ---------- */
$requirements = Installer::requirements(PC_ROOT);
$allOk = true;
foreach ($requirements as $r) {
    if (!$r['ok']) {
        $allOk = false;
    }
}

$errors = [];
$values = [
    'db_host'    => 'localhost',
    'db_name'    => 'pridechecker',
    'db_user'    => 'pridechecker',
    'db_pass'    => '',
    'create_db'  => true,
    'admin_user' => 'admin',
    'admin_pass' => '',
];

$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        $errors[] = 'Sicherheitstoken ungültig — bitte Seite neu laden und erneut senden.';
    } else {
        foreach ($values as $key => $_) {
            if (array_key_exists($key, $_POST)) {
                $values[$key] = is_string($_POST[$key]) ? trim($_POST[$key]) : $values[$key];
            }
        }
        $values['create_db'] = !empty($_POST['create_db']);

        if ($values['db_host'] === '' || $values['db_name'] === '' || $values['db_user'] === '') {
            $errors[] = 'Datenbank-Host, -Name und -Benutzer sind erforderlich.';
        }
        if (mb_strlen($values['admin_user']) < 1 || mb_strlen($values['admin_user']) > 64) {
            $errors[] = 'Admin-Benutzername: 1–64 Zeichen.';
        }
        if (strlen($values['admin_pass']) < 8) {
            $errors[] = 'Admin-Passwort: mindestens 8 Zeichen.';
        }

        if ($errors === []) {
            if (!$allOk) {
                $errors[] = 'Die Voraussetzungen sind nicht erfüllt (siehe Liste oben).';
            } else {
                try {
                    $pdo = Installer::connect(
                        $values['db_host'], $values['db_name'],
                        $values['db_user'], $values['db_pass'],
                        $values['create_db']
                    );
                    Installer::applySchema($pdo, PC_ROOT . '/install/schema.sql');
                    Installer::migrate($pdo);
                    Installer::seedDefaults($pdo);
                    $adminResult = Installer::ensureAdmin($pdo, $values['admin_user'], $values['admin_pass']);

                    $adminNotes = [
                        'exists'   => 'Es existieren bereits Benutzerkonten — kein neues Admin-Konto angelegt.',
                        'password' => 'Kein Admin-Konto angelegt: Passwort zu kurz (mindestens 8 Zeichen).',
                        'name'     => 'Kein Admin-Konto angelegt: Benutzername ungültig.',
                    ];

                    $values['ip_salt'] = bin2hex(random_bytes(16));
                    Installer::writeConfig($configPath, $values);

                    session_destroy();
                    $done = true;
                } catch (RuntimeException $e) {
                    $errors[] = $e->getMessage();
                }
            }
        }
    }
}

/* ---------- Ausgabe ---------- */
if ($done) {
    $adminNote = isset($adminResult) && $adminResult !== null ? ($adminNotes[$adminResult] ?? '') : '';
    render(
        '<div class="card">'
        . '<h2>✓ Installation abgeschlossen</h2>'
        . '<p>Schema, Standarddaten und Konfiguration wurden angelegt.</p>'
        . ($adminNote !== '' ? '<p class="hint">' . e($adminNote) . '</p>' : '')
        . '<ul class="next">'
        . '<li><a href="' . e(pcBaseGuess()) . 'admin/">Redaktions-Anmeldung öffnen</a> — Benutzer: <code>'
            . e($values['admin_user']) . '</code>, Passwort wie im Formular angegeben.</li>'
        . '<li>Zugangsdaten in <code>config/config.php</code> liegen; Schreibrecht für den '
            . 'Webserver-Benutzer auf <code>config/</code> jetzt wieder entziehen '
            . '(z. B. <code>chown raine config/config.php &amp;&amp; chmod 640 config/config.php</code>).</li>'
        . '<li>Der Installer ist ab jetzt gesperrt (diese Seite zeigt nur noch einen Hinweis).</li>'
        . '</ul>'
        . '</div>'
    );
}

$errorHtml = '';
if ($errors !== []) {
    $errorHtml = '<div class="err"><ul style="margin:0;padding-left:1.1em">';
    foreach ($errors as $err) {
        $errorHtml .= '<li>' . e($err) . '</li>';
    }
    $errorHtml .= '</ul></div>';
}

$reqHtml = '<ul class="req">';
foreach ($requirements as $r) {
    $reqHtml .= '<li><span class="' . ($r['ok'] ? 'ok">✓' : 'bad">✗') . '</span> '
        . e($r['label']) . ' <span class="hint">' . e($r['detail']) . '</span></li>';
}
$reqHtml .= '</ul>';

$v = static fn (string $key): string => e((string) ($values[$key] ?? ''));

$fDbHost   = $v('db_host');
$fDbName   = $v('db_name');
$fDbUser   = $v('db_user');
$fDbPass   = $v('db_pass');
$fAdmUser  = $v('admin_user');
$checked   = $values['create_db'] ? ' checked' : '';

$formHtml = <<<HTML
$errorHtml
<div class="card">
    <h2>Voraussetzungen</h2>
    $reqHtml
</div>
<form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="{$csrf}">
    <div class="card">
        <h2>Datenbank</h2>
        <div class="grid">
            <div>
                <label for="db_host">Host</label>
                <input type="text" id="db_host" name="db_host" value="{$fDbHost}" required>
                <p class="hint">„localhost“ nutzt den Unix-Socket.</p>
            </div>
            <div>
                <label for="db_name">Datenbankname</label>
                <input type="text" id="db_name" name="db_name" value="{$fDbName}" required>
            </div>
            <div>
                <label for="db_user">Benutzer</label>
                <input type="text" id="db_user" name="db_user" value="{$fDbUser}" required>
            </div>
            <div>
                <label for="db_pass">Passwort</label>
                <input type="password" id="db_pass" name="db_pass" value="{$fDbPass}">
            </div>
        </div>
        <label class="check"><input type="checkbox" name="create_db" value="1"{$checked}>
        Datenbank anlegen, falls sie nicht existiert (benötigt das Recht CREATE für den Benutzer)</label>
    </div>
    <div class="card">
        <h2>Admin-Konto</h2>
        <div class="grid">
            <div>
                <label for="admin_user">Benutzername</label>
                <input type="text" id="admin_user" name="admin_user" value="{$fAdmUser}" required>
            </div>
            <div>
                <label for="admin_pass">Passwort (mindestens 8 Zeichen)</label>
                <input type="password" id="admin_pass" name="admin_pass" required>
            </div>
        </div>
        <p class="hint">Wird nur beim ersten Installationslauf verwendet; danach kann es aus der
        Konfiguration entfernt werden. Vorhandene Konten werden nie überschrieben.</p>
    </div>
    <button type="submit">Installation starten</button>
</form>
<p class="foot">Alternativ per Kommandozeile: <code>php bin/install.php</code> — siehe docs/INSTALL.md.</p>
HTML;

render($formHtml, $errors !== [] ? ['form'] : []);
