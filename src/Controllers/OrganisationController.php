<?php
declare(strict_types=1);
/**
 * PrideChecker — Öffentliche Organisationsansichten.
 */

namespace PC\Controllers;

use PC\Repositories\FieldRepository;
use PC\Repositories\OrganisationRepository;
use PC\Repositories\SettingRepository;

final class OrganisationController
{
    public function index(array $params = []): void
    {
        $filters = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'field'  => (string) ($_GET['feld'] ?? ''),
            'stance' => in_array($_GET['haltung'] ?? '', ['pro', 'anti'], true) ? (string) $_GET['haltung'] : '',
        ];

        $page = max(1, (int) ($_GET['seite'] ?? 1));
        $result = OrganisationRepository::publishedPage($filters, $page, SettingRepository::itemsPerPage());

        pc_render('organisations', [
            'result'  => $result,
            'filters' => $filters,
            'fields'  => FieldRepository::all('organisation'),
        ], pc_t('Organisationen'), ['nav' => 'organisationen']);
    }

    public function show(array $params = []): void
    {
        $organisation = OrganisationRepository::findBySlug((string) ($params['slug'] ?? ''), publicOnly: true);
        if ($organisation === null) {
            \PC\Router::fail(404, pc_t('Diese Organisation ist nicht vorhanden oder noch nicht freigegeben.'));
            return;
        }

        pc_render('organisation', [
            'organisation' => $organisation,
            'detail'       => OrganisationRepository::detail($organisation),
        ], $organisation['name'], ['nav' => 'organisationen']);
    }
}
