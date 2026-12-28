<?php
declare(strict_types=1);
/**
 * PrideChecker — Benutzer und Einstellungen.
 */

namespace PC\Repositories;

use PC\Database;

final class UserRepository
{
    public static function findByUsername(string $username): ?array
    {
        return Database::one('SELECT * FROM pc_users WHERE username = ?', [$username]);
    }

    /** Erstinstallation: Admin anlegen, falls noch kein Benutzer existiert. */
    public static function ensureAdmin(string $username, string $password): bool
    {
        $username = \PC\Validator::text($username, 64);
        if ($username === '' || strlen($password) < 8) {
            return false;
        }
        if (Database::value('SELECT COUNT(*) FROM pc_users') !== 0) {
            return false; // Bestehende Konten werden nie überschrieben.
        }
        Database::run(
            "INSERT INTO pc_users (username, password_hash, role) VALUES (?, ?, 'admin')",
            [$username, password_hash($password, PASSWORD_DEFAULT)]
        );
        return true;
    }

    public static function count(): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM pc_users');
    }

    public static function updatePassword(int $id, string $password): void
    {
        Database::run('UPDATE pc_users SET password_hash = ? WHERE id = ?', [
            password_hash($password, PASSWORD_DEFAULT), $id,
        ]);
    }
}
