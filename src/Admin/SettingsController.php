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
            'mail' => [
                'host'     => SettingRepository::get('mail_host'),
                'port'     => SettingRepository::get('mail_port') !== '' ? SettingRepository::get('mail_port') : '587',
                'user'     => SettingRepository::get('mail_user'),
                'from'     => SettingRepository::get('mail_from'),
                'has_pass' => SettingRepository::get('mail_pass') !== '',
            ],
            'update' => [
                'channel'     => SettingRepository::get('update_channel', 'release'),
                'auto'        => SettingRepository::get('update_auto', '1') === '1',
                'auto_dev'    => SettingRepository::get('update_auto_dev', '0') === '1',
                'github_repo' => SettingRepository::get('update_github_repo', 'ZeroIchiro/pridechecker'),
                'gitea_url'   => SettingRepository::get('update_gitea_url', 'http://192.168.1.2:3001'),
                'gitea_repo'  => SettingRepository::get('update_gitea_repo', 'RaineSchroeder/PrideChecker'),
                'last_check'  => SettingRepository::get('update_last_check'),
                'last_result' => SettingRepository::get('update_last_result'),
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

        $updateChannel = in_array($_POST['update_channel'] ?? '', ['release', 'dev'], true)
            ? (string) $_POST['update_channel'] : 'release';
        $githubRepo = Validator::text((string) ($_POST['update_github_repo'] ?? ''), 190);
        $giteaRepo = Validator::text((string) ($_POST['update_gitea_repo'] ?? ''), 190);
        $giteaUrl = trim((string) ($_POST['update_gitea_url'] ?? ''));

        // Mail-Konfiguration (GUI) — Passwort write-only: nur überschreiben,
        // wenn ein neues eingetragen wurde.
        $mailHost = Validator::text((string) ($_POST['mail_host'] ?? ''), 190);
        $mailPortRaw = trim((string) ($_POST['mail_port'] ?? ''));
        $mailPort = $mailPortRaw !== '' ? Validator::int($mailPortRaw) : null;
        $mailUser = Validator::text((string) ($_POST['mail_user'] ?? ''), 190);
        $mailPass = (string) ($_POST['mail_pass'] ?? '');
        $mailFromRaw = trim((string) ($_POST['mail_from'] ?? ''));
        $mailFrom = $mailFromRaw !== '' ? Validator::email($mailFromRaw) : '';

        $repoPattern = '~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$~';
        if ($githubRepo !== '' && preg_match($repoPattern, $githubRepo) !== 1) {
            $errors[] = pc_t('GitHub-Repository muss im Format Besitzer/Repository angegeben werden.');
        }
        if ($giteaRepo !== '' && preg_match($repoPattern, $giteaRepo) !== 1) {
            $errors[] = pc_t('Gitea-Repository muss im Format Besitzer/Repository angegeben werden.');
        }
        if ($giteaUrl !== '') {
            $validatedUrl = Validator::url($giteaUrl);
            if ($validatedUrl === null) {
                $errors[] = pc_t('Gitea-URL muss eine absolute http(s)-Adresse sein.');
            } else {
                $giteaUrl = rtrim($validatedUrl, '/');
            }
        }
        if ($mailPortRaw !== '' && ($mailPort === null || $mailPort < 1 || $mailPort > 65535)) {
            $errors[] = pc_t('Mail-Port muss zwischen 1 und 65535 liegen.');
        }
        if ($mailFromRaw !== '' && $mailFrom === null) {
            $errors[] = pc_t('Absenderadresse (From) sieht nicht gültig aus.');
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
        SettingRepository::set('update_channel', $updateChannel);
        SettingRepository::set('update_auto', !empty($_POST['update_auto']) ? '1' : '0');
        SettingRepository::set('update_auto_dev', !empty($_POST['update_auto_dev']) ? '1' : '0');
        SettingRepository::set('update_github_repo', $githubRepo);
        SettingRepository::set('update_gitea_url', $giteaUrl);
        SettingRepository::set('update_gitea_repo', $giteaRepo);
        SettingRepository::set('mail_host', $mailHost);
        SettingRepository::set('mail_port', $mailPort !== null ? (string) $mailPort : '');
        SettingRepository::set('mail_user', $mailUser);
        if ($mailPass !== '') {
            SettingRepository::set('mail_pass', $mailPass);
        }
        SettingRepository::set('mail_from', (string) ($mailFrom ?? ''));

        Flash::set('ok', pc_t('Einstellungen gespeichert.'));
        pc_redirect('admin/einstellungen');
    }

    /** Testmail aus der Einstellungsseite (nur Administrator). */
    public function testMail(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Einstellungen sind der Administrator-Rolle vorbehalten.'));
            \pc_redirect('admin');
        }

        $to = Validator::email((string) ($_POST['mail_test_to'] ?? ''));
        if ($to === null) {
            Flash::set('error', pc_t('Bitte eine gültige Ziel-Adresse für die Testmail angeben.'));
            \pc_redirect('admin/einstellungen');
        }
        if (!\PC\Mailer::configured()) {
            Flash::set('error', pc_t('Mail ist nicht konfiguriert: Kein SMTP-Host gesetzt.'));
            \pc_redirect('admin/einstellungen');
        }

        $result = \PC\Mailer::sendTest($to);
        if ($result === true) {
            Flash::set('ok', pc_t('Testmail gesendet an :to', [':to' => $to]));
        } else {
            Flash::set('error', pc_t('Testmail fehlgeschlagen: :error', [':error' => $result]));
        }
        \pc_redirect('admin/einstellungen');
    }

    /** Live-Update-Prüfung aus der Einstellungsseite (nur Administrator). */
    public function runCheck(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Einstellungen sind der Administrator-Rolle vorbehalten.'));
            pc_redirect('admin');
        }

        $updater = new \PC\Updater(\PC\Database::pdo());
        try {
            $result = $updater->check();

            $release = is_array($result['release'] ?? null) ? $result['release'] : [];
            if (!empty($release['error'])) {
                $parts[] = pc_t('Release-Kanal nicht erreichbar.');
            } else {
                $parts[] = pc_t('Release-Kanal: :version (:status).', [
                    ':version' => (string) ($release['version'] ?? '—'),
                    ':status'  => !empty($release['version']) && version_compare((string) $release['version'], PC_VERSION, '>')
                        ? pc_t('Update verfügbar') : pc_t('aktuell'),
                ]);
            }

            $dev = is_array($result['dev'] ?? null) ? $result['dev'] : [];
            if (!empty($dev['error'])) {
                $parts[] = pc_t('Dev-Kanal nicht erreichbar.');
            } else {
                $known = SettingRepository::get('dev_last_sha');
                $parts[] = pc_t('Dev-Kanal: Commit :sha (:status).', [
                    ':sha'    => mb_substr((string) ($dev['sha'] ?? ''), 0, 10),
                    ':status' => ($dev['sha'] ?? '') !== '' && ($dev['sha'] ?? '') !== $known ? pc_t('neu') : pc_t('bekannt'),
                ]);
            }

            Flash::set('ok', pc_t('Prüfung abgeschlossen.') . ' ' . implode(' ', $parts));
        } catch (\RuntimeException $e) {
            Flash::set('error', $e->getMessage());
        }
        pc_redirect('admin/einstellungen');
    }

    /** Update direkt webbasiert einspielen (nur Administrator). */
    public function applyUpdate(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Einstellungen sind der Administrator-Rolle vorbehalten.'));
            pc_redirect('admin');
        }

        $channel = ($_POST['channel'] ?? '') === 'dev' ? 'dev' : 'release';
        if ($channel === 'dev' && empty($_POST['confirm_dev'])) {
            Flash::set('error', pc_t('Dev-Update erfordert Bestätigung: lokale, nicht committete Änderungen würden überschrieben.'));
            pc_redirect('admin/einstellungen');
        }

        @set_time_limit(300);
        $updater = new \PC\Updater(\PC\Database::pdo());
        try {
            $outcome = $updater->apply($channel);
            Flash::set('ok', $outcome['message']);
        } catch (\RuntimeException $e) {
            Flash::set('error', $e->getMessage());
        }
        pc_redirect('admin/einstellungen');
    }

    /** Schema prüfen/ergänzen (nur Administrator) — repariert fehlende Tabellen. */
    public function repairSchema(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Einstellungen sind der Administrator-Rolle vorbehalten.'));
            pc_redirect('admin');
        }

        try {
            $updater = new \PC\Updater(\PC\Database::pdo());
            $outcome = $updater->repairSchema();
            Flash::set('ok', $outcome['message']);
        } catch (\RuntimeException $e) {
            Flash::set('error', $e->getMessage());
        }
        pc_redirect('admin/einstellungen');
    }

    /** Rechtstexte (Impressum/Datenschutz) bearbeiten (nur Administrator). */
    public function legalForm(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Einstellungen sind der Administrator-Rolle vorbehalten.'));
            pc_redirect('admin');
        }

        pc_render('admin/legal', [
            'imprint_de' => self::legalValue('legal_imprint_de', 'legal_imprint'),
            'imprint_en' => SettingRepository::get('legal_imprint_en'),
            'privacy_de' => self::legalValue('legal_privacy_de', 'legal_privacy'),
            'privacy_en' => SettingRepository::get('legal_privacy_en'),
        ], pc_t('Rechtliches'), ['layout' => 'admin/layout', 'nav' => 'legal']);
    }

    /** Sprach-Variante; bei leerer Deutsch-Variante der 0.3.6-Einsprachig-Stand. */
    private static function legalValue(string $keyDe, string $keyLegacy): string
    {
        $value = SettingRepository::get($keyDe);
        return $value !== '' ? $value : SettingRepository::get($keyLegacy);
    }

    public function legalSave(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Einstellungen sind der Administrator-Rolle vorbehalten.'));
            pc_redirect('admin');
        }

        foreach (['imprint', 'privacy'] as $page) {
            foreach (['de', 'en'] as $locale) {
                SettingRepository::set(
                    'legal_' . $page . '_' . $locale,
                    Validator::longText((string) ($_POST[$page . '_' . $locale] ?? ''), 100000)
                );
            }
        }

        Flash::set('ok', pc_t('Rechtstexte gespeichert.'));
        pc_redirect('admin/rechtliches');
    }
}
