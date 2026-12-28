<?php
declare(strict_types=1);
/**
 * PrideChecker — Sprachkatalog für Werk-Titel.
 *
 * Anzeige in der jeweiligen Landessprache (selbsterklärend, ohne
 * Übersetzungskatalog): „English", „Español", „日本語" … Codes nach
 * ISO 639-1. Der Haupttitel eines Werks trägt genau eine Sprache,
 * weitere Titel optional ebenfalls (leer = ohne Sprachangabe).
 */

namespace PC;

final class Languages
{
    /** @var array<string,string> ISO-639-1-Code → Eigenbezeichnung */
    private const NAMES = [
        'de' => 'Deutsch',
        'en' => 'English',
        'es' => 'Español',
        'fr' => 'Français',
        'it' => 'Italiano',
        'pt' => 'Português',
        'nl' => 'Nederlands',
        'sv' => 'Svenska',
        'da' => 'Dansk',
        'no' => 'Norsk',
        'fi' => 'Suomi',
        'pl' => 'Polski',
        'cs' => 'Čeština',
        'hu' => 'Magyar',
        'tr' => 'Türkçe',
        'el' => 'Ελληνικά',
        'ru' => 'Русский',
        'uk' => 'Українська',
        'ar' => 'العربية',
        'he' => 'עברית',
        'hi' => 'हिन्दी',
        'th' => 'ไทย',
        'vi' => 'Tiếng Việt',
        'ja' => '日本語',
        'ko' => '한국어',
        'zh' => '中文',
    ];

    /** @return array<string,string> Code → Eigenbezeichnung (für Auswahlfelder) */
    public static function all(): array
    {
        return self::NAMES;
    }

    /** Eigenbezeichnung eines Codes, '' bei leer/unbekannt. */
    public static function name(?string $code): string
    {
        if ($code === null || $code === '') {
            return '';
        }
        return self::NAMES[$code] ?? '';
    }

    /** Code gültig? (leer gilt als gültig = ohne Sprachangabe) */
    public static function valid(?string $code): bool
    {
        return $code === null || $code === '' || isset(self::NAMES[$code]);
    }
}
