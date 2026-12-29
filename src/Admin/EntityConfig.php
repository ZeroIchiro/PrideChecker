<?php
declare(strict_types=1);
/**
 * PrideChecker — Entitätskonfiguration für die generische Verwaltung.
 *
 * Table-driven: Ein CrudController bedient alle Datentypen über diese
 * Spezifikation (Felder, Validierung, Verknüpfungen, Listen). Ab 0.3.0:
 * Personen und Werke; Quellen sind ein Inline-Editor im Personen-Formular
 * (kein eigener Datentyp mit Verwaltungsmenü mehr).
 */

namespace PC\Admin;

final class EntityConfig
{
    /**
     * Feldtypen: text, textarea, works (Liste je Zeile), url, date, year,
     * lang (Sprach-Auswahl), stance, multi_field (Tätigkeitsbereiche/
     * Medienart), werk_persons (Beteiligte mit Rolle). 'manual' => true
     * markiert Felder, die das Formular-Template selbst rendert (Titel +
     * Sprache in einer Zeile). Datentyp 'person' erhält zusätzlich den
     * Quellen-Inline-Editor.
     *
     * @return array<string, array>
     */
    public static function all(): array
    {
        return [
            'person' => [
                'table'     => 'pc_persons',
                'repo'      => \PC\Repositories\PersonRepository::class,
                'label'     => 'Person',
                'label_pl'  => 'Personen',
                'title_col' => 'name',
                'sources'   => true,
                'fields'    => [
                    'name'        => ['type' => 'text', 'label' => 'Name', 'required' => true, 'max' => 190],
                    'stance'      => ['type' => 'stance', 'label' => 'Haltung', 'required' => true],
                    'stage_name'  => ['type' => 'text', 'label' => 'Künstlername', 'max' => 190],
                    'description' => ['type' => 'textarea', 'label' => 'Biografische Beschreibung', 'max' => 8000],
                    'fields'      => ['type' => 'field_select', 'label' => 'Tätigkeitsbereich', 'kind' => 'person'],
                    'field_detail' => ['type' => 'text', 'label' => 'Tätigkeitsbereich — Präzisierung (nur bei Sonstiges)', 'max' => 190],
                    'works'       => ['type' => 'works', 'label' => 'Bekannte Werke (eines pro Zeile)'],
                    'image_url'   => ['type' => 'url', 'label' => 'Profilbild (URL)'],
                    'public_note' => ['type' => 'textarea', 'label' => 'Redaktionelle Hinweise & Korrekturen (öffentlich)', 'max' => 4000],
                    'internal_note' => ['type' => 'textarea', 'label' => 'Interne Notiz (erscheint nie öffentlich)', 'max' => 4000],
                ],
            ],

            'werk' => [
                'table'     => 'pc_works',
                'repo'      => \PC\Repositories\WorkRepository::class,
                'label'     => 'Werk',
                'label_pl'  => 'Werke',
                'title_col' => 'title',
                'fields'    => [
                    'title'       => ['type' => 'text', 'label' => 'Titel', 'required' => true, 'max' => 190, 'manual' => true],
                    'title_lang'  => ['type' => 'lang', 'label' => 'Sprache (Haupttitel)', 'manual' => true],
                    'year'        => ['type' => 'year', 'label' => 'Jahr (Erscheinungsjahr)'],
                    'fields'      => ['type' => 'multi_field', 'label' => 'Art des Werks', 'kind' => 'werk', 'single' => true, 'required' => true],
                    'description' => ['type' => 'textarea', 'label' => 'Beschreibung', 'max' => 8000],
                    'public_note' => ['type' => 'textarea', 'label' => 'Redaktionelle Hinweise & Korrekturen (öffentlich)', 'max' => 4000],
                    'internal_note' => ['type' => 'textarea', 'label' => 'Interne Notiz (erscheint nie öffentlich)', 'max' => 4000],
                ],
            ],
        ];
    }

    public static function get(string $type): ?array
    {
        return self::all()[$type] ?? null;
    }

    /** Zieltabellen für Beziehungs-Auswahl (Lookup). */
    public static function relationTargets(): array
    {
        return [
            'person' => ['table' => 'pc_persons', 'label_col' => 'name'],
            'werk'   => ['table' => 'pc_works',   'label_col' => 'title'],
        ];
    }
}
