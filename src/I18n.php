<?php
declare(strict_types=1);
/**
 * PrideChecker — Internationalisierung (de/en).
 *
 * Fallback-Kette: Katalog der aktuellen Sprache → deutscher Katalog →
 * der Schlüssel selbst. Kurze UI-Texte nutzen den deutschen Wortlaut als
 * Schlüssel ("Datenbank"), lange Fließtexte benannte Schlüssel
 * ("methodik.intro") mit deutschem Text in languages/de.php.
 */

namespace PC;

final class I18n
{
    private const LOCALES = ['de', 'en'];
    private const DEFAULT = 'de';

    private static string $locale = self::DEFAULT;

    /** @var array<string, array<string, string>>|null */
    private static ?array $catalogs = null;

    public static function init(): void
    {
        $requested = $_GET['lang'] ?? null;
        if (is_string($requested) && in_array($requested, self::LOCALES, true)) {
            Session::set('pc_lang', $requested);
        }

        $stored = Session::get('pc_lang');
        if (is_string($stored) && in_array($stored, self::LOCALES, true)) {
            self::$locale = $stored;
            return;
        }

        self::$locale = self::negotiate();
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function translate(string $key): string
    {
        if (self::$catalogs === null) {
            self::$catalogs = self::loadCatalogs();
        }

        if (self::$locale !== self::DEFAULT) {
            $translated = self::$catalogs[self::$locale][$key] ?? null;
            if ($translated !== null && $translated !== '') {
                return $translated;
            }
        }

        return self::$catalogs[self::DEFAULT][$key] ?? $key;
    }

    /** @return array<string, array<string, string>> */
    private static function loadCatalogs(): array
    {
        $catalogs = [self::DEFAULT => []];
        foreach (self::LOCALES as $locale) {
            $file = PC_ROOT . '/languages/' . $locale . '.php';
            if (is_file($file)) {
                $data = require $file;
                if (is_array($data)) {
                    $catalogs[$locale] = $data;
                }
            }
        }
        return $catalogs;
    }

    /** Accept-Language dekodieren; ohne Header gilt Deutsch. */
    private static function negotiate(): string
    {
        $header = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
        if ($header === '') {
            return self::DEFAULT;
        }

        $best = self::DEFAULT;
        $bestQ = 0.0;
        foreach (explode(',', $header) as $part) {
            if (!preg_match('~([a-zA-Z]{1,8})(?:-[a-zA-Z0-9]+)?\s*(?:;\s*q\s*=\s*([0-9.]+))?~', trim($part), $m)) {
                continue;
            }
            $q = isset($m[2]) && $m[2] !== '' ? (float) $m[2] : 1.0;
            $lang = strtolower($m[1]);
            $lang = str_starts_with($lang, 'de') ? 'de' : (str_starts_with($lang, 'en') ? 'en' : null);
            if ($lang !== null && $q > $bestQ) {
                $best = $lang;
                $bestQ = $q;
            }
        }
        return $best;
    }
}
