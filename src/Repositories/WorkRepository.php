<?php
declare(strict_types=1);
/**
 * PrideChecker — Werke-Repository.
 * Öffentliche Abfragen filtern auf review_status = 'published'.
 */

namespace PC\Repositories;

use PC\Database;
use PC\Slugger;

final class WorkRepository
{
    public const TABLE = 'pc_works';

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
    }

    public static function findBySlug(string $slug, bool $publicOnly = false): ?array
    {
        $sql = 'SELECT * FROM ' . self::TABLE . ' WHERE slug = ?';
        if ($publicOnly) {
            $sql .= " AND review_status = 'published'";
        }
        return Database::one($sql . ' LIMIT 1', [$slug]);
    }

    /**
     * Öffentliche Liste mit Filtern (q, feld/medienart, haltung) und Pagination.
     * @return array{items: list<array>, total: int, pages: int, page: int}
     */
    public static function publishedPage(array $filters, int $page, int $perPage): array
    {
        $where = ["w.review_status = 'published'"];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(w.title LIKE ? OR w.description LIKE ? OR EXISTS (
                SELECT 1 FROM pc_work_titles wt
                 WHERE wt.werk_id = w.id AND wt.title LIKE ?))';
            $like = '%' . PersonRepository::escapeLike($q) . '%';
            array_push($params, $like, $like, $like);
        }

        $fieldSlug = trim((string) ($filters['field'] ?? ''));
        if ($fieldSlug !== '') {
            $where[] = 'EXISTS (
                SELECT 1 FROM pc_work_fields wf
                JOIN pc_fields f ON f.id = wf.field_id
                WHERE wf.werk_id = w.id AND f.slug = ? AND f.kind = "werk")';
            $params[] = $fieldSlug;
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value(
            "SELECT COUNT(*) FROM pc_works w WHERE {$whereSql}",
            $params
        );

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $items = Database::all(
            "SELECT w.id, w.slug, w.title, w.year, w.description,
                    (SELECT GROUP_CONCAT(f.name ORDER BY f.sort, f.name SEPARATOR ', ')
                       FROM pc_work_fields wf JOIN pc_fields f ON f.id = wf.field_id
                      WHERE wf.werk_id = w.id) AS field_names,
                    (SELECT GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ', ')
                       FROM pc_work_persons wp JOIN pc_persons p ON p.id = wp.person_id
                      WHERE wp.werk_id = w.id AND p.review_status = 'published') AS person_names
             FROM pc_works w
             WHERE {$whereSql}
             ORDER BY w.title COLLATE utf8mb4_unicode_ci ASC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return ['items' => $items, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Detail: Medienarten, beteiligte Personen (mit Rolle, öffentlich). */
    public static function detail(array $werk): array
    {
        $id = (int) $werk['id'];

        $fields = Database::all(
            'SELECT f.id, f.slug, f.name FROM pc_work_fields wf
             JOIN pc_fields f ON f.id = wf.field_id
             WHERE wf.werk_id = ? ORDER BY f.sort, f.name',
            [$id]
        );

        $persons = Database::all(
            "SELECT p.id, p.slug, p.name, p.stance, wp.role
             FROM pc_work_persons wp
             JOIN pc_persons p ON p.id = wp.person_id
             WHERE wp.werk_id = ? AND p.review_status = 'published'
             ORDER BY p.name COLLATE utf8mb4_unicode_ci ASC",
            [$id]
        );

        $titles = Database::all(
            'SELECT lang, title FROM pc_work_titles WHERE werk_id = ? ORDER BY lang, title',
            [$id]
        );

        return ['fields' => $fields, 'persons' => $persons, 'titles' => $titles];
    }

    /** Zuletzt freigegebene Werke (Startseite), mit Personennamen. */
    public static function recentPublished(int $limit = 5): array
    {
        return Database::all(
            "SELECT w.id, w.slug, w.title, w.year,
                    (SELECT GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ', ')
                       FROM pc_work_persons wp JOIN pc_persons p ON p.id = wp.person_id
                      WHERE wp.werk_id = w.id AND p.review_status = 'published') AS person_names
             FROM pc_works w
             WHERE w.review_status = 'published'
             ORDER BY w.created_at DESC, w.id DESC
             LIMIT " . max(1, $limit)
        );
    }

    public static function countByStatus(): array
    {
        $rows = Database::all(
            'SELECT review_status, COUNT(*) AS c FROM ' . self::TABLE . ' GROUP BY review_status'
        );
        return array_column($rows, 'c', 'review_status');
    }

    public static function nextSlug(string $title, int $ignoreId = 0): string
    {
        return Slugger::unique(self::TABLE, Slugger::slugify($title), $ignoreId);
    }
}
