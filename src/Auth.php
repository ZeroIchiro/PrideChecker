<?php
declare(strict_types=1);
/**
 * PrideChecker — Authentifizierung und Rollen.
 *
 * Rollen: author < editor < admin. Fähigkeiten:
 *   edit    = Inhalt anlegen/ändern (author und höher)
 *   publish = Redaktionelle Freigaben (editor und höher)
 *   manage  = Benutzerverwaltung/Einstellungen/Löschen (admin)
 */

namespace PC;

final class Auth
{
    private const SESSION_KEY = 'pc_admin_user';

    private static ?array $user = null;

    /** Aktuell angemeldeter Benutzer (id, username, role) oder null. */
    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $user = Session::get(self::SESSION_KEY);
        if (!is_array($user) || !isset($user['id'], $user['username'], $user['role'])) {
            return null;
        }
        if (!isset(self::LEVELS[$user['role']])) {
            return null;
        }
        // Idle-Timeout: 60 Minuten ohne aufgerufene Admin-Seite beendet die
        // Anmeldung (nur Admin-Sessions, öffentliche Besucher bleiben unberührt).
        $now = time();
        $lastActivity = (int) Session::get('pc_last_activity', 0);
        if ($lastActivity > 0 && ($now - $lastActivity) > self::IDLE_TIMEOUT) {
            self::logout();
            return null;
        }
        Session::set('pc_last_activity', $now);
        self::$user = $user;
        return self::$user;
    }

    public const LEVELS = ['author' => 1, 'editor' => 2, 'admin' => 3];

    /** Idle-Timeout für angemeldete Redakteure (Sekunden). */
    private const IDLE_TIMEOUT = 3600;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): ?string
    {
        return self::user()['role'] ?? null;
    }

    private static function level(): int
    {
        return self::LEVELS[self::role() ?? ''] ?? 0;
    }

    public static function can(string $capability): bool
    {
        return match ($capability) {
            'edit'    => self::level() >= self::LEVELS['author'],
            'publish' => self::level() >= self::LEVELS['editor'],
            'manage'  => self::level() >= self::LEVELS['admin'],
            default   => false,
        };
    }

    /** Router-Guard: leitet nicht angemeldete Nutzer zum Login. */
    public static function guard(string $what): bool
    {
        if ($what !== 'auth') {
            return true;
        }
        if (self::check()) {
            return true;
        }
        $target = $_SERVER['REQUEST_URI'] ?? pc_url('/admin');
        Session::set('pc_login_return', $target);
        pc_redirect('admin/login');
    }

    /**
     * Login-Versuch. Schutz vor Credential Stuffing: maximal 5 Fehlversuche
     * pro Benutzername+IP-Kombination innerhalb von 15 Minuten.
     */
    public static function attempt(string $username, string $password): bool
    {
        $username = mb_substr(trim($username), 0, 64);
        if ($username === '' || $password === '') {
            return false;
        }

        $ipHash = pc_ip_hash();
        if (!RateLimiter::allowLogin($ipHash, $username)) {
            return false;
        }

        $user = Database::one(
            'SELECT id, username, password_hash, role FROM pc_users WHERE username = ?',
            [$username]
        );

        if ($user === null || !password_verify($password, $user['password_hash'])) {
            RateLimiter::recordLoginFailure($ipHash, $username);
            return false;
        }

        Session::regenerate();
        Session::set(self::SESSION_KEY, [
            'id'       => (int) $user['id'],
            'username' => $user['username'],
            'role'     => $user['role'],
        ]);
        Csrf::rotate();
        Database::run('UPDATE pc_users SET last_login_at = NOW() WHERE id = ?', [(int) $user['id']]);
        return true;
    }

    public static function logout(): void
    {
        Session::forget(self::SESSION_KEY);
        Csrf::rotate();
    }
}
