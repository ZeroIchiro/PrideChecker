<?php
declare(strict_types=1);
/**
 * PrideChecker — Generische Verwaltung (CRUD) für alle Datentypen.
 *
 * Table-driven über EntityConfig: Listen, Formulare, Speichern,
 * Workflow-Übergänge und Löschen. Rollenregeln:
 *   author  → Anlegen/Bearbeiten von Entwürfen, Einreichen zur Prüfung
 *   editor  → zusätzlich: Freigabe, Überarbeitung zurückweisen, Archivieren
 *   admin   → zusätzlich: Löschen
 *
 * Plausibilitätsregeln (Spezifikation §9):
 *   - finanzielle Unterstützung / Organisationsunterstützung nur mit
 *     mindestens einer freigegebenen Quelle veröffentlichbar
 *   - Personen/Organisationen brauchen eine Beschreibung zur Freigabe
 *   - Quellen brauchen URL oder Archiv-URL zur Freigabe
 */

namespace PC\Admin;

use PC\Auth;
use PC\Csrf;
use PC\Database;
use PC\Flash;
use PC\Repositories\ActivityRepository;
use PC\Repositories\FieldRepository;
use PC\Repositories\PersonRepository;
use PC\Repositories\RelationRepository;
use PC\Repositories\SettingRepository;
use PC\Repositories\SourceRepository;
use PC\Slugger;
use PC\Validator;

final class CrudController
{
    private const ALL_STATUSES = ['draft', 'in_review', 'published', 'needs_revision', 'archived'];

    /** Erlaubte Übergänge pro Status. */
    private const TRANSITIONS = [
        'draft'          => ['in_review'],
        'in_review'      => ['published', 'needs_revision'],
        'needs_revision' => ['in_review'],
        'published'      => ['archived', 'in_review'],
        'archived'       => ['in_review'],
    ];

