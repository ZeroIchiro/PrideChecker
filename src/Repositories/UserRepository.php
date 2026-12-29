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

    public static function findById(int $id): ?array
    {
        return Database::one('SELECT id, username, password_hash, role, email, active FROM pc_users WHERE id = ?', [$id]);
    }

    public static function updateEmail(int $id, string $email): void
    {
        Database::run('UPDATE pc_users SET email = ? WHERE id = ?', [$email, $id]);
    }

    public static function updateRole(int $id, string $role): void
    {
        Database::run('UPDATE pc_users SET role = ? WHERE id = ?', [$role, $id]);
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::run('UPDATE pc_users SET active = ? WHERE id = ?', [$active ? 1 : 0, $id]);
    }

    public static function countActiveAdmins(): int
    {
        return (int) Database::value("SELECT COUNT(*) FROM pc_users WHERE role = 'admin' AND active = 1");
    }

    /** Alle Konten für die Benutzerverwaltung. */
    public static function allUsers(): array
    {
        return Database::all(
            'SELECT id, username, role, email, active, created_at, last_login_at FROM pc_users ORDER BY username'
        );
    }

    public static function create(string $username, string $password, string $role, string $email): int
    {
        return Database::insert(
            'INSERT INTO pc_users (username, password_hash, role, email) VALUES (?, ?, ?, ?)',
            [$username, password_hash($password, PASSWORD_DEFAULT), $role, $email !== '' ? $email : null]
        );
    }
}
