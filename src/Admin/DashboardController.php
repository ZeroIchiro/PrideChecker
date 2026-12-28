<?php
declare(strict_types=1);
/**
 * PrideChecker — Redaktions-Dashboard: Kennzahlen, Plausibilitätsprüfungen,
 * aktuelle Hinweise.
 */

namespace PC\Admin;

use PC\Database;
use PC\Repositories\SubmissionRepository;

final class DashboardController
{
    public function index(array $params = []): void
    {
        $types = ['person', 'organisation', 'activity', 'source'];
        $stats = [];
        foreach ($types as $type) {
            $config = EntityConfig::get($type);
            $rows = Database::all(
                "SELECT review_status, COUNT(*) AS c FROM {$config['table']} GROUP BY review_status"
            );
            $stats[$type] = [
                'config'  => $config,
                'byStatus' => array_column($rows, 'c', 'review_status'),
                'total'   => (int) array_sum(array_column($rows, 'c')),
            ];
        }

        // Plausibilität: publizierte finanzielle Unterstützungen ohne freigegebene Quelle.
        $warnings = Database::all(
            "SELECT a.id, a.slug, a.title FROM pc_activities a
             WHERE a.review_status = 'published'
               AND a.category IN ('funding', 'org_support')
               AND NOT EXISTS (
                   SELECT 1 FROM pc_activity_sources asrc
                   JOIN pc_sources s ON s.id = asrc.source_id
                   WHERE asrc.activity_id = a.id AND s.review_status = 'published')"
        );

        // Datensätze, die seit der letzten Überprüfung verändert wurden.
        $stale = Database::all(
            "SELECT 'person' AS kind, id, slug, name AS title, updated_at, last_reviewed_at
             FROM pc_persons WHERE review_status = 'published'
               AND updated_at > COALESCE(last_reviewed_at, '1970-01-01')
             UNION ALL
             SELECT 'organisation', id, slug, name, updated_at, last_reviewed_at
             FROM pc_organisations WHERE review_status = 'published'
               AND updated_at > COALESCE(last_reviewed_at, '1970-01-01')
             UNION ALL
             SELECT 'activity', id, slug, title, updated_at, last_reviewed_at
             FROM pc_activities WHERE review_status = 'published'
               AND updated_at > COALESCE(last_reviewed_at, '1970-01-01')
             ORDER BY updated_at DESC
             LIMIT 10"
        );

        $recentSubmissions = Database::all(
            'SELECT id, kind, subject_label, status, created_at
             FROM pc_submissions ORDER BY created_at DESC, id DESC LIMIT 5'
        );

        pc_render('admin/dashboard', [
            'stats'            => $stats,
            'warnings'         => $warnings,
            'stale'            => $stale,
            'recentSubmissions' => $recentSubmissions,
            'submissionCounts' => SubmissionRepository::countByStatus(),
        ], pc_t('Übersicht'), ['layout' => 'admin/layout', 'nav' => 'dashboard']);
    }
}
