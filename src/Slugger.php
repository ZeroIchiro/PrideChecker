<?php
declare(strict_types=1);
/**
 * PrideChecker — URL-Slugs.
 *
 * Deutsche Umlaute werden leserfreundlich übertragen (Ä→ae), alles
 * Übrige ASCII-transliteriert. Eindeutigkeit pro Tabelle garantiert.
 */

namespace PC;

final class Slugger
{
    public static function slugify(string $text): string
    {
        $text = strtr($text, [
            'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        ]);

        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($ascii) && $ascii !== '') {
                $text = $ascii;
            }
        }

        $text = mb_strtolower($text);
        $text = preg_replace('~[^a-z0-9]+~u', '-', $text) ?? '';
        $text = trim($text, '-');
        $text = mb_substr($text, 0, 180);

        return $text !== '' ? $text : 'eintrag';
    }

    /** Stellt Eindeutigkeit sicher: "name", "name-2", "name-3", … */
    public static function unique(string $table, string $base, int $ignoreId = 0): string
    {
        $base = mb_substr($base, 0, 180);
        $candidate = $base;
        for ($i = 2; ; $i++) {
            $row = Database::one(
                "SELECT id FROM {$table} WHERE slug = ? AND id <> ? LIMIT 1",
                [$candidate, $ignoreId]
            );
            if ($row === null) {
                return $candidate;
            }
            $suffix = '-' . $i;
            $candidate = mb_substr($base, 0, 180 - mb_strlen($suffix)) . $suffix;
        }
    }
}
