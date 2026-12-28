<?php
declare(strict_types=1);
/**
 * PrideChecker — Eingabevalidierung.
 *
 * Zentrale Prüfroutinen: absoluter http(s)-URL-Zwang, Datumsformate,
 * E-Mail, Textbereinigung und Längenlimits. Liefert verifizierte Werte
 * oder null — Aufrufer entscheiden über Pflichtfelder.
 */

namespace PC;

final class Validator
{
    /** Nur absolute http(s)-URLs (kein javascript:, data:, …). */
    public static function url(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > 1000) {
            return null;
        }
        if (preg_match('~^https?://~i', $value) !== 1) {
            return null;
        }
        $filtered = filter_var($value, FILTER_VALIDATE_URL);
        if ($filtered === false) {
            return null;
        }
        // Steuerzeichen und Whitespace haben in URLs nichts verloren.
        if (preg_match('~[\s\x00-\x1F]~', $filtered) === 1) {
            return null;
        }
        return $filtered;
    }

    /** Datum als Y-m-d oder null. */
    public static function date(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($dt === false || $dt->format('Y-m-d') !== $value) {
            return null;
        }
        return $value;
    }

    /** E-Mail oder null. */
    public static function email(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 190) {
            return null;
        }
        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
    }

    /** Einzeiligen Text bereinigen (Zeilenumbrüche entfernen). */
    public static function text(string $value, int $maxLen = 190): string
    {
        $value = trim(preg_replace('~[\r\n\t]+~u', ' ', $value) ?? '');
        return mb_substr($value, 0, $maxLen);
    }

    /** Mehrzeiligen Text bereinigen. */
    public static function longText(string $value, int $maxLen = 20000): string
    {
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        return mb_substr($value, 0, $maxLen);
    }

    /** Ganzzahl aus Eingabe oder null. */
    public static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('~^\d{1,19}$~', $value) === 1) {
            return (int) $value;
        }
        return null;
    }
}
