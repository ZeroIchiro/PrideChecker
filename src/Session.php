<?php
declare(strict_types=1);
/**
 * PrideChecker — Session-Handling.
 *
 * Harte Cookie-Flags, einheitlicher Session-Start, ID-Rotation nach Login.
 */

namespace PC;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        $secure = self::isHttps() || ((PC_CONFIG['app']['https'] ?? null) === true);

        session_name('PCSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => pc_base_path() ?: '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function isHttps(): bool
    {
        $https = $_SERVER['HTTPS'] ?? null;
        $fwd   = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;
        return $https === 'on' || $https === '1' || $fwd === 'https';
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Einmalige Fehlermeldung für das Login-Formular. */
    public static function takeLoginError(): ?string
    {
        $error = self::get('pc_login_error');
        self::forget('pc_login_error');
        return is_string($error) && $error !== '' ? $error : null;
    }

    public static function destroy(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', [
                    'expires'  => time() - 42000,
                    'path'     => $p['path'],
                    'secure'   => $p['secure'],
                    'httponly' => $p['httponly'],
                    'samesite' => $p['samesite'],
                ]);
            }
            session_destroy();
        }
    }
}
