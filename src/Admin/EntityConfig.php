<?php
declare(strict_types=1);
/**
 * PrideChecker — Entitätskonfiguration für die generische Verwaltung.
 *
 * Table-driven: Ein CrudController bedient alle vier Datentypen über
 * diese Spezifikation (Felder, Validierung, Verknüpfungen, Listen).
 */

namespace PC\Admin;

final class EntityConfig
{
    /**
     * Feldtypen: text, textarea, works (Liste je Zeile), url, date, enum,
     * multi_field (Tätigkeitsbereiche), multi_relation (Token-Auswahl),
     * person_orgs (Verbindungen mit Art/Anmerkung).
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
                'fields'    => [
                    'name'        => ['type' => 'text', 'label' => 'Name', 'required' => true, 'max' => 190],
                    'stance'      => ['type' => 'stance', 'label' => 'Haltung', 'required' => true],
                    'stage_name'  => ['type' => 'text', 'label' => 'Künstlername', 'max' => 190],
                    'description' => ['type' => 'textarea', 'label' => 'Biografische Beschreibung', 'max' => 8000],
                    'fields'      => ['type' => 'multi_field', 'label' => 'Tätigkeitsbereiche', 'kind' => 'person'],
                    'works'       => ['type' => 'works', 'label' => 'Bekannte Werke (eines pro Zeile)'],
                    'image_url'   => ['type' => 'url', 'label' => 'Profilbild (URL)'],
                    'public_note' => ['type' => 'textarea', 'label' => 'Redaktionelle Hinweise & Korrekturen (öffentlich)', 'max' => 4000],
                    'internal_note' => ['type' => 'textarea', 'label' => 'Interne Notiz (erscheint nie öffentlich)', 'max' => 4000],
                ],
                'list_cols' => ['name', 'field_names', 'activity_count'],
            ],

            'organisation' => [
                'table'     => 'pc_organisations',
                'repo'      => \PC\Repositories\OrganisationRepository::class,
                'label'     => 'Organisation',
                'label_pl'  => 'Organisationen',
                'title_col' => 'name',
                'fields'    => [
                    'name'        => ['type' => 'text', 'label' => 'Name', 'required' => true, 'max' => 190],
                    'stance'      => ['type' => 'stance', 'label' => 'Haltung', 'required' => true],
                    'description' => ['type' => 'textarea', 'label' => 'Beschreibung', 'max' => 8000],
                    'website_url' => ['type' => 'url', 'label' => 'Offizielle Webseite'],
                    'fields'      => ['type' => 'multi_field', 'label' => 'Tätigkeitsbereiche', 'kind' => 'organisation'],
                    'public_note' => ['type' => 'textarea', 'label' => 'Redaktionelle Hinweise & Korrekturen (öffentlich)', 'max' => 4000],
                    'internal_note' => ['type' => 'textarea', 'label' => 'Interne Notiz (erscheint nie öffentlich)', 'max' => 4000],
                ],
                'list_cols' => ['name', 'field_names'],
            ],

            'activity' => [
                'table'     => 'pc_activities',
                'repo'      => \PC\Repositories\ActivityRepository::class,
                'label'     => 'Aktivität',
                'label_pl'  => 'Aktivitäten',
                'title_col' => 'title',
                'fields'    => [
                    'title'      => ['type' => 'text', 'label' => 'Titel', 'required' => true, 'max' => 190],
                    'category'   => [
                        'type' => 'enum', 'label' => 'Aktivitätskategorie', 'required' => true,
                        'options' => [
                            'statement'            => 'Öffentliche Aussage',
                            'political_engagement' => 'Politisches Engagement',
                            'funding'              => 'Finanzielle Unterstützung',
                            'org_support'          => 'Unterstützung einer Organisation',
                            'campaign'             => 'Teilnahme an Kampagnen',
                            'other'                => 'Sonstige dokumentierte Aktivität',
                        ],
                    ],
                    'event_date'  => ['type' => 'date', 'label' => 'Ereignisdatum'],
                    'stance'      => ['type' => 'stance', 'label' => 'Haltung', 'required' => true],
                    'description' => ['type' => 'textarea', 'label' => 'Beschreibung', 'max' => 12000],
                    'context'     => ['type' => 'textarea', 'label' => 'Redaktioneller Kontext (öffentlich)', 'max' => 8000],
                    'persons'     => ['type' => 'multi_relation', 'label' => 'Beteiligte Personen', 'target' => 'person'],
                    'organisations' => ['type' => 'multi_relation', 'label' => 'Beteiligte Organisationen', 'target' => 'organisation'],
                    'sources'     => ['type' => 'multi_relation', 'label' => 'Zugeordnete Quellen', 'target' => 'source'],
                    'public_note' => ['type' => 'textarea', 'label' => 'Redaktionelle Hinweise & Korrekturen (öffentlich)', 'max' => 4000],
                    'internal_note' => ['type' => 'textarea', 'label' => 'Interne Notiz (erscheint nie öffentlich)', 'max' => 4000],
                ],
                'list_cols' => ['title', 'category', 'event_date'],
            ],

            'source' => [
                'table'     => 'pc_sources',
                'repo'      => \PC\Repositories\SourceRepository::class,
                'label'     => 'Quelle',
                'label_pl'  => 'Quellen',
                'title_col' => 'title',
                'fields'    => [
                    'title'        => ['type' => 'text', 'label' => 'Titel', 'required' => true, 'max' => 190],
                    'url'          => ['type' => 'url', 'label' => 'Quellen-URL'],
                    'publisher'    => ['type' => 'text', 'label' => 'Herausgeber', 'max' => 190],
                    'author'       => ['type' => 'text', 'label' => 'Autor', 'max' => 190],
                    'published_at' => ['type' => 'date', 'label' => 'Veröffentlichungsdatum'],
                    'retrieved_at' => ['type' => 'date', 'label' => 'Abrufdatum'],
                    'archive_url'  => ['type' => 'url', 'label' => 'Archiv-URL'],
                    'source_type'  => [
                        'type' => 'enum', 'label' => 'Quellentyp', 'required' => true,
                        'options' => [
                            'interview' => 'Originalinterview',
                            'statement' => 'Öffentliche Erklärung',
                            'social'    => 'Social-Media-Beitrag',
                            'press'     => 'Pressebericht',
                            'official'  => 'Offizielles Dokument',
                            'other'     => 'Sonstige Quelle',
                        ],
                    ],
                ],
                'list_cols' => ['title', 'publisher', 'source_type', 'published_at'],
            ],
        ];
    }

    public static function get(string $type): ?array
    {
        return self::all()[$type] ?? null;
    }

    /** Zieltabelle für Beziehungs-Auswahl (Lookup). */
    public static function relationTargets(): array
    {
        return [
            'person'       => ['table' => 'pc_persons',       'label_col' => 'name'],
            'organisation' => ['table' => 'pc_organisations', 'label_col' => 'name'],
            'source'       => ['table' => 'pc_sources',       'label_col' => 'title'],
            'activity'     => ['table' => 'pc_activities',    'label_col' => 'title'],
        ];
    }
}
