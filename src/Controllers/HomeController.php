<?php
declare(strict_types=1);
/**
 * PrideChecker — Startseite.
 */

namespace PC\Controllers;

use PC\Database;
use PC\Repositories\ActivityRepository;
use PC\Repositories\FieldRepository;

final class HomeController
{
    public function index(array $params = []): void
    {
        $stats = [
            'persons'       => (int) Database::value(
                "SELECT COUNT(*) FROM pc_persons WHERE review_status = 'published'"),
            'organisations' => (int) Database::value(
                "SELECT COUNT(*) FROM pc_organisations WHERE review_status = 'published'"),
            'activities'    => (int) Database::value(
                "SELECT COUNT(*) FROM pc_activities WHERE review_status = 'published'"),
            'sources'       => (int) Database::value(
                "SELECT COUNT(*) FROM pc_sources WHERE review_status = 'published'"),
        ];

        pc_render('home', [
            'stats'    => $stats,
            'fields'   => FieldRepository::all('person'),
            'recent'   => ActivityRepository::recentPublished(5),
        ], pc_setting('slogan', 'Their words. Their actions. The facts.'), [
            'nav' => 'home',
        ]);
    }
}
