<?php
declare(strict_types=1);
/**
 * PrideChecker — Öffentliche Werkansichten (Liste + Detail).
 */

namespace PC\Controllers;

use PC\Repositories\FieldRepository;
use PC\Repositories\SettingRepository;
use PC\Repositories\WorkRepository;

final class WorkController
{
    public function index(array $params = []): void
    {
        $filters = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'field'  => (string) ($_GET['feld'] ?? ''),
            'stance' => in_array($_GET['haltung'] ?? '', ['pro', 'anti'], true) ? (string) $_GET['haltung'] : '',
        ];

        $page = max(1, (int) ($_GET['seite'] ?? 1));
        $result = WorkRepository::publishedPage($filters, $page, SettingRepository::itemsPerPage());

        pc_render('werke', [
            'result'  => $result,
            'filters' => $filters,
            'fields'  => FieldRepository::all('werk'),
        ], pc_t('Datenbank — Werke'), ['nav' => 'werke']);
    }

    public function show(array $params = []): void
    {
        $werk = WorkRepository::findBySlug((string) ($params['slug'] ?? ''), publicOnly: true);
        if ($werk === null) {
            \PC\Router::fail(404, pc_t('Dieses Werk ist nicht vorhanden oder noch nicht freigegeben.'));
            return;
        }

        $detail = WorkRepository::detail($werk);

        pc_render('werk', [
            'werk'   => $werk,
            'detail' => $detail,
        ], $werk['title'], ['nav' => 'werke']);
    }
}
