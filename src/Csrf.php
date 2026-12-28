<?php
declare(strict_types=1);
/**
 * PrideChecker — CSRF-Schutz.
 *
 * Sessiongebundene Token für alle POST-Formulare (Admin, Login und
 * öffentliche Formulare). Nach erfolgreichem Login wird rotiert.
 */

namespace PC;

final class Csrf
{
    private const KEY = 'pc_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set(self::KEY, $token);
        }
        return $token;
    }

    public static function check(): bool
    {
        $sent  = $_POST['pc_csrf'] ?? '';
        $token = Session::get(self::KEY);
        return is_string($sent)
            && is_string($token)
            && $sent !== ''
            && hash_equals($token, $sent);
    }

    public static function rotate(): void
    {
        Session::set(self::KEY, bin2hex(random_bytes(32)));
    }
}