    /** Öffentlich fürs Template: erlaubte Übergänge eines Status. */
    public static function allowedTransitions(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    public function index(array $params): void
    {
        $config = $this->config((string) ($params['type'] ?? ''));
        $filters = $this->listFilters($params['type']);
        $page = max(1, (int) ($_GET['seite'] ?? 1));
        $result = $this->listRows($params['type'], $filters, $page, SettingRepository::itemsPerPage());

        pc_render('admin/list', [
            'config'  => $config,
            'type'    => $params['type'],
            'filters' => $filters,
            'result'  => $result,
            'canManage' => Auth::can('manage'),
        ], \pc_t($config['label_pl']), ['layout' => 'admin/layout', 'nav' => $params['type']]);
    }

    public function form(array $params): void
    {
        $config = $this->config((string) ($params['type'] ?? ''));
        $id = (int) ($params['id'] ?? 0);

        $record = $id > 0 ? $config['repo']::find($id) : null;
        if ($id > 0 && $record === null) {
            \PC\Router::fail(404, \pc_t('Datensatz nicht gefunden.'));
            return;
        }

        $this->assertCanEdit($record);

        $relations = $this->relationData($params['type'], $id);
        $errors = Flash::takeErrors();
        $values = is_array($errors['values'] ?? null) ? $errors['values'] : $this->valuesFromRecord($config, $record);

        pc_render('admin/form', [
            'config'    => $config,
            'type'      => $params['type'],
            'id'        => $id,
            'record'    => $record,
            'values'    => $values,
            'relations' => $relations,
            'errors'    => $errors['messages'] ?? [],
            'canPublish' => Auth::can('publish'),
            'canManage' => Auth::can('manage'),
            'transitions' => self::allowedTransitions((string) ($record['review_status'] ?? 'draft')),
            'formTitle' => $id > 0
                ? \pc_t(':label bearbeiten', [':label' => \pc_t($config['label'])])
                : \pc_t(':label anlegen', [':label' => \pc_t($config['label'])]),
        ], $id > 0 ? \pc_t('Bearbeiten') : \pc_t('Anlegen'), [
            'layout' => 'admin/layout',
            'nav'    => $params['type'],
        ]);
    }

    public function save(array $params): void
    {
        $config = $this->config((string) ($params['type'] ?? ''));
        $id = (int) ($params['id'] ?? 0);

        $record = $id > 0 ? $config['repo']::find($id) : null;
        if ($id > 0 && $record === null) {
            \PC\Router::fail(404, \pc_t('Datensatz nicht gefunden.'));
            return;
        }
        $this->assertCanEdit($record);

        [$data, $errors] = $this->collectData($config, $record);
        $relationErrors = $this->validateRelations($params['type']);
        $errors = array_merge($errors, $relationErrors);

        if ($errors !== []) {
            Flash::setErrors($errors, $_POST);
            \pc_redirect($id > 0 ? "admin/{$params['type']}/{$id}" : "admin/{$params['type']}/neu");
        }

        $title = (string) ($data[$config['title_col']] ?? '');
        $data['slug'] = Slugger::unique(
            $config['table'],
            $config['repo']::nextSlug($title, $id),
            $id
        );

        $data['updated_at'] = date('Y-m-d H:i:s');
        if ($id === 0) {
            $data['created_by'] = Auth::user()['id'];
            $data['review_status'] = 'draft';
        }

        $savedId = Database::transaction(function () use ($config, $data, $id, $params): int {
            if ($id === 0) {
                $cols = array_keys($data);
                $ph = implode(',', array_fill(0, count($cols), '?'));
                Database::run(
                    "INSERT INTO {$config['table']} (" . implode(',', $cols) . ") VALUES ({$ph})",
                    array_values($data)
                );
                $id = (int) Database::pdo()->lastInsertId();
            } else {
                $sets = [];
                foreach (array_keys($data) as $col) {
                    $sets[] = "{$col} = ?";
                }
                $values = array_values($data);
                $values[] = $id;
                Database::run(
                    "UPDATE {$config['table']} SET " . implode(', ', $sets) . ' WHERE id = ?',
                    $values
                );
            }

            $this->saveRelations($params['type'], $id);
            return $id;
        });

        $statusNow = $record !== null ? (string) $record['review_status'] : 'draft';
        Flash::set('ok', \pc_t(':label gespeichert (Status: :status).', [':label' => \pc_t($config['label']), ':status' => \pc_status_label($statusNow)]));
        \pc_redirect("admin/{$params['type']}/{$savedId}");
    }

    /** Workflow-Übergang (Freigabe etc.). */
    public function status(array $params): void
    {
        $config = $this->config((string) ($params['type'] ?? ''));
        $id = (int) ($params['id'] ?? 0);
        $target = (string) ($_POST['ziel'] ?? '');
        $note = Validator::longText((string) ($_POST['notiz'] ?? ''), 2000);

        $record = $config['repo']::find($id);
        if ($record === null || !in_array($target, self::ALL_STATUSES, true)) {
            \PC\Router::fail(404, \pc_t('Datensatz oder Zielstatus unbekannt.'));
            return;
        }

        $current = (string) $record['review_status'];
        $allowed = self::TRANSITIONS[$current] ?? [];

        if (!in_array($target, $allowed, true)) {
            Flash::set('error', \pc_t('Übergang von „:a“ nach „:b“ ist nicht erlaubt.', [':a' => \pc_status_label($current), ':b' => \pc_status_label($target)]));
            \pc_redirect("admin/{$params['type']}/{$id}");
        }

        if (in_array($target, ['published', 'archived', 'needs_revision'], true) && !Auth::can('publish')) {
            Flash::set('error', \pc_t('Dafür fehlt dir die Berechtigung (Redaktionsebene erforderlich).'));
            \pc_redirect("admin/{$params['type']}/{$id}");
        }

        if ($target === 'needs_revision' && $note === '') {
            Flash::set('error', \pc_t('Für „Überarbeitung erforderlich“ ist eine Begründung nötig.'));
            \pc_redirect("admin/{$params['type']}/{$id}");
        }

        if ($target === 'published') {
            $blockReason = $this->publishBlockReason($params['type'], $record);
            if ($blockReason !== null) {
                Flash::set('error', \pc_t('Freigabe blockiert: :reason', [':reason' => $blockReason]));
                \pc_redirect("admin/{$params['type']}/{$id}");
            }
        }

        $sql = "UPDATE {$config['table']} SET review_status = ?";
        $values = [$target];
        if (in_array($target, ['published', 'needs_revision'], true)) {
            $sql .= ', last_reviewed_at = NOW()';
        }
        if ($note !== '') {
            // Historie erhalten: Anmerkungen werden mit Datum angehängt.
            $sql .= ", internal_note = CONCAT_WS(CHAR(10), internal_note, CONCAT('[', DATE(NOW()), '] ', ?))";
            $values[] = $note;
        }
        $sql .= ' WHERE id = ?';
        $values[] = $id;

        Database::run($sql, $values);
        Flash::set('ok', \pc_t('Status geändert: :s.', [':s' => \pc_status_label($target)]));
        \pc_redirect("admin/{$params['type']}/{$id}");
    }

    public function delete(array $params): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', \pc_t('Löschen ist der Administrator-Rolle vorbehalten. Nutze „Archivieren“.'));
            \pc_redirect("admin/{$params['type']}");
        }

