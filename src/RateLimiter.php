<?php
declare(strict_types=1);
/**
 * PrideChecker — Spamschutz-Ratenlimit.
 *
 * Begrenzt Hinweise/Korrekturen pro IP-Hash und Zeitfenster; begrenzt
 * auch Login-Versuche (verwendet von Auth). Der Zähler sitzt in der
 * Datenbank, damit er über mehrere PHP-Worker hinweg gilt.
 */

namespace PC;

final class RateLimiter
{
    /** Maximal 3 Hinweise/Korrekturen pro Stunde und IP-Hash. */
    public static function allowSubmission(string $ipHash): bool
    {
        $count = (int) \PC\Repositories\SubmissionRepository::recentCountByIp($ipHash, 60);
        return $count < 3;
    }

    /** Maximal 5 Login-Fehlversuche pro 15 Minuten (Benutzername+IP). */
    public static function allowLogin(string $ipHash, string $username): bool
    {
        $recent = (int) Database::value(
            'SELECT COUNT(*) FROM pc_login_attempts
             WHERE ip_hash = ? AND username = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)',
            [$ipHash, $username]
        );
        return $recent < 5;
    }

    public static function recordLoginFailure(string $ipHash, string $username): void
    {
        Database::run(
            'INSERT INTO pc_login_attempts (ip_hash, username, attempted_at) VALUES (?, ?, NOW())',
            [$ipHash, $username]
        );
    }

    /** Aufräumen: ältere Einträge löschen (vom Installer als Cron-Hinweis dokumentiert). */
    public static function prune(): void
    {
        Database::run('DELETE FROM pc_login_attempts WHERE attempted_at < (NOW() - INTERVAL 7 DAY)');
    }
}
