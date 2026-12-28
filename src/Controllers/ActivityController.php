<?php
declare(strict_types=1);
/**
 * PrideChecker — Öffentliche Aktivitäts-Detailseite.
 */

namespace PC\Controllers;

use PC\Repositories\ActivityRepository;

final class ActivityController
{
    public function show(array $params = []): void
    {
        $activity = ActivityRepository::findBySlug((string) ($params['slug'] ?? ''), publicOnly: true);
        if ($activity === null) {
            \PC\Router::fail(404, pc_t('Diese Aktivität ist nicht vorhanden oder noch nicht freigegeben.'));
            return;
        }

        pc_render('activity', [
            'activity' => $activity,
            'sources'  => ActivityRepository::attachSources([$activity])[0]['sources'],
            'relations' => ActivityRepository::relations($activity),
        ], $activity['title'], ['nav' => 'datenbank']);
    }
}
