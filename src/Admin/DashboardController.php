<?php
declare(strict_types=1);
/**
 * PrideChecker — Redaktions-Dashboard: Kennzahlen, aktualisierte Einträge,
 * aktuelle Hinweise.
 */

namespace PC\Admin;

use PC\Database;
use PC\Repositories\SubmissionRepository;

final class DashboardController
{
    public function index(array $params = []): void
    {
        $types = ['person', 'werk'];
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

        // Datensätze, die seit der letzten Überprüfung verändert wurden.
        $stale = Database::all(
            "SELECT 'person' AS kind, id, slug, name AS title, updated_at, last_reviewed_at
             FROM pc_persons WHERE review_status = 'published'
               AND updated_at > COALESCE(last_reviewed_at, '1970-01-01')
             UNION ALL
             SELECT 'werk', id, slug, title, updated_at, last_reviewed_at
             FROM pc_works WHERE review_status = 'published'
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
            'stale'            => $stale,
            'recentSubmissions' => $recentSubmissions,
            'submissionCounts' => SubmissionRepository::countByStatus(),
        ], pc_t('Übersicht'), ['layout' => 'admin/layout', 'nav' => 'dashboard']);
    }
}
