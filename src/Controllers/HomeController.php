<?php
declare(strict_types=1);
/**
 * PrideChecker — Startseite.
 */

namespace PC\Controllers;

use PC\Database;
use PC\Repositories\FieldRepository;
use PC\Repositories\WorkRepository;

final class HomeController
{
    public function index(array $params = []): void
    {
        $stats = [
            'persons' => (int) Database::value(
                "SELECT COUNT(*) FROM pc_persons WHERE review_status = 'published'"),
            'works'   => (int) Database::value(
                "SELECT COUNT(*) FROM pc_works WHERE review_status = 'published'"),
            'sources' => (int) Database::value('SELECT COUNT(*) FROM pc_sources'),
        ];

        pc_render('home', [
            'stats'    => $stats,
            'fields'   => FieldRepository::all('person'),
            'recent'   => WorkRepository::recentPublished(5),
        ], pc_setting('slogan', 'Their words. Their actions. The facts.'), [
            'nav' => 'home',
        ]);
    }
}
