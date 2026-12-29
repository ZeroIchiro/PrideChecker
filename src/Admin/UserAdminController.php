<?php
declare(strict_types=1);
/**
 * PrideChecker — Benutzerverwaltung (nur Administrator).
 *
 * Rollen: editor (Redakteur) und admin. Konten werden deaktiviert statt
 * gelöscht. Schutzleisten: eigene Rolle/Deaktivierung nicht änderbar,
 * der letzte aktive Administrator kann nicht gesperrt oder degradiert
 * werden.
 */

namespace PC\Admin;

use PC\Auth;
use PC\Flash;
use PC\Validator;
use PC\Repositories\UserRepository;

final class UserAdminController
{
    private const ROLES = ['editor', 'admin'];

    public function index(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Die Benutzerverwaltung ist der Administrator-Rolle vorbehalten.'));
            \pc_redirect('admin');
        }

        pc_render('admin/users', [
            'users'   => UserRepository::allUsers(),
            'current' => Auth::user(),
        ], pc_t('Benutzer'), ['layout' => 'admin/layout', 'nav' => 'benutzer']);
    }

    public function create(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Die Benutzerverwaltung ist der Administrator-Rolle vorbehalten.'));
            \pc_redirect('admin');
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        $role = (string) ($_POST['role'] ?? '');
        $emailRaw = trim((string) ($_POST['email'] ?? ''));
        $email = $emailRaw !== '' ? Validator::email($emailRaw) : '';
        $password = (string) ($_POST['password'] ?? '');
        $repeat = (string) ($_POST['password_repeat'] ?? '');

        $errors = [];
        if (!preg_match('~^[A-Za-z0-9._-]{3,64}$~', $username)) {
            $errors[] = pc_t('Der Benutzername braucht 3–64 Zeichen (Buchstaben, Zahlen, Punkt, Bindestrich, Unterstrich).');
        } elseif (UserRepository::findByUsername($username) !== null) {
            $errors[] = pc_t('Der Benutzername existiert bereits.');
        }
        if (!in_array($role, self::ROLES, true)) {
            $errors[] = pc_t('Bitte eine gültige Rolle wählen.');
        }
        if ($emailRaw !== '' && $email === null) {
            $errors[] = pc_t('Die E-Mail-Adresse sieht nicht gültig aus.');
        }
        if (strlen($password) < 8 || $password !== $repeat) {
            $errors[] = pc_t('Das Start-Passwort braucht mindestens 8 Zeichen und muss zweimal identisch eingetragen sein.');
        }

        if ($errors !== []) {
            Flash::set('error', implode(' ', $errors));
            \pc_redirect('admin/benutzer');
        }

        UserRepository::create($username, $password, $role, (string) ($email ?? ''));
        Flash::set('ok', pc_t('Benutzer angelegt. Das Start-Passwort persönlich weitergeben.'));
        \pc_redirect('admin/benutzer');
    }

    public function editForm(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Die Benutzerverwaltung ist der Administrator-Rolle vorbehalten.'));
            \pc_redirect('admin');
        }

        $user = UserRepository::findById((int) $params['id']);
        if ($user === null) {
            Flash::set('error', pc_t('Benutzer nicht gefunden.'));
            \pc_redirect('admin/benutzer');
        }

        pc_render('admin/user', [
            'target'   => $user,
            'current'  => Auth::user(),
            'isSelf'   => (int) $user['id'] === (int) (Auth::user()['id'] ?? 0),
        ], pc_t('Benutzer bearbeiten'), ['layout' => 'admin/layout', 'nav' => 'benutzer']);
    }

    public function update(array $params = []): void
    {
        if (!Auth::can('manage')) {
            Flash::set('error', pc_t('Die Benutzerverwaltung ist der Administrator-Rolle vorbehalten.'));
            \pc_redirect('admin');
        }

        $target = UserRepository::findById((int) $params['id']);
        if ($target === null) {
            Flash::set('error', pc_t('Benutzer nicht gefunden.'));
            \pc_redirect('admin/benutzer');
        }

        $isSelf = (int) $target['id'] === (int) (Auth::user()['id'] ?? 0);
        $role = (string) ($_POST['role'] ?? $target['role']);
        $active = !empty($_POST['active']);
        $emailRaw = trim((string) ($_POST['email'] ?? ''));
        $email = $emailRaw !== '' ? Validator::email($emailRaw) : ($emailRaw === '' ? '' : null);
        $password = (string) ($_POST['new_password'] ?? '');
        $repeat = (string) ($_POST['new_password_repeat'] ?? '');

        $errors = [];
        if (!in_array($role, self::ROLES, true)) {
            $errors[] = pc_t('Bitte eine gültige Rolle wählen.');
        }
        if ($isSelf && $role !== $target['role']) {
            $errors[] = pc_t('Die eigene Rolle kann nicht geändert werden.');
        }
        if ($isSelf && !$active) {
            $errors[] = pc_t('Du kannst dich nicht selbst deaktivieren.');
        }
        if ($emailRaw !== '' && $email === null) {
            $errors[] = pc_t('Die E-Mail-Adresse sieht nicht gültig aus.');
        }
        if ($password !== '' && (strlen($password) < 8 || $password !== $repeat)) {
            $errors[] = pc_t('Das neue Passwort braucht mindestens 8 Zeichen.');
        }

        // Letzter aktiver Administrator: Sperrung und Degradierung blockieren.
        $demotesLastAdmin = $target['role'] === 'admin'
            && ($role !== 'admin' || (!$active && (int) $target['active'] === 1));
        if ($demotesLastAdmin && UserRepository::countActiveAdmins() <= 1) {
            $errors[] = pc_t('Der letzte aktive Administrator kann nicht gesperrt oder degradiert werden.');
        }

        if ($errors !== []) {
            Flash::set('error', implode(' ', $errors));
            \pc_redirect('admin/benutzer/' . (int) $target['id']);
        }

        if ($role !== $target['role']) {
            UserRepository::updateRole((int) $target['id'], $role);
        }
        UserRepository::updateEmail((int) $target['id'], (string) ($email ?? ''));
        if ((int) $target['active'] !== ($active ? 1 : 0)) {
            UserRepository::setActive((int) $target['id'], $active);
        }
        if ($password !== '') {
            UserRepository::updatePassword((int) $target['id'], $password);
        }

        Flash::set('ok', pc_t('Konto gespeichert.'));
        \pc_redirect('admin/benutzer');
    }
}
