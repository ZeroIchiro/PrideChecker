<?php
declare(strict_types=1);
/**
 * PrideChecker — Aktivitäten-Repository.
 *
 * Zentrale Entität: verbindet Personen, Organisationen und Quellen.
 * Öffentliche Abfragenfilter auf review_status = 'published'.
 */

namespace PC\Repositories;

use PC\Database;
use PC\Slugger;

final class ActivityRepository
{
    public const TABLE = 'pc_activities';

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
     * Hängt jedem Aktivitäts-Datensatz seine freigegebenen Quellen an
     * (ein gebündelter Query statt N Abfragen).
     * @param list<array> $activities
     * @return list<array>
     */
    public static function attachSources(array $activities): array
    {
        if ($activities === []) {
            return $activities;
        }

        $ids = array_map(static fn (array $a): int => (int) $a['id'], $activities);
        $ids = array_values(array_unique($ids));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $rows = Database::all(
            "SELECT asrc.activity_id, s.id, s.slug, s.title, s.url, s.publisher, s.author,
                    s.published_at, s.archive_url, s.source_type
             FROM pc_activity_sources asrc
             JOIN pc_sources s ON s.id = asrc.source_id
             WHERE asrc.activity_id IN ({$placeholders}) AND s.review_status = 'published'
             ORDER BY s.published_at IS NULL, s.published_at, s.id",
            $ids
        );

        $byActivity = [];
        foreach ($rows as $row) {
            $byActivity[(int) $row['activity_id']][] = $row;
        }
        foreach ($activities as &$activity) {
            $activity['sources'] = $byActivity[(int) $activity['id']] ?? [];
        }
        unset($activity);

        return $activities;
    }

    /** Detailseite: beteiligte Personen und Organisationen (öffentlich). */
    public static function relations(array $activity): array
    {
        $id = (int) $activity['id'];

        $persons = Database::all(
            "SELECT p.id, p.slug, p.name, p.stage_name
             FROM pc_activity_persons ap
             JOIN pc_persons p ON p.id = ap.person_id
             WHERE ap.activity_id = ? AND p.review_status = 'published'
             ORDER BY p.name COLLATE utf8mb4_unicode_ci ASC",
            [$id]
        );

        $organisations = Database::all(
            "SELECT o.id, o.slug, o.name
             FROM pc_activity_organisations ao
             JOIN pc_organisations o ON o.id = ao.organisation_id
             WHERE ao.activity_id = ? AND o.review_status = 'published'
             ORDER BY o.name COLLATE utf8mb4_unicode_ci ASC",
            [$id]
        );

        return ['persons' => $persons, 'organisations' => $organisations];
    }

    /**
     * Öffentliche Suche (Suchseite + REST-Endpunkt).
     * Filter: q, category, from, to, org (Slug), person (Slug), page.
     */
    public static function searchPublished(array $filters, int $page, int $perPage): array
    {
        $where = ["a.review_status = 'published'"];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(a.title LIKE ? OR a.description LIKE ? OR a.context LIKE ?)';
            $like = '%' . PersonRepository::escapeLike($q) . '%';
            array_push($params, $like, $like, $like);
        }

