<?php
declare(strict_types=1);
/**
 * PrideChecker — Organisationen-Repository.
 * Öffentliche Abfragen filtern auf review_status = 'published'.
 */

namespace PC\Repositories;

use PC\Database;
use PC\Slugger;

final class OrganisationRepository
{
    public const TABLE = 'pc_organisations';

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

    /** Öffentliche Liste mit Filtern (q, feld) und Pagination. */
    public static function publishedPage(array $filters, int $page, int $perPage): array
    {
        $where = ["o.review_status = 'published'"];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(o.name LIKE ? OR o.description LIKE ?)';
            $like = '%' . PersonRepository::escapeLike($q) . '%';
            array_push($params, $like, $like);
        }

        $stance = (string) ($filters['stance'] ?? '');
        if (in_array($stance, ['pro', 'anti'], true)) {
            $where[] = 'o.stance = ?';
            $params[] = $stance;
        }

        $fieldSlug = trim((string) ($filters['field'] ?? ''));
        if ($fieldSlug !== '') {
            $where[] = 'EXISTS (
                SELECT 1 FROM pc_organisation_fields ofx
                JOIN pc_fields f ON f.id = ofx.field_id
                WHERE ofx.organisation_id = o.id AND f.slug = ? AND f.kind = "organisation")';
            $params[] = $fieldSlug;
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value(
            "SELECT COUNT(*) FROM pc_organisations o WHERE {$whereSql}",
            $params
        );

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $items = Database::all(
            "SELECT o.id, o.slug, o.name, o.description, o.website_url,
                    (SELECT GROUP_CONCAT(f.name ORDER BY f.sort, f.name SEPARATOR ', ')
                       FROM pc_organisation_fields ofx JOIN pc_fields f ON f.id = ofx.field_id
                      WHERE ofx.organisation_id = o.id) AS field_names
             FROM pc_organisations o
             WHERE {$whereSql}
             ORDER BY o.name COLLATE utf8mb4_unicode_ci ASC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return ['items' => $items, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    public static function detail(array $organisation): array
    {
        $id = (int) $organisation['id'];

        $fields = Database::all(
            'SELECT f.id, f.slug, f.name FROM pc_organisation_fields ofx
             JOIN pc_fields f ON f.id = ofx.field_id
             WHERE ofx.organisation_id = ? ORDER BY f.sort, f.name',
            [$id]
        );

        $persons = Database::all(
            "SELECT p.id, p.slug, p.name, po.relation_kind, po.note
             FROM pc_person_organisations po
             JOIN pc_persons p ON p.id = po.person_id
             WHERE po.organisation_id = ? AND p.review_status = 'published'
             ORDER BY p.name COLLATE utf8mb4_unicode_ci ASC",
            [$id]
        );

        $activities = Database::all(
            "SELECT a.id, a.slug, a.title, a.description, a.context, a.category, a.event_date
             FROM pc_activity_organisations ao
             JOIN pc_activities a ON a.id = ao.activity_id
             WHERE ao.organisation_id = ? AND a.review_status = 'published'
             ORDER BY a.event_date DESC, a.id DESC",
            [$id]
        );

        return [
            'fields'     => $fields,
            'persons'    => $persons,
            'activities' => ActivityRepository::attachSources($activities),
        ];
    }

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
}
