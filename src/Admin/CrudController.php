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
 *   - Personen/Werke brauchen eine Beschreibung zur Freigabe
 *   - Personen brauchen mindestens eine Quelle (Belegpflicht)
 *   - Quellen-Zeilen brauchen Quellen-URL oder Archiv-URL
 */

namespace PC\Admin;

use PC\Auth;
use PC\Csrf;
use PC\Database;
use PC\Flash;
use PC\Repositories\FieldRepository;
use PC\Repositories\PersonRepository;
use PC\Repositories\RelationRepository;
use PC\Repositories\SettingRepository;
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

        // Hinweis/Meldung als Vorlage für einen neuen Eintrag übernehmen:
        // Name/Titel + Mitteilung vorbefüllen (nur bei frischen Formularen).
        $sourceHint = null;
        $hinweisId = (int) ($_GET['hinweis'] ?? 0);
        if ($hinweisId > 0 && $id === 0 && !is_array($errors['values'] ?? null)) {
            $sourceHint = \PC\Repositories\SubmissionRepository::find($hinweisId);
            if ($sourceHint === null) {
                $hinweisId = 0;
            } else {
                $values[$config['title_col']] = $sourceHint['subject_label'];
                $values['description'] = $sourceHint['message'];
                // Haltung der Meldung übernehmen — nur Personen haben eine
                // eigene Haltung; Werke beziehen sie aus den Beteiligten.
                if ($params['type'] === 'person' && !empty($sourceHint['stance'])) {
                    $values['stance'] = $sourceHint['stance'];
                }
                // Präzisierungsfeld (Sonstiges) aus der Meldung übernehmen.
                $values['field_detail'] = (string) ($sourceHint['field_detail'] ?? '');
                // Kategorien/Art aus den Slugs in Auswahl + Chip-Labels übernehmen.
                $slugs = array_values(array_filter(array_map('trim', explode(',', (string) $sourceHint['field_slugs']))));
                if ($slugs !== [] && isset($config['fields']['fields'])) {
                    $kind = (string) $config['fields']['fields']['kind'];
                    $bySlug = [];
                    foreach (\PC\Repositories\FieldRepository::all($kind) as $fieldRow) {
                        $bySlug[$fieldRow['slug']] = $fieldRow;
                    }
                    $ids = [];
                    $labels = [];
                    foreach ($slugs as $slug) {
                        if (isset($bySlug[$slug])) {
                            $ids[] = (int) $bySlug[$slug]['id'];
                            $labels[(int) $bySlug[$slug]['id']] = $bySlug[$slug]['name'];
                        }
                    }
                    if ($ids !== []) {
                        $relations['field_ids'] = $ids;
                        $relations['labels']['field'] = ($relations['labels']['field'] ?? []) + $labels;
                    }
                }
            }
        }

        pc_render('admin/form', [
            'config'    => $config,
            'type'      => $params['type'],
            'id'        => $id,
            'record'    => $record,
            'values'    => $values,
            'relations' => $relations,
            'werk_fields' => $params['type'] === 'werk' ? FieldRepository::all('werk') : [],
            'person_fields' => $params['type'] === 'person' ? FieldRepository::all('person') : [],
            'source_hint' => $sourceHint,
            'hinweis_id' => $hinweisId,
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
        $savedMessage = \pc_t(':label gespeichert (Status: :status).', [':label' => \pc_t($config['label']), ':status' => \pc_status_label($statusNow)]);

        // Ursprungs-Meldung als übernommen markieren (Übernahme-Flow).
        $hintId = (int) ($_POST['hinweis_id'] ?? 0);
        if ($hintId > 0) {
            $typeLabel = $params['type'] === 'person' ? \pc_t('Person') : \pc_t('Werk');
            if (\PC\Repositories\SubmissionRepository::setStatus(
                $hintId,
                'resolved',
                \pc_t('Übernommen als :type #:id.', [':type' => $typeLabel, ':id' => (string) $savedId])
            )) {
                $savedMessage .= ' ' . \pc_t('Meldung #:n als übernommen markiert.', [':n' => (string) $hintId]);
            }
        }

        Flash::set('ok', $savedMessage);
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

                case 'year':
                    if (trim($raw) === '') {
                        $data[$key] = null;
                    } else {
                        $value = Validator::int($raw);
                        if ($value === null || $value < 1900 || $value > 2100) {
                            $errors[$key] = \pc_t(':label muss eine Jahreszahl zwischen 1900 und 2100 sein.', [':label' => \pc_t($field['label'] ?? $key)]);
                        }
                        $data[$key] = $value;
                    }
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

                case 'lang':
                    $value = trim($raw);
                    if (!\PC\Languages::valid($value)) {
                        $errors[$key] = \pc_t(':label: unbekannte Sprache.', [':label' => \pc_t($field['label'] ?? $key)]);
                    }
                    $data[$key] = $value !== '' ? $value : null;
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
                    if (!array_key_exists($value, \pc_stances())) {
                        $errors[$key] = \pc_t(':label: Bitte eine Haltung wählen (Pro, Anti, Teils-Teils oder Unbestätigt).', [':label' => \pc_t($field['label'] ?? $key)]);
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

    /** Beziehungen + Quellen-Zeilen validieren. */
    private function validateRelations(string $type): array
    {
        FieldRepository::validIds((array) ($_POST['field_ids'] ?? []));

        $errors = [];
        if ($type === 'person') {
            $n = 0;
            foreach (self::sourcesFromPost() as $row) {
                $n++;
                if ($row['url'] === null && $row['archive_url'] === null) {
                    $errors['source_' . $n] = \pc_t('Quelle :n braucht eine gültige Quellen-URL oder Archiv-URL.', [':n' => (string) $n]);
                }
            }
        }

        if ($type === 'werk') {
            // „Art des Werks“ ist als Einfachauswahl (Dropdown) Pflichtfeld —
            // siehe EntityConfig: single + required.
            $fieldIds = array_values(array_filter((array) ($_POST['field_ids'] ?? [])));
            if (count($fieldIds) > 1) {
                $errors['fields'] = \pc_t('Bitte genau eine Art des Werks auswählen.');
            } elseif (count($fieldIds) === 0) {
                $errors['fields'] = \pc_t('Art des Werks ist erforderlich.');
            }

            $n = 0;
            foreach (self::titleRowsFromPost() as $row) {
                $n++;
                if (mb_strlen($row['raw']) > 190) {
                    $errors['title_' . $n] = \pc_t('Weiterer Titel :n ist zu lang (max. 190 Zeichen).', [':n' => (string) $n]);
                }
                if (!\PC\Languages::valid($row['lang'])) {
                    $errors['title_' . $n] = \pc_t('Weiterer Titel :n: unbekannte Sprache.', [':n' => (string) $n]);
                }
            }
        }
        return $errors;
    }

    /** Titel-Zeilen aus dem POST normalisieren (leere Zeilen entfallen). */
    private static function titleRowsFromPost(): array
    {
        $langs = array_values((array) ($_POST['title_langs'] ?? []));
        $titles = array_values((array) ($_POST['title_alts'] ?? []));

        $rows = [];
        $count = max(count($langs), count($titles));
        for ($i = 0; $i < $count; $i++) {
            $raw = trim((string) ($titles[$i] ?? ''));
            if ($raw === '') {
                continue;
            }
            $lang = trim((string) ($langs[$i] ?? ''));
            $rows[] = ['lang' => $lang !== '' ? $lang : null, 'title' => $raw, 'raw' => $raw];
        }
        return $rows;
    }

    /** Quellen-Zeilen aus dem POST normalisieren (leere Zeilen entfallen). */
    private static function sourcesFromPost(): array
    {
        $classes = array_values((array) ($_POST['source_class'] ?? []));
        $titles = array_values((array) ($_POST['source_title'] ?? []));
        $urls = array_values((array) ($_POST['source_url'] ?? []));
        $publishers = array_values((array) ($_POST['source_publisher'] ?? []));
        $dates = array_values((array) ($_POST['source_published_at'] ?? []));
        $archives = array_values((array) ($_POST['source_archive_url'] ?? []));

        $rows = [];
        $count = max(count($classes), count($titles), count($urls), count($publishers), count($dates), count($archives));
        for ($i = 0; $i < $count; $i++) {
            $url = trim((string) ($urls[$i] ?? ''));
            $archive = trim((string) ($archives[$i] ?? ''));
            $hasContent = $url !== '' || $archive !== ''
                || trim((string) ($titles[$i] ?? '')) !== ''
                || trim((string) ($publishers[$i] ?? '')) !== '';
            if (!$hasContent) {
                continue; // Leere Zeilen ignorieren
            }

            $rows[] = [
                'source_class' => in_array($classes[$i] ?? '', ['primary', 'secondary'], true)
                    ? (string) $classes[$i] : 'primary',
                'title'        => Validator::text((string) ($titles[$i] ?? ''), 190),
                'url'          => Validator::url($url),
                'publisher'    => Validator::text((string) ($publishers[$i] ?? ''), 190),
                'published_at' => Validator::date((string) ($dates[$i] ?? '')),
                'archive_url'  => Validator::url($archive),
            ];
        }
        return $rows;
    }

    /** Beziehungen + Quellen innerhalb der Umgebungs-Transaktion speichern. */
    private function saveRelations(string $type, int $id): void
    {
        if ($type === 'person') {
            RelationRepository::setPersonFields($id, (array) ($_POST['field_ids'] ?? []));
            Database::run('DELETE FROM pc_sources WHERE person_id = ?', [$id]);
            foreach (self::sourcesFromPost() as $row) {
                Database::run(
                    'INSERT INTO pc_sources (person_id, source_class, title, url, publisher, published_at, archive_url)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$id, $row['source_class'], $row['title'] ?: null, $row['url'], $row['publisher'] ?: null,
                     $row['published_at'], $row['archive_url']]
                );
            }
            return;
        }

        if ($type === 'werk') {
            RelationRepository::setWorkFields($id, (array) ($_POST['field_ids'] ?? []));

            $seen = [];
            Database::run('DELETE FROM pc_work_titles WHERE werk_id = ?', [$id]);
            foreach (self::titleRowsFromPost() as $row) {
                $title = Validator::text($row['raw'], 190);
                if ($title === null || isset($seen[$row['lang'] . '|' . $title])) {
                    continue;
                }
                $seen[$row['lang'] . '|' . $title] = true;
                Database::run(
                    'INSERT IGNORE INTO pc_work_titles (werk_id, lang, title) VALUES (?, ?, ?)',
                    [$id, $row['lang'], $title]
                );
            }

            $ids = array_values((array) ($_POST['person_ids'] ?? []));
            $roles = array_values((array) ($_POST['werk_roles'] ?? []));
            $links = [];
            foreach ($ids as $i => $personId) {
                $links[] = [
                    'person_id' => Validator::int($personId) ?? 0,
                    'role'      => (string) ($roles[$i] ?? ''),
                ];
            }
            RelationRepository::setWorkPersons($id, $links);
        }
    }

    private function relationData(string $type, int $id): array
    {
        if ($id === 0) {
            return $type === 'person'
                ? ['field_ids' => [], 'sources' => []]
                : ['field_ids' => [], 'title_rows' => [], 'person_ids' => [], 'werk_links' => []];
        }

        if ($type === 'person') {
            return [
                'field_ids' => RelationRepository::personFieldIds($id),
                'sources'   => Database::all(
                    'SELECT source_class, title, url, publisher, published_at, archive_url
                     FROM pc_sources WHERE person_id = ? ORDER BY source_class ASC, id ASC',
                    [$id]
                ),
                'labels'    => $this->fieldLabels(RelationRepository::personFieldIds($id)),
            ];
        }

        $fieldIds = RelationRepository::workFieldIds($id);
        return [
            'field_ids'  => $fieldIds,
            'title_rows' => Database::all(
                'SELECT lang, title FROM pc_work_titles WHERE werk_id = ? ORDER BY lang, title',
                [$id]
            ),
            'person_ids' => array_map(
                static fn (array $l): int => $l['person_id'],
                RelationRepository::workPersonLinks($id)
            ),
            'werk_links' => RelationRepository::workPersonLinks($id),
            'labels'     => array_merge(
                $this->fieldLabels($fieldIds),
                $this->idLabels('pc_persons', 'name', array_map(
                    static fn (array $l): int => $l['person_id'],
                    RelationRepository::workPersonLinks($id)
                ))
            ),
        ];
    }

    private function fieldLabels(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = Database::all(
            'SELECT id, name FROM pc_fields WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_map('intval', $ids)
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['id']] = (string) $row['name'];
        }
        return ['field' => $map];
    }

    /** id → Anzeige-Label für bereits verknüpfte Datensätze. */
    private function idLabels(string $table, string $col, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = Database::all(
            "SELECT id, {$col} AS label FROM {$table} WHERE id IN ("
            . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_map('intval', $ids)
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['id']] = (string) $row['label'];
        }
        return ['person' => $map];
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

        if ($type === 'person' || $type === 'werk') {
            $filters['feld'] = Validator::text((string) ($_GET['feld'] ?? ''), 120);
        }

        if ($type === 'person') {
            $filters['haltung'] = in_array($_GET['haltung'] ?? '', ['pro', 'anti'], true) ? (string) $_GET['haltung'] : '';
        }

        $sortWhitelist = [
            'person' => ['name', 'updated_at'],
            'werk'   => ['title', 'year', 'updated_at'],
        ];
        $sort = (string) ($_GET['sortierung'] ?? '');
        $filters['sortierung'] = in_array($sort, $sortWhitelist[$type] ?? [], true)
            ? $sort
            : ($type === 'person' ? 'name' : ($type === 'werk' ? 'title' : 'updated_at'));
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
            $cols = $type === 'person' ? ['name', 'stage_name', 'slug'] : ['title', 'slug', 'description'];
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

        if (!empty($filters['haltung'])) {
            $where[] = 't.stance = ?';
            $params[] = $filters['haltung'];
        }
        if (!empty($filters['feld'])) {
            $pivot = $type === 'person' ? 'pc_person_fields' : 'pc_work_fields';
            $fk = $type === 'person' ? 'person_id' : 'werk_id';
            $where[] = "EXISTS (SELECT 1 FROM {$pivot} pf WHERE pf.{$fk} = t.id AND pf.field_id = "
                . '(SELECT id FROM pc_fields WHERE slug = ? AND kind = ?))';
            $params[] = $filters['feld'];
            $params[] = $type === 'person' ? 'person' : 'werk';
        }

        return [$where, $params];
    }

    private function listSelect(string $type): string
    {
        if ($type === 'person') {
            return "SELECT t.*, t.name AS sort_title,
                    (SELECT GROUP_CONCAT(f.name ORDER BY f.sort, f.name SEPARATOR ', ')
                       FROM pc_person_fields pf JOIN pc_fields f ON f.id = pf.field_id
                      WHERE pf.person_id = t.id) AS field_names,
                    (SELECT COUNT(*) FROM pc_work_persons wp WHERE wp.person_id = t.id) AS link_count";
        }

        return "SELECT t.*, t.title AS sort_title,
                (SELECT GROUP_CONCAT(f.name ORDER BY f.sort, f.name SEPARATOR ', ')
                   FROM pc_work_fields wf JOIN pc_fields f ON f.id = wf.field_id
                  WHERE wf.werk_id = t.id) AS field_names,
                (SELECT COUNT(*) FROM pc_work_persons wp WHERE wp.werk_id = t.id) AS link_count";
    }

    /** Grund für eine blockierte Freigabe oder null. */
    private function publishBlockReason(string $type, array $record): ?string
    {
        if (trim((string) ($record['description'] ?? '')) === '') {
            return 'Für die Freigabe wird eine Beschreibung benötigt (Kontextpflicht, Spezifikation §9).';
        }

        if ($type === 'person') {
            $count = (int) Database::value(
                'SELECT COUNT(*) FROM pc_sources WHERE person_id = ?',
                [(int) $record['id']]
            );
            if ($count === 0) {
                return 'Für die Freigabe wird mindestens eine Quelle benötigt (Belegpflicht, Spezifikation §9).';
            }
        }

        return null;
    }
}
