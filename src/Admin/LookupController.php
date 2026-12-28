<?php
declare(strict_types=1);
/**
 * PrideChecker — AJAX-Auswahlfelder (Backend).
 *
 * Nur für angemeldete Redaktion. Liefert Kandidaten für Verknüpfungs-
 * felder; nie interne Notizen.
 */

namespace PC\Admin;

use PC\Database;
use PC\Repositories\PersonRepository;

final class LookupController
{
    public function search(array $params = []): void
    {
        header('X-Robots-Tag: noindex');
        header('Cache-Control: no-store');

        $type = (string) ($_GET['typ'] ?? '');
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q === '') {
            \pc_json(['items' => []]);
        }
        $like = '%' . PersonRepository::escapeLike(mb_substr($q, 0, 100)) . '%';

        $items = match ($type) {
            'person' => $this->personResults($like),
            'werk'   => $this->werkResults($like),
            'field_person' => $this->fieldResults('person', $like),
            'field_werk'   => $this->fieldResults('werk', $like),
            default => [],
        };

        \pc_json(['items' => $items]);
    }

    private function personResults(string $like): array
    {
        return array_map(static fn (array $r): array => [
            'id'    => (int) $r['id'],
            'label' => $r['name'] . ($r['stage_name'] !== '' ? ' (' . $r['stage_name'] . ')' : ''),
            'meta'  => $r['review_status'] === 'published' ? \pc_t('freigegeben') : \pc_status_label($r['review_status']),
        ], Database::all(
            'SELECT id, name, stage_name, review_status FROM pc_persons
             WHERE name LIKE ? OR stage_name LIKE ?
             ORDER BY name COLLATE utf8mb4_unicode_ci ASC LIMIT 10',
            [$like, $like]
        ));
    }

    private function werkResults(string $like): array
    {
        return array_map(static fn (array $r): array => [
            'id'    => (int) $r['id'],
            'label' => $r['title'],
            'meta'  => $r['review_status'] === 'published' ? \pc_t('freigegeben') : \pc_status_label($r['review_status']),
        ], Database::all(
            'SELECT id, title, review_status FROM pc_works
             WHERE title LIKE ?
             ORDER BY title COLLATE utf8mb4_unicode_ci ASC LIMIT 10',
            [$like]
        ));
    }

    private function fieldResults(string $kind, string $like): array
    {
        return array_map(static fn (array $r): array => [
            'id'    => (int) $r['id'],
            'label' => $r['name'],
            'meta'  => '',
        ], Database::all(
            'SELECT id, name FROM pc_fields WHERE kind = ? AND name LIKE ? ORDER BY sort, name LIMIT 10',
            [$kind, $like]
        ));
    }
}
