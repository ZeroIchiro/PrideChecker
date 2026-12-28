<?php
declare(strict_types=1);
/**
 * PrideChecker — Admin-Login/Logout.
 */

namespace PC\Admin;

use PC\Auth;
use PC\Csrf;
use PC\RateLimiter;
use PC\Session;
use PC\Validator;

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
        ], 'Redaktion — Anmeldung', ['layout' => 'admin/layout', 'nav' => '']);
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
            // Einheitliche Meldung — kein Rückschluss auf existierende Konten.
            pc_render('admin/login', [
                'error'     => 'Anmeldung fehlgeschlagen. Konto oder Passwort prüfen; '
                    . 'bei wiederholten Fehlversuchen wird der Zugang vorübergehend gesperrt.',
                'return_to' => $returnTo,
            ], 'Redaktion — Anmeldung', ['layout' => 'admin/layout', 'nav' => '']);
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
}
