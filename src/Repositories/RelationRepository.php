<?php
declare(strict_types=1);
/**
 * PrideChecker — Beziehungsverwaltung.
 *
 * Pivot-Tabellen mit Fremdschlüsseln; referenzierte IDs werden vor dem
 * Schreiben validiert, doppelte Zuordnungen sind durch Primärschlüssel
 * ausgeschlossen. Ab 0.3.0: Person↔Bereiche, Werk↔Bereiche, Werk↔Person
 * (mit Rolle). Quellen sind keine Beziehung mehr, sondern Direktkinder
 * der Person (siehe CrudController::saveSources).
 */

namespace PC\Repositories;

use PC\Database;
use PC\Validator;

final class RelationRepository
{
    /**
     * Setzt eine N:M-Beziehung (delete + insert in Transaktion).
     * $ids müssen zuvor validiert worden sein.
     */
    public static function setMany(string $pivotTable, string $leftColumn, int $leftId, string $rightColumn, array $rightIds): void
    {
        $rightIds = array_values(array_unique(array_map('intval', $rightIds)));
        Database::transaction(static function () use ($pivotTable, $leftColumn, $leftId, $rightColumn, $rightIds): void {
            Database::run(
                "DELETE FROM {$pivotTable} WHERE {$leftColumn} = ?",
                [$leftId]
            );
            foreach ($rightIds as $rightId) {
                Database::run(
                    "INSERT IGNORE INTO {$pivotTable} ({$leftColumn}, {$rightColumn}) VALUES (?, ?)",
                    [$leftId, $rightId]
                );
            }
        });
    }

    /** Aktuelle Rechts-Seiten-IDs einer Beziehung lesen. */
    public static function manyIds(string $pivotTable, string $leftColumn, int $leftId, string $rightColumn): array
    {
        $rows = Database::all(
            "SELECT {$rightColumn} AS id FROM {$pivotTable} WHERE {$leftColumn} = ? ORDER BY {$rightColumn}",
            [$leftId]
        );
        return array_map('intval', array_column($rows, 'id'));
    }

    /** Tätigkeitsbereiche einer Person setzen. */
    public static function setPersonFields(int $personId, array $fieldIds): void
    {
        self::setMany('pc_person_fields', 'person_id', $personId, 'field_id', FieldRepository::validIds($fieldIds));
    }

    public static function personFieldIds(int $personId): array
    {
        return self::manyIds('pc_person_fields', 'person_id', $personId, 'field_id');
    }

    /** Medienarten eines Werks setzen. */
    public static function setWorkFields(int $werkId, array $fieldIds): void
    {
        self::setMany('pc_work_fields', 'werk_id', $werkId, 'field_id', FieldRepository::validIds($fieldIds));
    }

    public static function workFieldIds(int $werkId): array
    {
        return self::manyIds('pc_work_fields', 'werk_id', $werkId, 'field_id');
    }

    /**
     * Werk ↔ Personen mit Rollenangabe (z. B. „Autorin", „Sprecherin").
     * Rollen sind freier Text und bewusst keine feste Liste — die Rolle
     * sagt, WER das Werk mitgestaltet hat, nicht, WELCHE Position die
     * Person vertritt.
     */
    public static function setWorkPersons(int $werkId, array $links): void
    {
        $links = self::normalizeWorkPersonLinks($links);
        Database::transaction(static function () use ($werkId, $links): void {
            Database::run('DELETE FROM pc_work_persons WHERE werk_id = ?', [$werkId]);
            foreach ($links as $link) {
                Database::run(
                    'INSERT IGNORE INTO pc_work_persons (werk_id, person_id, role) VALUES (?, ?, ?)',
                    [$werkId, $link['person_id'], $link['role']]
                );
            }
        });
    }

    /** @return list<array{person_id:int, role:string}> */
    public static function workPersonLinks(int $werkId): array
    {
        $rows = Database::all(
            'SELECT person_id, role FROM pc_work_persons WHERE werk_id = ? ORDER BY person_id',
            [$werkId]
        );
        return array_map(static fn (array $r): array => [
            'person_id' => (int) $r['person_id'],
            'role'      => (string) $r['role'],
        ], $rows);
    }

    private static function normalizeWorkPersonLinks(array $links): array
    {
        $personIds = FieldRepository::filterExisting('pc_persons', array_column($links, 'person_id'));
        $valid = array_fill_keys(array_map('intval', $personIds), true);

        $result = [];
        $seen = [];
        foreach ($links as $link) {
            $personId = (int) ($link['person_id'] ?? 0);
            if (!isset($valid[$personId]) || isset($seen[$personId])) {
                continue;
            }
            $seen[$personId] = true;
            $result[] = [
                'person_id' => $personId,
                'role'      => Validator::text((string) ($link['role'] ?? ''), 120),
            ];
        }
        return $result;
    }
}