        $config = $this->config((string) ($params['type'] ?? ''));
        $id = (int) ($params['id'] ?? 0);
        $record = $config['repo']::find($id);
        if ($record === null) {
            \PC\Router::fail(404, \pc_t('Datensatz nicht gefunden.'));
            return;
        }

        Database::run("DELETE FROM {$config['table']} WHERE id = ?", [$id]);
        Flash::set('ok', \pc_t(':label gelöscht.', [':label' => \pc_t($config['label'])]));
        \pc_redirect("admin/{$params['type']}");
    }

    /* ---------- Internas --------------------------------------------------- */

    private function config(string $type): array
    {
        $config = EntityConfig::get($type);
        if ($config === null) {
            \PC\Router::fail(404, \pc_t('Unbekannter Datentyp.'));
        }
        return $config;
    }

    /** Nur Entwürfe/Überarbeitungen für Autoren; alles andere ab editor. */
    private function assertCanEdit(?array $record): void
    {
        if (!Auth::can('edit')) {
            \PC\Router::fail(403, \pc_t('Keine Berechtigung.'));
        }
        if ($record === null) {
            return;
        }
        $status = (string) $record['review_status'];
        if ($status === 'draft' || $status === 'needs_revision') {
            return;
        }
        if (!Auth::can('publish')) {
            \PC\Router::fail(403, \pc_t('Dieser Datensatz ist in redaktioneller Bearbeitung und kann nur von Redakteuren geändert werden.'));
        }
    }

    /** @return array{0: array, 1: array<string,string>} */
    private function collectData(array $config, ?array $record): array
    {
        $data = [];
        $errors = [];

        foreach ($config['fields'] as $key => $field) {
            $raw = (string) ($_POST[$key] ?? '');
            switch ($field['type']) {
                case 'text':
                    $value = Validator::text($raw, $field['max'] ?? 190);
                    if (($field['required'] ?? false) && $value === '') {
                        $errors[$key] = \pc_t(':label ist erforderlich.', [':label' => \pc_t($field['label'] ?? $key)]);
                    }
                    $data[$key] = $value;
                    break;

                case 'textarea':
                    $value = Validator::longText($raw, $field['max'] ?? 20000);
                    if (($field['required'] ?? false) && $value === '') {
                        $errors[$key] = \pc_t(':label ist erforderlich.', [':label' => \pc_t($field['label'] ?? $key)]);
                    }
                    $data[$key] = $value;
                    break;

                case 'works':
                    $data[$key] = Validator::longText($raw, 5000);
                    break;

                case 'url':
                    if (trim($raw) === '') {
                        $data[$key] = null;
                    } else {
                        $value = Validator::url($raw);
                        if ($value === null) {
                            $errors[$key] = \pc_t(':label muss eine absolute URL mit http(s) sein.', [':label' => \pc_t($field['label'] ?? $key)]);
                        }
                        $data[$key] = $value;
                    }
                    break;

                case 'date':
                    if (trim($raw) === '') {
                        $data[$key] = null;
                    } else {
                        $value = Validator::date($raw);
                        if ($value === null) {
                            $errors[$key] = \pc_t(':label muss das Format JJJJ-MM-TT haben.', [':label' => \pc_t($field['label'] ?? $key)]);
                        }
                        $data[$key] = $value;
                    }
                    break;

                case 'enum':
                    $value = trim($raw);
                    if (!isset($field['options'][$value])) {
                        $errors[$key] = \pc_t(':label: ungültiger Wert.', [':label' => \pc_t($field['label'] ?? $key)]);
                    }
                    $data[$key] = $value;
                    break;

                case 'stance':
                    $value = trim($raw);
                    if (!in_array($value, ['anti', 'pro'], true)) {
                        $errors[$key] = \pc_t(':label: bitte Pro oder Anti wählen.', [':label' => \pc_t($field['label'] ?? $key)]);
                    }
                    $data[$key] = $value;
                    break;
            }
        }

        // Freigegebene Inhalte: jede inhaltliche Änderung zählt als redaktionelle
        // Aktualisierung (nachvollziehbare Aktualisierung, Spezifikation §8).
        if ($record !== null
            && (string) $record['review_status'] === 'published'
            && Auth::can('publish')) {
            $data['last_reviewed_at'] = date('Y-m-d H:i:s');
        }

        return [$data, $errors];
    }

    /** Beziehungen validieren (Existenz, keine Duplikate durch PK). */
    private function validateRelations(string $type): array
    {
        $errors = [];
        switch ($type) {
            case 'person':
                FieldRepository::validIds((array) ($_POST['field_ids'] ?? []));
                break;
            case 'organisation':
                FieldRepository::validIds((array) ($_POST['field_ids'] ?? []));
                break;
            case 'activity':
                $category = (string) ($_POST['category'] ?? '');
                if (!ActivityRepository::isValidCategory($category)) {
                    $errors['category'] = \pc_t(':label: ungültiger Wert.', [':label' => \pc_t('Aktivitätskategorie')]);
                }
                break;
            case 'source':
                $sourceType = (string) ($_POST['source_type'] ?? '');
                if (!SourceRepository::isValidType($sourceType)) {
                    $errors['source_type'] = \pc_t(':label: ungültiger Wert.', [':label' => \pc_t('Quellentyp')]);
                }
                break;
        }
        return $errors;
    }

    /** Beziehungen innerhalb der Umgebungs-Transaktion speichern. */
    private function saveRelations(string $type, int $id): void
    {
        switch ($type) {
            case 'person':
                RelationRepository::setPersonFields($id, (array) ($_POST['field_ids'] ?? []));
                RelationRepository::setPersonOrganisations($id, $this->personOrgLinksFromPost());
                break;

            case 'organisation':
                RelationRepository::setOrganisationFields($id, (array) ($_POST['field_ids'] ?? []));
                break;

            case 'activity':
                RelationRepository::setActivityPersons($id, (array) ($_POST['person_ids'] ?? []));
                RelationRepository::setActivityOrganisations($id, (array) ($_POST['organisation_ids'] ?? []));
                RelationRepository::setActivitySources($id, (array) ($_POST['source_ids'] ?? []));
                break;
        }
    }

    private function personOrgLinksFromPost(): array
    {
        $ids = array_values((array) ($_POST['org_ids'] ?? []));
        $kinds = array_values((array) ($_POST['org_kind'] ?? []));
        $notes = array_values((array) ($_POST['org_note'] ?? []));

        $links = [];
        foreach ($ids as $i => $orgId) {
            $links[] = [
                'organisation_id' => Validator::int($orgId) ?? 0,
                'relation_kind'   => (string) ($kinds[$i] ?? 'other'),
                'note'            => (string) ($notes[$i] ?? ''),
            ];
        }
        return $links;
    }

    private function relationData(string $type, int $id): array
    {
        if ($id === 0) {
            return $this->emptyRelationData();
        }

        $data = match ($type) {
            'person' => [
                'field_ids' => RelationRepository::personFieldIds($id),
                'org_links' => RelationRepository::personOrganisationLinks($id),
            ],
            'organisation' => [
                'field_ids' => RelationRepository::organisationFieldIds($id),
            ],
            'activity' => [
                'person_ids'       => RelationRepository::activityPersonIds($id),
                'organisation_ids' => RelationRepository::activityOrganisationIds($id),
                'source_ids'       => RelationRepository::activitySourceIds($id),
            ],
            default => [],
        };

        $data['labels'] = $this->selectedLabels($type, $data);
        return $data;
    }

    /** id → Anzeige-Label für bereits verknüpfte Datensätze. */
    private function selectedLabels(string $type, array $data): array
    {
        $labels = [];

        $labelize = static function (array $rows, string $labelCol): array {
            $map = [];
            foreach ($rows as $row) {
                $map[(int) $row['id']] = (string) $row[$labelCol];
            }
            return $map;
        };

        if (!empty($data['field_ids'])) {
            $ids = array_map('intval', $data['field_ids']);
            $labels['field'] = $labelize(
                \PC\Database::all(
                    'SELECT id, name FROM pc_fields WHERE id IN ('
                    . implode(',', array_fill(0, count($ids), '?')) . ')',
                    $ids
                ),
                'name'
            );
        }

        foreach ([
            'person_ids'       => ['pc_persons', 'name'],
            'organisation_ids' => ['pc_organisations', 'name'],
            'source_ids'       => ['pc_sources', 'title'],
        ] as $key => [$table, $col]) {
            if (!empty($data[$key])) {
                $ids = array_map('intval', $data[$key]);
                $labels[str_replace('_ids', '', $key)] = $labelize(
                    \PC\Database::all(
                        "SELECT id, {$col} AS label FROM {$table} WHERE id IN ("
                        . implode(',', array_fill(0, count($ids), '?')) . ')',
                        $ids
                    ),
                    'label'
                );
            }
        }

        if (!empty($data['org_links'])) {
            $orgIds = array_map(static fn (array $l): int => (int) $l['organisation_id'], $data['org_links']);
            $labels['org_links'] = $labelize(
                \PC\Database::all(
                    'SELECT id, name AS label FROM pc_organisations WHERE id IN ('
                    . implode(',', array_fill(0, count($orgIds), '?')) . ')',
                    $orgIds
                ),
                'label'
            );
        }

        return $labels;
    }

    private function emptyRelationData(): array
    {
        return [
            'field_ids' => [],
            'org_links' => [],
            'person_ids' => [],
            'organisation_ids' => [],
            'source_ids' => [],
        ];
    }

    private function valuesFromRecord(array $config, ?array $record): array
    {
        $values = [];
        foreach (array_keys($config['fields']) as $key) {
            $values[$key] = (string) ($record[$key] ?? '');
        }
        return $values;
    }

    private function listFilters(string $type): array
    {
        $filters = [
            'q'      => Validator::text((string) ($_GET['q'] ?? ''), 100),
            'status' => in_array($_GET['status'] ?? '', self::ALL_STATUSES, true) ? (string) $_GET['status'] : '',
        ];

        if ($type === 'activity') {
            $cat = (string) ($_GET['kategorie'] ?? '');
            $filters['kategorie'] = ActivityRepository::isValidCategory($cat) ? $cat : '';
        }
        if ($type === 'source') {
            $t = (string) ($_GET['quelltyp'] ?? '');
            $filters['quelltyp'] = SourceRepository::isValidType($t) ? $t : '';
        }
        if ($type === 'person' || $type === 'organisation') {
            $filters['feld'] = Validator::text((string) ($_GET['feld'] ?? ''), 120);
        }
        if ($type === 'person' || $type === 'organisation' || $type === 'activity') {
            $filters['haltung'] = in_array($_GET['haltung'] ?? '', ['pro', 'anti'], true) ? (string) $_GET['haltung'] : '';
        }

        $sortWhitelist = [
            'person' => ['name', 'updated_at'],
            'organisation' => ['name', 'updated_at'],
            'activity' => ['title', 'updated_at', 'event_date'],
            'source' => ['title', 'updated_at', 'published_at'],
        ];
        $sort = (string) ($_GET['sortierung'] ?? '');
        $filters['sortierung'] = in_array($sort, $sortWhitelist[$type], true) ? $sort : ($type === 'person' || $type === 'organisation' ? 'name' : 'updated_at');
        $filters['richtung'] = ($_GET['richtung'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $filters;
    }

    private function listRows(string $type, array $filters, int $page, int $perPage): array
    {
        $config = EntityConfig::get($type);
        [$where, $params] = $this->listWhere($type, $filters);
        $whereSql = implode(' AND ', $where) ?: '1=1';

        $total = (int) Database::value(
            "SELECT COUNT(*) FROM {$config['table']} t WHERE {$whereSql}",
            $params
        );

        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $sortCol = $filters['sortierung'];
        $dir = $filters['richtung'] === 'asc' ? 'ASC' : 'DESC';

        $items = Database::all(
            $this->listSelect($type)
            . " FROM {$config['table']} t WHERE {$whereSql}"
            . " ORDER BY t.{$sortCol} {$dir}, t.id DESC LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        return ['items' => $items, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** @return array{0: list<string>, 1: list<mixed>} */
    private function listWhere(string $type, array $filters): array
    {
        $where = ['1=1'];
        $params = [];

        if ($filters['q'] !== '') {
            $like = '%' . PersonRepository::escapeLike($filters['q']) . '%';
            $cols = $type === 'person' ? ['name', 'stage_name', 'slug']
                : ($type === 'organisation' ? ['name', 'slug']
                : ($type === 'activity' ? ['title', 'slug', 'description'] : ['title', 'slug', 'publisher']));
            $parts = [];
            foreach ($cols as $col) {
                $parts[] = "t.{$col} LIKE ?";
                $params[] = $like;
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }

        if ($filters['status'] !== '') {
            $where[] = 't.review_status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['kategorie'])) {
            $where[] = 't.category = ?';
            $params[] = $filters['kategorie'];
        }
        if (!empty($filters['quelltyp'])) {
            $where[] = 't.source_type = ?';
            $params[] = $filters['quelltyp'];
        }
        if (!empty($filters['haltung'])) {
            $where[] = 't.stance = ?';
            $params[] = $filters['haltung'];
        }
        if (!empty($filters['feld'])) {
            $pivot = $type === 'person' ? 'pc_person_fields' : 'pc_organisation_fields';
            $fk = $type === 'person' ? 'person_id' : 'organisation_id';
            $where[] = "EXISTS (SELECT 1 FROM {$pivot} pf WHERE pf.{$fk} = t.id AND pf.field_id = "
                . '(SELECT id FROM pc_fields WHERE slug = ? AND kind = ?))';
            $params[] = $filters['feld'];
            $params[] = $type === 'person' ? 'person' : 'organisation';
        }

        return [$where, $params];
    }

    private function listSelect(string $type): string
    {
        return match ($type) {
            'person' => "SELECT t.*, t.name AS sort_title,
                    (SELECT GROUP_CONCAT(f.name ORDER BY f.sort, f.name SEPARATOR ', ')
                       FROM pc_person_fields pf JOIN pc_fields f ON f.id = pf.field_id
                      WHERE pf.person_id = t.id) AS field_names,
                    (SELECT COUNT(*) FROM pc_activity_persons ap WHERE ap.person_id = t.id) AS link_count",
            'organisation' => "SELECT t.*, t.name AS sort_title,
                    (SELECT GROUP_CONCAT(f.name ORDER BY f.sort, f.name SEPARATOR ', ')
                       FROM pc_organisation_fields ofx JOIN pc_fields f ON f.id = ofx.field_id
                      WHERE ofx.organisation_id = t.id) AS field_names",
            'activity' => "SELECT t.*, t.title AS sort_title,
                    (SELECT COUNT(*) FROM pc_activity_sources asrc WHERE asrc.activity_id = t.id) AS link_count",
            default => "SELECT t.*, t.title AS sort_title,
                    (SELECT COUNT(*) FROM pc_activity_sources asrc WHERE asrc.source_id = t.id) AS link_count",
        };
    }

    /** Grund für eine blockierte Freigabe oder null. */
    private function publishBlockReason(string $type, array $record): ?string
    {
        if ($type === 'person' || $type === 'organisation') {
            if (trim((string) ($record['description'] ?? '')) === '') {
                return 'Für die Freigabe wird eine Beschreibung benötigt (Kontextpflicht, Spezifikation §9).';
            }
        }

        if ($type === 'source') {
            if (trim((string) ($record['url'] ?? '')) === '' && trim((string) ($record['archive_url'] ?? '')) === '') {
                return 'Eine Quelle braucht eine Quellen-URL oder eine Archiv-URL.';
            }
        }

        if ($type === 'activity'
            && in_array($record['category'], ['funding', 'org_support'], true)
            && !ActivityRepository::hasPublishedSource((int) $record['id'])) {
            return 'Finanzielle Unterstützung / Unterstützung einer Organisation darf nur '
                . 'mit mindestens einer freigegebenen Quelle veröffentlicht werden.';
        }

        return null;
    }
}
