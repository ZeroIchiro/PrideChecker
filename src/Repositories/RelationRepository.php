<?php
declare(strict_types=1);
/**
 * PrideChecker — Beziehungsverwaltung.
 *
 * Alle Beziehungen werden über Pivot-Tabellen mit Fremdschlüsseln
 * gepflegt. Referenzierte IDs werden vor dem Schreiben validiert;
 * doppelte Zuordnungen sind durch Primärschlüssel ausgeschlossen.
 */

namespace PC\Repositories;

use PC\Database;
use PC\Repositories\FieldRepository;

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

    /** Tätigkeitsbereiche einer Organisation setzen. */
    public static function setOrganisationFields(int $organisationId, array $fieldIds): void
    {
        self::setMany('pc_organisation_fields', 'organisation_id', $organisationId, 'field_id', FieldRepository::validIds($fieldIds));
    }

    public static function organisationFieldIds(int $organisationId): array
    {
        return self::manyIds('pc_organisation_fields', 'organisation_id', $organisationId, 'field_id');
    }

    /** Aktivität ↔ Personen. */
    public static function setActivityPersons(int $activityId, array $personIds): void
    {
        self::setMany('pc_activity_persons', 'activity_id', $activityId, 'person_id', FieldRepository::filterExisting('pc_persons', $personIds));
    }

    public static function activityPersonIds(int $activityId): array
    {
        return self::manyIds('pc_activity_persons', 'activity_id', $activityId, 'person_id');
    }

    /** Aktivität ↔ Organisationen. */
    public static function setActivityOrganisations(int $activityId, array $organisationIds): void
    {
        self::setMany('pc_activity_organisations', 'activity_id', $activityId, 'organisation_id', FieldRepository::filterExisting('pc_organisations', $organisationIds));
    }

    public static function activityOrganisationIds(int $activityId): array
    {
        return self::manyIds('pc_activity_organisations', 'activity_id', $activityId, 'organisation_id');
    }

    /** Aktivität ↔ Quellen. */
    public static function setActivitySources(int $activityId, array $sourceIds): void
    {
        self::setMany('pc_activity_sources', 'activity_id', $activityId, 'source_id', FieldRepository::filterExisting('pc_sources', $sourceIds));
    }

    public static function activitySourceIds(int $activityId): array
    {
        return self::manyIds('pc_activity_sources', 'activity_id', $activityId, 'source_id');
    }

    /**
     * Person ↔ Organisation mit Art der Verbindung und Anmerkung.
     * Hinweis aus der Spezifikation: Eine bloße Mitgliedschaft ist kein
     * Beleg für die Unterstützung sämtlicher Positionen — deshalb werden
     * Art und Kontext explizit erfasst.
     */
    public static function setPersonOrganisations(int $personId, array $links): void
    {
        $links = self::normalizePersonOrgLinks($links);
        Database::transaction(static function () use ($personId, $links): void {
            Database::run('DELETE FROM pc_person_organisations WHERE person_id = ?', [$personId]);
            foreach ($links as $link) {
                Database::run(
                    'INSERT IGNORE INTO pc_person_organisations (person_id, organisation_id, relation_kind, note)
                     VALUES (?, ?, ?, ?)',
                    [$personId, $link['organisation_id'], $link['relation_kind'], $link['note']]
                );
            }
        });
    }

    /** @return list<array{organisation_id:int, relation_kind:string, note:string}> */
    public static function personOrganisationLinks(int $personId): array
    {
        $rows = Database::all(
            'SELECT organisation_id, relation_kind, note FROM pc_person_organisations WHERE person_id = ?',
            [$personId]
        );
        return array_map(static fn (array $r): array => [
            'organisation_id' => (int) $r['organisation_id'],
            'relation_kind'   => (string) $r['relation_kind'],
            'note'            => (string) $r['note'],
        ], $rows);
    }

    private static function normalizePersonOrgLinks(array $links): array
    {
        $orgIds = FieldRepository::filterExisting('pc_organisations', array_column($links, 'organisation_id'));
        $orgIds = array_map('intval', array_flip(array_flip($orgIds))); // duplikatfrei, Reihenfolge egal
        $valid = array_fill_keys($orgIds, true);
        $kinds = ['member', 'founder', 'donor', 'supporter', 'employee', 'other'];

        $result = [];
        foreach ($links as $link) {
            $orgId = (int) ($link['organisation_id'] ?? 0);
            if (!isset($valid[$orgId])) {
                continue;
            }
            $kind = in_array($link['relation_kind'] ?? '', $kinds, true) ? $link['relation_kind'] : 'other';
            $result[] = [
                'organisation_id' => $orgId,
                'relation_kind'   => $kind,
                'note'            => \PC\Validator::text((string) ($link['note'] ?? ''), 255),
            ];
        }

        // Doppelte Zuordnungen ausschließen: erste Definition gewinnt.
        $seen = [];
        return array_values(array_filter($result, static function (array $link) use (&$seen): bool {
            if (isset($seen[$link['organisation_id']])) {
                return false;
            }
            $seen[$link['organisation_id']] = true;
            return true;
        }));
    }
}
