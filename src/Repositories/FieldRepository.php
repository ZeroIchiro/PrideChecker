<?php
declare(strict_types=1);
/**
 * PrideChecker — Tätigkeitsbereiche / Branchen (Taxonomie-Ersatz).
 */

namespace PC\Repositories;

use PC\Database;
use PC\Slugger;
use PC\Validator;

final class FieldRepository
{
    /** Alle Bereiche einer Art (person|werk), sortiert. */
    public static function all(string $kind): array
    {
        return Database::all(
            'SELECT id, slug, name FROM pc_fields WHERE kind = ? ORDER BY sort, name',
            [$kind]
        );
    }

    /** Prüft Slugs gegen eine Art und liefert die gültigen (in Eingabereihenfolge). */
    public static function validSlugs(array $slugs, string $kind): array
    {
        $slugs = array_values(array_unique(array_filter(array_map('strval', $slugs))));
        if ($slugs === []) {
            return [];
        }
        $rows = Database::all(
            'SELECT slug FROM pc_fields WHERE kind = ? AND slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')',
            array_merge([$kind], $slugs)
        );
        return array_values(array_intersect($slugs, array_column($rows, 'slug')));
    }

    /** IDs zu gültigen Slugs einer Art (für Pivot-Zuordnungen). */
    public static function idsForSlugs(array $slugs, string $kind): array
    {
        $slugs = array_values(array_unique(array_filter(array_map('strval', $slugs))));
        if ($slugs === []) {
            return [];
        }
        $rows = Database::all(
            'SELECT id, slug FROM pc_fields WHERE kind = ? AND slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')',
            array_merge([$kind], $slugs)
        );
        $bySlug = [];
        foreach ($rows as $row) {
            $bySlug[$row['slug']] = (int) $row['id'];
        }
        $ids = [];
        foreach ($slugs as $slug) {
            if (isset($bySlug[$slug])) {
                $ids[] = $bySlug[$slug];
            }
        }
        return $ids;
    }

    /** Namen zu Slugs (anzeigeorientiert, artübergreifend). */
    public static function namesForSlugs(array $slugs): array
    {
        $slugs = array_values(array_filter(array_map('strval', $slugs)));
        if ($slugs === []) {
            return [];
        }
        $rows = Database::all(
            'SELECT name FROM pc_fields WHERE slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')',
            $slugs
        );
        return array_column($rows, 'name');
    }

    /** Bereich per Slug, inklusive Prüfung der Art. */
    public static function bySlug(string $kind, string $slug): ?array
    {
        return Database::one(
            'SELECT id, slug, name FROM pc_fields WHERE kind = ? AND slug = ?',
            [$kind, $slug]
        );
    }

    /** IDs auf Existenz prüfen (für Beziehungsspeicherung). */
    public static function validIds(array $ids): array
    {
        return self::filterExisting('pc_fields', $ids);
    }

    public static function filterExisting(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::all("SELECT id FROM {$table} WHERE id IN ({$placeholders})", $ids);
        $existing = array_map('intval', array_column($rows, 'id'));
        return array_values(array_intersect($ids, $existing));
    }

    public static function create(string $kind, string $name, int $sort = 0): int
    {
        $name = Validator::text($name, 120);
        if ($name === '') {
            throw new \InvalidArgumentException('Bereichsname darf nicht leer sein.');
        }
        $slug = Slugger::unique('pc_fields', Slugger::slugify($name));
        return Database::insert(
            'INSERT INTO pc_fields (kind, slug, name, sort) VALUES (?, ?, ?, ?)',
            [$kind, $slug, $name, $sort]
        );
    }
}
