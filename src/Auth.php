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

use PC\Database;
use PC\Repositories\UserRepository;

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
        $sessionUser = Session::get(self::SESSION_KEY);
        if (!is_array($sessionUser) || !isset($sessionUser['id'], $sessionUser['username'], $sessionUser['role'])) {
            return null;
        }
        if (!isset(self::LEVELS[$sessionUser['role']])) {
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
        // Live-Gegenprüfung gegen die Datenbank: Deaktivierung greift sofort,
        // Rollen-Änderungen werden in die Session übernommen.
        $row = \PC\Repositories\UserRepository::findById((int) $sessionUser['id']);
        if ($row === null || (int) $row['active'] !== 1) {
            self::logout();
            return null;
        }
        if ($row['role'] !== $sessionUser['role']) {
            Session::set(self::SESSION_KEY, [
                'id'       => (int) $row['id'],
                'username' => $row['username'],
                'role'     => $row['role'],
            ]);
            $sessionUser['role'] = $row['role'];
        }
        Session::set('pc_last_activity', $now);
        self::$user = $sessionUser;
        return self::$user;
    }

    public const LEVELS = ['editor' => 1, 'admin' => 2];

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
            'edit'    => self::level() >= self::LEVELS['editor'],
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
            'SELECT id, username, password_hash, role, active FROM pc_users WHERE username = ?',
            [$username]
        );

        if ($user === null || !password_verify($password, $user['password_hash'])) {
            RateLimiter::recordLoginFailure($ipHash, $username);
            return false;
        }
        if ((int) $user['active'] !== 1) {
            // Deaktivierte Konten: bewusst dieselbe generische Meldung.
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
