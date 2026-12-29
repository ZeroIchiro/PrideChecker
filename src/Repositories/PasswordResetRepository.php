<?php
declare(strict_types=1);
/**
 * PrideChecker — Einmal-Token für Passwort-Resets.
 * Es wird ausschließlich ein SHA-256-Hash gespeichert; der Roh-Token lebt
 * nur im Mail-Link. 60 Minuten gültig, einmal nutzbar.
 */

namespace PC\Repositories;

use PC\Database;

final class PasswordResetRepository
{
    /** Neuen Token erzeugen (alte ungenutzte Tokens verfallen). Roh-Token zurück. */
    public static function create(int $userId): string
    {
        Database::run('DELETE FROM pc_password_resets WHERE user_id = ?', [$userId]);
        $raw = bin2hex(random_bytes(32));
        Database::run(
            'INSERT INTO pc_password_resets (user_id, token_hash, expires_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))',
            [$userId, hash('sha256', $raw)]
        );
        return $raw;
    }

    /** user_id für einen gültigen, ungenutzten Token (ohne ihn zu verbrauchen). */
    public static function validUserId(string $raw): ?int
    {
        $row = Database::one(
            'SELECT user_id FROM pc_password_resets
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
            [hash('sha256', $raw)]
        );
        return $row === null ? null : (int) $row['user_id'];
    }

    /** Token als benutzt markieren. */
    public static function markUsed(string $raw): void
    {
        Database::run(
            'UPDATE pc_password_resets SET used_at = NOW() WHERE token_hash = ?',
            [hash('sha256', $raw)]
        );
    }

    /** Globales Limit: max. 5 angeforderte Resets pro Stunde. */
    public static function rateOk(): bool
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM pc_password_resets WHERE created_at > (NOW() - INTERVAL 60 MINUTE)'
        ) < 5;
    }
}
