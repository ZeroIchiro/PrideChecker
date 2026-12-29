<?php
declare(strict_types=1);
/**
 * PrideChecker — Admin-Login/Logout.
 */

namespace PC\Admin;

use PC\Auth;
use PC\Csrf;
use PC\Flash;
use PC\RateLimiter;
use PC\Session;
use PC\Validator;
use PC\Repositories\PasswordResetRepository;
use PC\Repositories\UserRepository;

final class AuthController
{
    public function form(array $params = []): void
    {
        if (Auth::check()) {
            \pc_redirect('admin');
        }

        $returnTo = (string) Session::get('pc_login_return', '');
        Session::forget('pc_login_return');

        pc_render('admin/login', [
            'error'     => Session::takeLoginError(),
            'return_to' => $returnTo,
        ], pc_t('Redaktion — Anmeldung'), ['layout' => 'admin/layout', 'nav' => '']);
    }

    public function login(array $params = []): void
    {
        $username = Validator::text((string) ($_POST['username'] ?? ''), 64);
        $password = (string) ($_POST['password'] ?? '');

        $returnTo = (string) ($_POST['return_to'] ?? '');
        $base = \pc_base_path();
        $allowedPrefix = ($base === '' ? '' : $base) . '/admin';
        if ($returnTo === '' || !str_starts_with($returnTo, $allowedPrefix) || str_contains($returnTo, "\n")) {
            $returnTo = \pc_url('admin');
        }

        if (!Auth::attempt($username, $password)) {
            // Gesperrt (zu viele Fehlversuche)? Bewusst VOR dem generischen
            // Text unterscheidbar machen — sonst retryt man ins Leere.
            $locked = $username !== '' && !\PC\RateLimiter::allowLogin(\pc_ip_hash(), $username);
            // Einheitliche Meldung — kein Rückschluss auf existierende Konten.
            pc_render('admin/login', [
                'error'     => $locked
                    ? pc_t('Zu viele Fehlversuche: Der Zugang ist vorübergehend gesperrt. Bitte in 15 Minuten erneut versuchen.')
                    : pc_t('Anmeldung fehlgeschlagen. Konto oder Passwort prüfen; bei wiederholten Fehlversuchen wird der Zugang vorübergehend gesperrt.'),
                'return_to' => $returnTo,
            ], pc_t('Redaktion — Anmeldung'), ['layout' => 'admin/layout', 'nav' => '']);
            return;
        }

        header('Location: ' . $returnTo);
        exit;
    }

    public function logout(array $params = []): void
    {
        Auth::logout();
        \pc_redirect('admin/login');
    }

    /** „Passwort vergessen“ — Formular. */
    public function forgotForm(array $params = []): void
    {
        pc_render('admin/forgot', [
            'done' => isset($_GET['gesendet']),
        ], pc_t('Passwort vergessen'), ['layout' => 'admin/layout', 'nav' => '']);
    }

    /** „Passwort vergessen“ — Mail mit Einmal-Link (generische Antwort). */
    public function forgotSubmit(array $params = []): void
    {
        $username = Validator::text((string) ($_POST['username'] ?? ''), 64);
        $user = $username !== '' ? UserRepository::findByUsername($username) : null;
        $email = is_array($user) ? (string) ($user['email'] ?? '') : '';

        // Token nur anlegen, wenn ein Konto mit E-Mail existiert und das
        // globale Limit (5/Std.) nicht erreicht ist.
        if ($user !== null && $email !== '' && PasswordResetRepository::rateOk()) {
            $token = PasswordResetRepository::create((int) $user['id']);
            $scheme = Session::isHttps() ? 'https://' : 'http://';
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $link = $scheme . $host . \pc_url('admin/passwort-zuruecksetzen') . '?token=' . rawurlencode($token);
            \PC\Mailer::send(
                $email,
                'PrideChecker — Passwort zurücksetzen',
                "Hallo {$user['username']},\r\n\r\n"
                . "über folgenden Link kannst du innerhalb von 60 Minuten ein neues Passwort setzen:\r\n\r\n"
                . $link . "\r\n\r\n"
                . 'Falls du das nicht angefordert hast, kannst du diese Mail ignorieren.'
            );
        }

        // Bewusst generisch: kein Rückschluss auf existierende Konten.
        \pc_redirect('admin/passwort-vergessen?gesendet=1');
    }

