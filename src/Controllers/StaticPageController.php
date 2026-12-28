<?php
declare(strict_types=1);
/**
 * PrideChecker — Statische Seiten (Methodik, Über uns, Rechtliches).
 *
 * Datenschutz und Impressum: Der Betreiber pflegt die Inhalte im Admin
 * („Rechtliches“). Ohne Inhalt erscheint der markierte Platzhalter;
 * automatische Rechtstexte werden nicht generiert.
 */

namespace PC\Controllers;

use PC\Repositories\SettingRepository;
use PC\I18n;

final class StaticPageController
{
    public function methodik(array $params = []): void
    {
        pc_render('methodik', [], pc_t('Methodik'), ['nav' => 'methodik']);
    }

    public function about(array $params = []): void
    {
        pc_render('ueber-uns', [], pc_t('Über uns'), ['nav' => 'ueber-uns']);
    }

    public function privacy(array $params = []): void
    {
        $this->legal('Datenschutz', 'recht.notice.privacy', 'legal_privacy');
    }

    public function imprint(array $params = []): void
    {
        $this->legal('Impressum', 'recht.notice.imprint', 'legal_imprint');
    }

    private function legal(string $headline, string $noticeKey, string $settingKey): void
    {
        // Inhalte liegen pro Sprache; die öffentliche Seite serviert die
        // Sprache des Besuchers und fällt andernfalls auf die jeweils
        // andere zurück. Beide leer → Platzhalter-Hinweis.
        $locale = I18n::locale();
        $other = $locale === 'de' ? 'en' : 'de';
        $content = trim(SettingRepository::get($settingKey . '_' . $locale));
        if ($content === '') {
            $content = trim(SettingRepository::get($settingKey . '_' . $other));
        }
        if ($content === '') {
            // Übernahme aus 0.3.6 (einsprachige Pflege) als letzter Fallback.
            $content = trim(SettingRepository::get($settingKey));
        }
        pc_render('rechtliches', [
            'headline' => pc_t($headline),
            'notice'   => pc_t($noticeKey),
            'content'  => $content !== '' ? $content : null,
        ], pc_t($headline));
    }

    public function robots(array $params = []): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /api\n";
    }
}
