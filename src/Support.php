<?php
declare(strict_types=1);
/**
 * PrideChecker — Globale Template- und HTTP-Helfer.
 *
 * bewusst klein gehaltene Funktions-API, die Templates sicher nutzen:
 * pc_e() für kontextgerechtes Escaping, pc_url()/pc_asset() für Pfad-
 * unabhängige Links (Installation im Docroot oder in Unterordnern).
 */

use PC\Database;
use PC\Session;

/** Basis-Pfad der Installation, z. B. "/pridechecker" oder "". */
function pc_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    $base = ($dir === '/' || $dir === '.') ? '' : $dir;
    return $base;
}

/** URL innerhalb der Anwendung, z. B. pc_url('datenbank'). */
function pc_url(string $path = ''): string
{
    return pc_base_path() . '/' . ltrim($path, '/');
}

function pc_asset(string $path): string
{
    return pc_url('assets/' . ltrim($path, '/'));
}

/** Übersetzung mit Platzhaltern: pc_t(':n Personen', [':n' => 5]). */
function pc_t(string $key, array $replace = []): string
{
    $text = PC\I18n::translate($key);
    foreach ($replace as $name => $value) {
        $text = str_replace(':' . ltrim((string) $name, ':'), (string) $value, $text);
    }
    return $text;
}

/** Link auf die aktuelle Seite in einer anderen Sprache. */
function pc_lang_switch_url(string $locale): string
{
    $uri = $_SERVER['REQUEST_URI'] ?? pc_url();
    $query = [];
    if (str_contains($uri, '?')) {
        [$path, $queryString] = explode('?', $uri, 2);
        parse_str($queryString, $query);
    } else {
        $path = $uri;
    }
    $query['lang'] = $locale;
    return $path . '?' . http_build_query($query);
}

/** HTML-Escaping (immer für Ausgaben verwenden). */
function pc_e(null|string|int|float $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL für HTML-Attribute escappen (href/src). */
function pc_attr_url(string $url): string
{
    if (preg_match('~^https?://~i', $url) !== 1) {
        return '';
    }
    return pc_e($url);
}

function pc_redirect(string $path): never
{
    header('Location: ' . pc_url($path));
    exit;
}

/** JSON-Antwort beenden. */
function pc_json(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function pc_flash_set(string $type, string $message): void
{
    Session::set('pc_flash', ['type' => $type, 'message' => $message]);
}

/** Flash-Nachricht einmalig auslesen. */
function pc_flash_take(): ?array
{
    $flash = Session::get('pc_flash');
    Session::forget('pc_flash');
    return is_array($flash) ? $flash : null;
}

/** Verstecktes CSRF-Feld für Formulare. */
function pc_csrf_field(): string
{
    return '<input type="hidden" name="pc_csrf" value="' . pc_e(PC\Csrf::token()) . '">';
}

/**
 * Template rendern. $template ist relativ zu templates/, $vars werden
 * extrahiert. Layout optional ('layout', 'admin/layout' oder null).
 */
function pc_render(string $template, array $vars = [], ?string $title = null, array $options = []): void
{
    $vars['page_title'] = $title ?? ($vars['page_title'] ?? null);
    extract($vars, EXTR_SKIP);

    ob_start();
    require PC_ROOT . '/templates/' . $template . '.phtml';
    $content = (string) ob_get_clean();

    $layout = $options['layout'] ?? 'layout';
    if ($layout === null) {
        echo $content;
        return;
    }

    $layoutVars = [
        'content'     => $content,
        'page_title'  => $vars['page_title'],
        'nav_active'  => $options['nav'] ?? '',
        'auth_user'   => PC\Auth::user(),
    ];
    extract($layoutVars, EXTR_SKIP);
    require PC_ROOT . '/templates/' . $layout . '.phtml';
}

/** Einstellung aus pc_settings (gecacht). */
function pc_setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (Database::all('SELECT name, value FROM pc_settings') as $row) {
                $cache[$row['name']] = (string) $row['value'];
            }
        } catch (Throwable) {
            // Vor der Installation: Fallback auf Defaults.
        }
    }
    return $cache[$key] ?? $default;
}

function pc_format_date(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return '';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return $iso;
    }
    return PC\I18n::locale() === 'en' ? date('M j, Y', $ts) : date('d.m.Y', $ts);
}

function pc_format_datetime(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return '';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return $iso;
    }
    return PC\I18n::locale() === 'en' ? date('M j, Y H:i', $ts) : date('d.m.Y H:i', $ts);
}

/** Erstes Textstück für Karten/Listen. */
function pc_excerpt(?string $text, int $length = 180): string
{
    $text = trim((string) preg_replace('~\s+~u', ' ', (string) $text));
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $length)) . ' …';
}

/** Gehashte IP für Spamschutz/Datenminimierung (rohe IPs werden nie gespeichert). */
function pc_ip_hash(): string
{
    $salt = (string) (PC_CONFIG['app']['ip_salt'] ?? PC_ROOT);
    return hash('sha256', $salt . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'cli'));
}

/** Gültige Haltungen (Wert => Anzeige-Label). */
function pc_stances(): array
{
    return [
        'pro'         => 'Pro',
        'anti'        => 'Anti',
        'mixed'       => 'Teils-Teils',
        'unconfirmed' => 'Unbestätigt',
    ];
}

/** Anzeige-Label einer Haltung (leer bei unbekannt/leer). */
function pc_stance_label(?string $stance): string
{
    return pc_stances()[(string) $stance] ?? '';
}

/* ---------- Bezeichnungen ---------- */

function pc_status_label(string $status): string
{
    return pc_t([
        'draft'          => 'Entwurf',
        'in_review'      => 'In Prüfung',
        'published'      => 'Freigegeben',
        'needs_revision' => 'Überarbeitung erforderlich',
        'archived'       => 'Archiviert',
    ][$status] ?? $status);
}

function pc_status_class(string $status): string
{
    return [
        'draft'          => 'is-draft',
        'in_review'      => 'is-review',
        'published'      => 'is-published',
        'needs_revision' => 'is-revision',
        'archived'       => 'is-archived',
    ][$status] ?? '';
}

function pc_category_label(string $category): string
{
    return pc_t([
        'statement'            => 'Öffentliche Aussage',
        'political_engagement' => 'Politisches Engagement',
        'funding'              => 'Finanzielle Unterstützung',
        'org_support'          => 'Unterstützung einer Organisation',
        'campaign'             => 'Teilnahme an Kampagnen',
        'other'                => 'Sonstige dokumentierte Aktivität',
    ][$category] ?? $category);
}

function pc_source_type_label(string $type): string
{
    return pc_t([
        'interview' => 'Originalinterview',
        'statement' => 'Öffentliche Erklärung',
        'social'    => 'Social-Media-Beitrag',
        'press'     => 'Pressebericht',
        'official'  => 'Offizielles Dokument',
        'other'     => 'Sonstige Quelle',
    ][$type] ?? $type);
}

function pc_rel_kind_label(string $kind): string
{
    return pc_t([
        'member'    => 'Mitgliedschaft',
        'founder'   => 'Gründung',
        'donor'     => 'Finanzielle Unterstützung',
        'supporter' => 'Öffentliche Unterstützung',
        'employee'  => 'Anstellung/Mandat',
        'other'     => 'Sonstige Verbindung',
    ][$kind] ?? $kind);
}

function pc_source_class_label(string $type): string
{
    // Quellenklasse: Alle direkt dokumentierten Typen gelten als Primärquellen,
    // Presseberichte als Sekundärquellen.
    return pc_t($type === 'press' ? 'Sekundärquelle' : 'Primärquelle');
}
