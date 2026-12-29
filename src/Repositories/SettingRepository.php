<?php
declare(strict_types=1);
/**
 * PrideChecker — Einstellungen (Key/Value, weiße Liste der Schlüssel).
 */

namespace PC\Repositories;

use PC\Database;

final class SettingRepository
{
    private const ALLOWED = ['site_name', 'slogan', 'contact_email', 'items_per_page', 'search_min_chars',
        'update_channel', 'update_auto', 'update_auto_dev', 'update_github_repo',
        'update_gitea_url', 'update_gitea_repo', 'dev_last_sha', 'release_last_version',
        'update_last_check', 'update_last_result',
        'legal_imprint_de', 'legal_imprint_en', 'legal_privacy_de', 'legal_privacy_en',
        'mail_host', 'mail_port', 'mail_user', 'mail_pass', 'mail_from'];

    public static function get(string $name, string $default = ''): string
    {
        $value = Database::value('SELECT value FROM pc_settings WHERE name = ?', [$name]);
        return $value === null ? $default : (string) $value;
    }

    public static function set(string $name, string $value): void
    {
        if (!in_array($name, self::ALLOWED, true)) {
            return;
        }
        Database::run(
            'INSERT INTO pc_settings (name, value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$name, $value]
        );
    }

    public static function itemsPerPage(): int
    {
        $value = (int) self::get('items_per_page', '20');
        return max(5, min(100, $value));
    }

    public static function searchMinChars(): int
    {
        $value = (int) self::get('search_min_chars', '2');
        return max(1, min(10, $value));
    }
}
