<?php
declare(strict_types=1);
/**
 * PrideChecker — Öffentliche Personenansichten (Datenbank + Detail).
 */

namespace PC\Controllers;

use PC\Repositories\FieldRepository;
use PC\Repositories\PersonRepository;
use PC\Repositories\SettingRepository;

final class PersonController
{
    public function index(array $params = []): void
    {
        $filters = [
            'q'      => (string) ($_GET['q'] ?? ''),
            'field'  => (string) ($_GET['feld'] ?? ''),
            'stance' => in_array($_GET['haltung'] ?? '', ['pro', 'anti'], true) ? (string) $_GET['haltung'] : '',
        ];

        $page = max(1, (int) ($_GET['seite'] ?? 1));
        $result = PersonRepository::publishedPage($filters, $page, SettingRepository::itemsPerPage());

        pc_render('persons', [
            'result'  => $result,
            'filters' => $filters,
            'fields'  => FieldRepository::all('person'),
        ], pc_t('Datenbank — Personen'), ['nav' => 'datenbank']);
    }

    public function show(array $params = []): void
    {
        $person = PersonRepository::findBySlug((string) ($params['slug'] ?? ''), publicOnly: true);
        if ($person === null) {
            \PC\Router::fail(404, pc_t('Diese Person ist nicht vorhanden oder noch nicht freigegeben.'));
            return;
        }

        $detail = PersonRepository::detail($person);

        pc_render('person', [
            'person' => $person,
            'detail' => $detail,
        ], $person['name'], ['nav' => 'datenbank']);
    }
}
