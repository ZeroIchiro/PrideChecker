<?php
declare(strict_types=1);
/**
 * PrideChecker — Personen-Repository.
 *
 * Alle öffentlichen Abfragen filtern auf review_status = 'published'.
 * Interne Notizen erscheinen nie in öffentlichen Ausgaben.
 */

namespace PC\Repositories;

use PC\Database;
use PC\Slugger;

final class PersonRepository
{
    public const TABLE = 'pc_persons';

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
     * Öffentliche Liste mit Filtern (q, feld) und Pagination.
     * @return array{items: list<array>, total: int, pages: int, page: int}
     */
    public static function publishedPage(array $filters, int $page, int $perPage): array
    {
        $where = ["p.review_status = 'published'"];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(p.name LIKE ? OR p.stage_name LIKE ? OR p.description LIKE ?)';
            $like = '%' . self::escapeLike($q) . '%';
            array_push($params, $like, $like, $like);
        }

        $stance = (string) ($filters['stance'] ?? '');
        if (in_array($stance, ['pro', 'anti'], true)) {
            $where[] = 'p.stance = ?';
            $params[] = $stance;
        }

        $fieldSlug = trim((string) ($filters['field'] ?? ''));
        if ($fieldSlug !== '') {
            $where[] = 'EXISTS (
                SELECT 1 FROM pc_person_fields pf
                JOIN pc_fields f ON f.id = pf.field_id
                WHERE pf.person_id = p.id AND f.slug = ? AND f.kind = "person")';
            $params[] = $fieldSlug;
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value(
            "SELECT COUNT(*) FROM pc_persons p WHERE {$whereSql}",
            $params
        );

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $items = Database::all(
            "SELECT p.id, p.slug, p.name, p.stage_name, p.description, p.image_url,
                    (SELECT COUNT(*) FROM pc_activity_persons ap
                       JOIN pc_activities a ON a.id = ap.activity_id
                      WHERE ap.person_id = p.id AND a.review_status = 'published') AS activity_count,
                    (SELECT GROUP_CONCAT(f.name ORDER BY f.sort, f.name SEPARATOR ', ')
                       FROM pc_person_fields pf JOIN pc_fields f ON f.id = pf.field_id
                      WHERE pf.person_id = p.id) AS field_names
             FROM pc_persons p
             WHERE {$whereSql}
             ORDER BY p.name COLLATE utf8mb4_unicode_ci ASC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return ['items' => $items, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Detail: Bereiche, Werke, Verbindungen (alles öffentlich gefiltert). */
    public static function detail(array $person): array
    {
        $id = (int) $person['id'];

        $fields = Database::all(
            'SELECT f.id, f.slug, f.name FROM pc_person_fields pf
             JOIN pc_fields f ON f.id = pf.field_id
             WHERE pf.person_id = ? ORDER BY f.sort, f.name',
            [$id]
        );

        $works = array_values(array_filter(array_map(
            static fn (string $line): string => trim($line),
            explode("\n", (string) ($person['works'] ?? ''))
        ), static fn (string $line): bool => $line !== ''));

        $organisations = Database::all(
            "SELECT o.id, o.slug, o.name, po.relation_kind, po.note
             FROM pc_person_organisations po
             JOIN pc_organisations o ON o.id = po.organisation_id
             WHERE po.person_id = ? AND o.review_status = 'published'
             ORDER BY o.name COLLATE utf8mb4_unicode_ci ASC",
            [$id]
        );

        $activities = Database::all(
            "SELECT a.id, a.slug, a.title, a.description, a.context, a.category, a.event_date
             FROM pc_activity_persons ap
             JOIN pc_activities a ON a.id = ap.activity_id
             WHERE ap.person_id = ? AND a.review_status = 'published'
             ORDER BY a.event_date DESC, a.id DESC",
            [$id]
        );

        return [
            'fields'        => $fields,
            'works'         => $works,
            'organisations' => $organisations,
            'activities'    => ActivityRepository::attachSources($activities),
        ];
    }

    /** Anzahl freigegebener Datensätze pro Status (Dashboard). */
    public static function countByStatus(): array
    {
        $rows = Database::all(
            'SELECT review_status, COUNT(*) AS c FROM ' . self::TABLE . ' GROUP BY review_status'
        );
        return array_column($rows, 'c', 'review_status');
    }

    public static function nextSlug(string $name, int $ignoreId = 0): string
    {
        return Slugger::unique(self::TABLE, Slugger::slugify($name), $ignoreId);
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
