<?php
declare(strict_types=1);
/**
 * PrideChecker — Quellen-Repository.
 * Öffentliche Abfragen filtern auf review_status = 'published'.
 */

namespace PC\Repositories;

use PC\Database;
use PC\Slugger;

final class SourceRepository
{
    public const TABLE = 'pc_sources';

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
    }

    /**
     * Öffentliche Quellen-Liste (für Detailseiten/Transparenzberichte).
     * @return array{items: list<array>, total: int, pages: int, page: int}
     */
    public static function publishedPage(array $filters, int $page, int $perPage): array
    {
        $where = ["s.review_status = 'published'"];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(s.title LIKE ? OR s.publisher LIKE ? OR s.author LIKE ?)';
            $like = '%' . PersonRepository::escapeLike($q) . '%';
            array_push($params, $like, $like, $like);
        }

        $type = trim((string) ($filters['type'] ?? ''));
        if ($type !== '' && self::isValidType($type)) {
            $where[] = 's.source_type = ?';
            $params[] = $type;
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value(
            "SELECT COUNT(*) FROM pc_sources s WHERE {$whereSql}",
            $params
        );

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $items = Database::all(
            "SELECT s.id, s.slug, s.title, s.url, s.publisher, s.author, s.published_at,
                    s.archive_url, s.source_type,
                    (SELECT COUNT(*) FROM pc_activity_sources asrc
                       JOIN pc_activities a ON a.id = asrc.activity_id
                      WHERE asrc.source_id = s.id AND a.review_status = 'published') AS activity_count
             FROM pc_sources s
             WHERE {$whereSql}
             ORDER BY s.published_at IS NULL, s.published_at DESC, s.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return ['items' => $items, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public static function countByStatus(): array
    {
        $rows = Database::all(
            'SELECT review_status, COUNT(*) AS c FROM ' . self::TABLE . ' GROUP BY review_status'
        );
        return array_column($rows, 'c', 'review_status');
    }

    public static function isValidType(string $type): bool
    {
        return in_array($type, ['interview', 'statement', 'social', 'press', 'official', 'other'], true);
    }

    public static function nextSlug(string $title, int $ignoreId = 0): string
    {
        return Slugger::unique(self::TABLE, Slugger::slugify($title), $ignoreId);
    }
}
