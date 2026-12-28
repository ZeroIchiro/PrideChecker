<?php
declare(strict_types=1);
/**
 * PrideChecker — Einstellungen (nur Administrator).
 */

namespace PC\Admin;

use PC\Auth;
use PC\Flash;
use PC\Repositories\SettingRepository;
use PC\Validator;

final class SettingsController
{
    public function form(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Einstellungen sind der Administrator-Rolle vorbehalten.'));
            \pc_redirect('admin');
        }

        pc_render('admin/settings', [
            'values' => [
                'site_name'        => SettingRepository::get('site_name', 'PrideChecker'),
                'slogan'           => SettingRepository::get('slogan', 'Their words. Their actions. The facts.'),
                'contact_email'    => SettingRepository::get('contact_email'),
                'items_per_page'   => SettingRepository::itemsPerPage(),
                'search_min_chars' => SettingRepository::searchMinChars(),
            ],
        ], pc_t('Einstellungen'), ['layout' => 'admin/layout', 'nav' => 'settings']);
    }

    public function save(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Einstellungen sind der Administrator-Rolle vorbehalten.'));
            \pc_redirect('admin');
        }

        $siteName = Validator::text((string) ($_POST['site_name'] ?? ''), 120);
        $slogan = Validator::text((string) ($_POST['slogan'] ?? ''), 190);
        $email = Validator::email((string) ($_POST['contact_email'] ?? ''));
        $perPage = (int) ($_POST['items_per_page'] ?? 20);
        $minChars = (int) ($_POST['search_min_chars'] ?? 2);

        $errors = [];
        if ($siteName === '') {
            $errors[] = pc_t('Seitenname darf nicht leer sein.');
        }
        if ((string) ($_POST['contact_email'] ?? '') !== '' && $email === null) {
            $errors[] = pc_t('Kontakt-E-Mail sieht nicht gültig aus.');
        }
        if ($perPage < 5 || $perPage > 100) {
            $errors[] = pc_t('Einträge pro Seite: Wert zwischen 5 und 100.');
        }
        if ($minChars < 1 || $minChars > 10) {
            $errors[] = pc_t('Mindestlänge Suche: Wert zwischen 1 und 10.');
        }

        if ($errors !== []) {
            Flash::set('error', implode(' ', $errors));
            \pc_redirect('admin/einstellungen');
        }

        SettingRepository::set('site_name', $siteName);
        SettingRepository::set('slogan', $slogan);
        SettingRepository::set('contact_email', $email ?? '');
        SettingRepository::set('items_per_page', (string) $perPage);
        SettingRepository::set('search_min_chars', (string) $minChars);

        Flash::set('ok', pc_t('Einstellungen gespeichert.'));
        \pc_redirect('admin/einstellungen');
    }
}
