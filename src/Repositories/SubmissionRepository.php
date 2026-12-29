<?php
declare(strict_types=1);
/**
 * PrideChecker — Hinweise und Korrekturen aus der Öffentlichkeit.
 *
 * Datenschutz: IPs werden ausschließlich gesalzen gehasht gespeichert,
 * Name/E-Mail sind optional (Datenminimierung).
 */

namespace PC\Repositories;

use PC\Database;

final class SubmissionRepository
{
    /** Hinweis/Korrektur anlegen. Gibt die ID zurück. */
    public static function create(array $data): int
    {
        return Database::insert(
            'INSERT INTO pc_submissions
                (kind, stance, subject_type, subject_label, subject_id, sender_name, sender_email, message, work_year, field_slugs, field_detail, ip_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $data['kind'],
                $data['stance'],
                $data['subject_type'],
                $data['subject_label'],
                $data['subject_id'],
                $data['sender_name'],
                $data['sender_email'],
                $data['message'],
                $data['work_year'] ?? null,
                $data['field_slugs'] ?? null,
                $data['field_detail'] ?? null,
                $data['ip_hash'],
            ]
        );
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM pc_submissions WHERE id = ?', [$id]);
    }

    /** Admin-Liste mit Filtern (art, status) und Pagination. */
    public static function page(array $filters, int $page, int $perPage): array
    {
        $where = ['1=1'];
        $params = [];

        if (($filters['kind'] ?? '') !== '') {
            $where[] = 'kind = ?';
            $params[] = $filters['kind'];
        }
        if (($filters['stance'] ?? '') !== '') {
            $where[] = 'stance = ?';
            $params[] = $filters['stance'];
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'status = ?';
            $params[] = $filters['status'];
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM pc_submissions WHERE {$whereSql}", $params);

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $items = Database::all(
            "SELECT * FROM pc_submissions WHERE {$whereSql}
             ORDER BY created_at DESC, id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return ['items' => $items, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public static function setStatus(int $id, string $status, string $adminNote): bool
    {
        if (!in_array($status, ['new', 'in_review', 'accepted', 'rejected', 'resolved'], true)) {
            return false;
        }
        Database::run(
            'UPDATE pc_submissions SET status = ?, admin_note = ?, updated_at = NOW() WHERE id = ?',
            [$status, $adminNote, $id]
        );
        return true;
    }

    public static function countByStatus(): array
    {
        $rows = Database::all('SELECT status, COUNT(*) AS c FROM pc_submissions GROUP BY status');
        return array_column($rows, 'c', 'status');
    }

    /** Spamschutz: bereits eingegangene Meldungen derselben IP-Hashe in den letzten N Minuten. */
    public static function recentCountByIp(string $ipHash, int $minutes): int
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM pc_submissions
             WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL ' . max(1, $minutes) . ' MINUTE)',
            [$ipHash]
        );
    }
}