    /** Reset-Formular mit Token. */
    public function resetForm(array $params = []): void
    {
        pc_render('admin/reset', [
            'token' => (string) ($_GET['token'] ?? ''),
        ], pc_t('Neues Passwort setzen'), ['layout' => 'admin/layout', 'nav' => '']);
    }

    /** Reset ausführen: Token prüfen, Passwort setzen, Token verbrauchen. */
    public function resetSubmit(array $params = []): void
    {
        $token = (string) ($_POST['token'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $repeat = (string) ($_POST['password_repeat'] ?? '');

        $userId = strlen($token) === 64 ? PasswordResetRepository::validUserId($token) : null;
        if ($userId === null) {
            pc_render('admin/reset', [
                'token'  => $token,
                'error'  => pc_t('Der Link ist ungültig oder abgelaufen.'),
            ], pc_t('Neues Passwort setzen'), ['layout' => 'admin/layout', 'nav' => '']);
            return;
        }
        if (strlen($password) < 8 || $password !== $repeat) {
            pc_render('admin/reset', [
                'token'  => $token,
                'error'  => pc_t('Das Passwort braucht mindestens 8 Zeichen und muss zweimal identisch eingetragen sein.'),
            ], pc_t('Neues Passwort setzen'), ['layout' => 'admin/layout', 'nav' => '']);
            return;
        }

        UserRepository::updatePassword($userId, $password);
        PasswordResetRepository::markUsed($token);
        Session::set('pc_login_error', pc_t('Passwort gesetzt. Jetzt anmelden.'));
        \pc_redirect('admin/login');
    }

    /** „Mein Konto“ — eigenes Passwort und eigene E-Mail pflegen. */
    public function accountForm(array $params = []): void
    {
        if (!Auth::check()) {
            \pc_redirect('admin/login');
        }
        $user = Auth::user();
        $row = UserRepository::findById((int) $user['id']);
        pc_render('admin/account', [
            'username' => $user['username'],
            'email'    => (string) ($row['email'] ?? ''),
        ], pc_t('Mein Konto'), ['layout' => 'admin/layout', 'nav' => 'konto']);
    }

    public function accountSave(array $params = []): void
    {
        $user = Auth::user();
        if ($user === null) {
            \pc_redirect('admin/login');
        }

        $errors = [];
        $emailRaw = trim((string) ($_POST['email'] ?? ''));
        $email = $emailRaw !== '' ? Validator::email($emailRaw) : '';
        if ($emailRaw !== '' && $email === null) {
            $errors[] = pc_t('Die E-Mail-Adresse sieht nicht gültig aus.');
        }
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $repeat = (string) ($_POST['new_password_repeat'] ?? '');
        if ($new !== '') {
            if (strlen($new) < 8) {
                $errors[] = pc_t('Das neue Passwort braucht mindestens 8 Zeichen.');
            }
            if ($new !== $repeat) {
                $errors[] = pc_t('Die neuen Passwörter stimmen nicht überein.');
            }
            $row = UserRepository::findById((int) $user['id']);
            if ($row === null || !password_verify($current, $row['password_hash'])) {
                $errors[] = pc_t('Das aktuelle Passwort ist falsch.');
            }
        }

        if ($errors !== []) {
            Flash::set('error', implode(' ', $errors));
            \pc_redirect('admin/konto');
        }

        UserRepository::updateEmail((int) $user['id'], (string) $email);
        if ($new !== '') {
            UserRepository::updatePassword((int) $user['id'], $new);
        }
        Flash::set('ok', pc_t('Konto gespeichert.'));
        \pc_redirect('admin/konto');
    }
}