        $stance = (string) ($filters['stance'] ?? '');
        if (in_array($stance, ['pro', 'anti'], true)) {
            $where[] = 'a.stance = ?';
            $params[] = $stance;
        }

        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '' && self::isValidCategory($category)) {
            $where[] = 'a.category = ?';
            $params[] = $category;
        }

        $from = \PC\Validator::date((string) ($filters['from'] ?? ''));
        if ($from !== null) {
            $where[] = 'a.event_date >= ?';
            $params[] = $from;
        }

        $to = \PC\Validator::date((string) ($filters['to'] ?? ''));
        if ($to !== null) {
            $where[] = 'a.event_date <= ?';
            $params[] = $to;
        }

        $org = trim((string) ($filters['org'] ?? ''));
        if ($org !== '') {
            $where[] = 'EXISTS (
                SELECT 1 FROM pc_activity_organisations ao
                JOIN pc_organisations o ON o.id = ao.organisation_id
                WHERE ao.activity_id = a.id AND o.slug = ? AND o.review_status = "published")';
            $params[] = $org;
        }

        $person = trim((string) ($filters['person'] ?? ''));
        if ($person !== '') {
            $where[] = 'EXISTS (
                SELECT 1 FROM pc_activity_persons ap
                JOIN pc_persons p ON p.id = ap.person_id
                WHERE ap.activity_id = a.id AND p.slug = ? AND p.review_status = "published")';
            $params[] = $person;
        }

        $whereSql = implode(' AND ', $where);
        $total = (int) Database::value(
            "SELECT COUNT(*) FROM pc_activities a WHERE {$whereSql}",
            $params
        );

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $items = Database::all(
            "SELECT a.id, a.slug, a.title, a.description, a.context, a.category, a.event_date,
                    (SELECT GROUP_CONCAT(CONCAT(p.name) ORDER BY p.name SEPARATOR ', ')
                       FROM pc_activity_persons ap JOIN pc_persons p ON p.id = ap.person_id
                      WHERE ap.activity_id = a.id AND p.review_status = 'published') AS person_names,
                    (SELECT GROUP_CONCAT(o.name ORDER BY o.name SEPARATOR ', ')
                       FROM pc_activity_organisations ao JOIN pc_organisations o ON o.id = ao.organisation_id
                      WHERE ao.activity_id = a.id AND o.review_status = 'published') AS org_names,
                    (SELECT COUNT(*) FROM pc_activity_sources asrc
                       JOIN pc_sources s ON s.id = asrc.source_id
                      WHERE asrc.activity_id = a.id AND s.review_status = 'published') AS source_count
             FROM pc_activities a
             WHERE {$whereSql}
             ORDER BY a.event_date DESC, a.id DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return ['items' => self::attachSources($items), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Zuletzt freigegebene Aktivitäten (Startseite). */
    public static function recentPublished(int $limit = 5): array
    {
        $rows = Database::all(
            "SELECT a.id, a.slug, a.title, a.description, a.category, a.event_date,
                    (SELECT GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ', ')
                       FROM pc_activity_persons ap JOIN pc_persons p ON p.id = ap.person_id
                      WHERE ap.activity_id = a.id AND p.review_status = 'published') AS person_names,
                    (SELECT GROUP_CONCAT(o.name ORDER BY o.name SEPARATOR ', ')
                       FROM pc_activity_organisations ao JOIN pc_organisations o ON o.id = ao.organisation_id
                      WHERE ao.activity_id = a.id AND o.review_status = 'published') AS org_names
             FROM pc_activities a
             WHERE a.review_status = 'published'
             ORDER BY COALESCE(a.event_date, DATE(a.created_at)) DESC, a.id DESC
             LIMIT " . max(1, $limit)
        );
        return $rows;
    }

    /**
     * Plausibilitätsprüfung: Finanzielle Unterstützung / Unterstützung einer
     * Organisation dürfen nur mit mindestens einer freigegebenen Quelle
     * freigegeben werden.
     */
    public static function hasPublishedSource(int $activityId): bool
    {
        return (bool) Database::value(
            "SELECT COUNT(*) FROM pc_activity_sources asrc
             JOIN pc_sources s ON s.id = asrc.source_id
             WHERE asrc.activity_id = ? AND s.review_status = 'published'",
            [$activityId]
        );
    }

    public static function countByStatus(): array
    {
        $rows = Database::all(
            'SELECT review_status, COUNT(*) AS c FROM ' . self::TABLE . ' GROUP BY review_status'
        );
        return array_column($rows, 'c', 'review_status');
    }

    public static function isValidCategory(string $category): bool
    {
        return in_array($category, ['statement', 'political_engagement', 'funding', 'org_support', 'campaign', 'other'], true);
    }

    public static function nextSlug(string $title, int $ignoreId = 0): string
    {
        return Slugger::unique(self::TABLE, Slugger::slugify($title), $ignoreId);
    }
}
