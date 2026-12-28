<?php
declare(strict_types=1);
/**
 * PrideChecker — Statische Seiten (Methodik, Über uns, Rechtliches).
 *
 * Hinweis: Datenschutz und Impressum enthalten bewusst markierte
 * Platzhalter, die der Betreiber mit rechtsverbindlichen Inhalten
 * füllen muss. Automatische Rechtstexte werden nicht generiert.
 */

namespace PC\Controllers;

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
        pc_render('rechtliches', [
            'headline' => pc_t('Datenschutz'),
            'notice'   => pc_t('recht.notice.privacy'),
        ], pc_t('Datenschutz'));
    }

    public function imprint(array $params = []): void
    {
        pc_render('rechtliches', [
            'headline' => pc_t('Impressum'),
            'notice'   => pc_t('recht.notice.imprint'),
        ], pc_t('Impressum'));
    }

    public function robots(array $params = []): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /api\n";
    }
}
