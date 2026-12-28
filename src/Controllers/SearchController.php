<?php
declare(strict_types=1);
/**
 * PrideChecker — Suche (Seite und öffentliche JSON-API).
 *
 * Die API liefert ausschließlich freigegebene Inhalte; interne Notizen
 * und Prüfstati sind technisch nicht Teil der Abfragen.
 */

namespace PC\Controllers;

use PC\Repositories\ActivityRepository;
use PC\Repositories\FieldRepository;
use PC\Repositories\SettingRepository;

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
                ? \PC\Repositories\PersonRepository::publishedPage($query, $page, $perPage)
                : null;
            $results['organisation'] = $type === null || $type === 'organisation'
                ? \PC\Repositories\OrganisationRepository::publishedPage($query, $page, $perPage)
                : null;
            $results['activity'] = $type === null || $type === 'activity'
                ? ActivityRepository::searchPublished($query, $page, $perPage)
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
                $response = \PC\Repositories\PersonRepository::publishedPage($query, $page, $perPage);
                $response['items'] = array_map(fn (array $p): array => $this->personItem($p), $response['items']);
                break;

            case 'organisation':
                $response = \PC\Repositories\OrganisationRepository::publishedPage($query, $page, $perPage);
                $response['items'] = array_map(fn (array $o): array => $this->orgItem($o), $response['items']);
                break;

            case 'activity':
                $response = ActivityRepository::searchPublished($query, $page, $perPage);
                $response['items'] = array_map(fn (array $a): array => $this->activityItem($a), $response['items']);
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
            'count'    => (int) ($p['activity_count'] ?? 0),
        ];
    }

    private function orgItem(array $o): array
    {
        return [
            'type'     => 'organisation',
            'slug'     => $o['slug'],
            'url'      => pc_url('organisation/' . rawurlencode($o['slug'])),
            'title'    => $o['name'],
            'stance'   => $o['stance'],
            'subtitle' => null,
            'text'     => pc_excerpt((string) ($o['description'] ?? ''), 140),
            'meta'     => $o['field_names'] ?? '',
        ];
    }

    private function activityItem(array $a): array
    {
        $names = array_filter([(string) ($a['person_names'] ?? ''), (string) ($a['org_names'] ?? '')]);
        return [
            'type'     => 'activity',
            'slug'     => $a['slug'],
            'url'      => pc_url('aktivitaet/' . rawurlencode($a['slug'])),
            'title'    => $a['title'],
            'stance'   => $a['stance'],
            'subtitle' => \pc_category_label($a['category']),
            'text'     => pc_excerpt((string) ($a['description'] ?? ''), 140),
            'meta'     => implode(', ', $names),
            'date'     => $a['event_date'],
            'sources'  => (int) ($a['source_count'] ?? 0),
        ];
    }

    private function queryFromRequest(): array
    {
        $allowedTypes = ['person', 'organisation', 'activity'];
        $type = trim((string) ($_GET['typ'] ?? ($_GET['type'] ?? '')));
        if (!in_array($type, $allowedTypes, true)) {
            $type = '';
        }

        $category = trim((string) ($_GET['kategorie'] ?? ''));
        if (!\PC\Repositories\ActivityRepository::isValidCategory($category)) {
            $category = '';
        }

        $stance = trim((string) ($_GET['haltung'] ?? ''));
        if (!in_array($stance, ['pro', 'anti'], true)) {
            $stance = '';
        }

        return [
            'q'        => trim((string) ($_GET['q'] ?? '')),
            'type'     => $type !== '' ? $type : null,
            'field'    => trim((string) ($_GET['feld'] ?? '')),
            'stance'   => $stance,
            'category' => $category,
            'from'     => trim((string) ($_GET['von'] ?? '')),
            'to'       => trim((string) ($_GET['bis'] ?? '')),
            'org'      => trim((string) ($_GET['organisation'] ?? '')),
            'person'   => trim((string) ($_GET['person'] ?? '')),
        ];
    }

    /** Gibt es eine sinnvolle Suchanfrage (Mindestlänge oder Filter)? */
    private function hasQuery(array $query): bool
    {
        $min = SettingRepository::searchMinChars();
        if (mb_strlen($query['q']) >= $min) {
            return true;
        }
        foreach (['field', 'stance', 'category', 'from', 'to', 'org', 'person'] as $key) {
            if ($query[$key] !== '') {
                return true;
            }
        }
        return false;
    }
}
