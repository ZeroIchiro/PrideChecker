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
        pc_render('methodik', [], 'Methodik', ['nav' => 'methodik']);
    }

    public function about(array $params = []): void
    {
        pc_render('ueber-uns', [], 'Über uns', ['nav' => 'ueber-uns']);
    }

    public function privacy(array $params = []): void
    {
        pc_render('rechtliches', [
            'headline' => 'Datenschutz',
            'notice'   => 'Dieser Text ist ein Platzhalter und muss vom Betreiber mit dem '
                . 'tatsächlichen, rechtlich geprüften Datenschutzhinweis gefüllt werden. '
                . 'Zu erfassende Daten dieser Installation: Session-Cookie für das Redaktionssystem, '
                . 'gesalzener IP-Hash bei Hinweisen/Korrekturen (Spamschutz, automatische Löschung durch Rotierung), '
                . 'keine sonstigen personenbezogenen Daten ohne Eingabe.',
        ], 'Datenschutz');
    }

    public function imprint(array $params = []): void
    {
        pc_render('rechtliches', [
            'headline' => 'Impressum',
            'notice'   => 'Dieser Text ist ein Platzhalter und muss vom Betreiber mit den '
                . 'gesetzlich erforderlichen Anbieterangaben gefüllt werden (§ 5 DDG bzw. '
                . '§ 5 TMG in der jeweils gültigen Fassung).',
        ], 'Impressum');
    }

    public function robots(array $params = []): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /api\n";
    }
}
