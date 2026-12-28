<?php
declare(strict_types=1);
/**
 * PrideChecker — Suche (Seite und öffentliche JSON-API).
 *
 * Die API liefert ausschließlich freigegebene Inhalte; interne Notizen
 * und Prüfstati sind technisch nicht Teil der Abfragen.
 */

namespace PC\Controllers;

use PC\Repositories\FieldRepository;
use PC\Repositories\PersonRepository;
use PC\Repositories\SettingRepository;
use PC\Repositories\WorkRepository;

final class SearchController
{
    private const MAX_PER_PAGE = 50;

    public function page(array $params = []): void
    {
        $query = $this->queryFromRequest();
        $results = [];

        if ($this->hasQuery($query)) {
            $perPage = SettingRepository::itemsPerPage();
            $page = max(1, (int) ($_GET['seite'] ?? 1));
            $type = $query['type'];

            $results['person'] = $type === null || $type === 'person'
                ? PersonRepository::publishedPage($query, $page, $perPage)
                : null;
            $results['werk'] = $type === null || $type === 'werk'
                ? WorkRepository::publishedPage($query, $page, $perPage)
                : null;
        }

        pc_render('search', [
            'query'   => $query,
            'results' => $results,
            'fields'  => FieldRepository::all('person'),
        ], pc_t('Suche'), ['nav' => 'suche']);
    }

    /** JSON-Suche für die AJAX-Oberfläche. */
    public function api(array $params = []): void
    {
        header('X-Robots-Tag: noindex');
        $query = $this->queryFromRequest();
        if (!$this->hasQuery($query)) {
            pc_json(['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1]);
        }

        $perPage = min(self::MAX_PER_PAGE, max(1, (int) ($_GET['per_page'] ?? 10)));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $type = $query['type'] ?? 'person';

        switch ($type) {
            case 'person':
                $response = PersonRepository::publishedPage($query, $page, $perPage);
                $response['items'] = array_map(fn (array $p): array => $this->personItem($p), $response['items']);
                break;

            case 'werk':
                $response = WorkRepository::publishedPage($query, $page, $perPage);
                $response['items'] = array_map(fn (array $w): array => $this->werkItem($w), $response['items']);
                break;

            default:
                pc_json(['error' => true, 'message' => pc_t('Unbekannter Suchtyp')], 400);
        }

        $response['items'] = array_values($response['items']);
        pc_json($response);
    }

    private function personItem(array $p): array
    {
        return [
            'type'     => 'person',
            'slug'     => $p['slug'],
            'url'      => pc_url('person/' . rawurlencode($p['slug'])),
            'title'    => $p['name'],
            'stance'   => $p['stance'],
            'subtitle' => $p['stage_name'] !== '' ? $p['stage_name'] : null,
            'text'     => pc_excerpt((string) ($p['description'] ?? ''), 140),
            'meta'     => $p['field_names'] ?? '',
            'count'    => (int) ($p['werk_count'] ?? 0),
        ];
    }

    private function werkItem(array $w): array
    {
        return [
            'type'     => 'werk',
            'slug'     => $w['slug'],
            'url'      => pc_url('werk/' . rawurlencode($w['slug'])),
            'title'    => $w['title'],
            'stance'   => $w['stance'],
            'subtitle' => $w['year'] !== null ? (string) $w['year'] : null,
            'text'     => pc_excerpt((string) ($w['description'] ?? ''), 140),
            'meta'     => implode(', ', array_filter([
                (string) ($w['field_names'] ?? ''),
                (string) ($w['person_names'] ?? ''),
            ])),
        ];
    }

    private function queryFromRequest(): array
    {
        $allowedTypes = ['person', 'werk'];
        $type = trim((string) ($_GET['typ'] ?? ($_GET['type'] ?? '')));
        if (!in_array($type, $allowedTypes, true)) {
            $type = '';
        }

        $stance = trim((string) ($_GET['haltung'] ?? ''));
        if (!in_array($stance, ['pro', 'anti'], true)) {
            $stance = '';
        }

        return [
            'q'      => trim((string) ($_GET['q'] ?? '')),
            'type'   => $type !== '' ? $type : null,
            'field'  => trim((string) ($_GET['feld'] ?? '')),
            'stance' => $stance,
        ];
    }

    /** Gibt es eine sinnvolle Suchanfrage (Mindestlänge oder Filter)? */
    private function hasQuery(array $query): bool
    {
        $min = SettingRepository::searchMinChars();
        if (mb_strlen($query['q']) >= $min) {
            return true;
        }
        foreach (['field', 'stance'] as $key) {
            if ($query[$key] !== '') {
                return true;
            }
        }
        return false;
    }
}
