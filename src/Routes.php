<?php
declare(strict_types=1);
/**
 * PrideChecker — Routentabelle.
 *
 * Reihenfolge ist signifikant: konkrete Pfade vor den generischen
 * {type}-Mustern. Guard "auth" verlangt eine gültige Admin-Session.
 */

namespace PC;

use PC\Admin\AuthController;
use PC\Admin\CrudController;
use PC\Admin\DashboardController;
use PC\Admin\LookupController;
use PC\Admin\SettingsController;
use PC\Admin\UserAdminController;
use PC\Admin\SubmissionAdminController;
use PC\Controllers\HomeController;
use PC\Controllers\PersonController;
use PC\Controllers\SearchController;
use PC\Controllers\StaticPageController;
use PC\Controllers\SubmissionController;
use PC\Controllers\WorkController;

final class Routes
{
    /** @return list<array{0:string,1:string,2:array{0:string,1:string},3:?string}> */
    public static function all(): array
    {
        return [
            // --- Öffentliche Seite ------------------------------------------------
            ['GET',  '/',                     [HomeController::class, 'index'],   null],
            ['GET',  '/datenbank',            [PersonController::class, 'index'], null],
            ['GET',  '/person/{slug}',        [PersonController::class, 'show'],  null],
            ['GET',  '/werke',                [WorkController::class, 'index'],   null],
            ['GET',  '/werk/{slug}',          [WorkController::class, 'show'],    null],
            ['GET',  '/suche',                [SearchController::class, 'page'],  null],
            ['GET',  '/api/search',           [SearchController::class, 'api'],   null],
            ['GET',  '/methodik',             [StaticPageController::class, 'methodik'], null],
            ['GET',  '/ueber-uns',            [StaticPageController::class, 'about'], null],
            ['GET',  '/datenschutz',          [StaticPageController::class, 'privacy'], null],
            ['GET',  '/impressum',            [StaticPageController::class, 'imprint'], null],
            ['GET',  '/hinweis-einreichen',   [SubmissionController::class, 'hintForm'],   null],
            ['POST', '/hinweis-einreichen',   [SubmissionController::class, 'hintSubmit'], null],
            ['GET',  '/korrektur-melden',     [SubmissionController::class, 'correctionForm'],   null],
            ['POST', '/korrektur-melden',     [SubmissionController::class, 'correctionSubmit'], null],
            ['GET',  '/robots.txt',           [StaticPageController::class, 'robots'], null],

            // --- Administration ---------------------------------------------------
            ['GET',  '/admin/login',              [AuthController::class, 'form'],     null],
            ['POST', '/admin/login',              [AuthController::class, 'login'],    null],
            ['POST', '/admin/logout',             [AuthController::class, 'logout'],   'auth'],
            ['GET',  '/admin',                    [DashboardController::class, 'index'], 'auth'],
            ['GET',  '/admin/hinweise',           [SubmissionAdminController::class, 'index'], 'auth'],
            ['GET',  '/admin/hinweise/{id}',      [SubmissionAdminController::class, 'show'],  'auth'],
            ['POST', '/admin/hinweise/{id}/status', [SubmissionAdminController::class, 'setStatus'], 'auth'],
            ['GET',  '/admin/einstellungen',      [SettingsController::class, 'form'], null],
            ['POST', '/admin/einstellungen',      [SettingsController::class, 'save'], null],
            ['POST', '/admin/einstellungen/mailtest', [SettingsController::class, 'testMail'], null],
            ['GET',  '/admin/benutzer',           [UserAdminController::class, 'index'], 'auth'],
            ['POST', '/admin/benutzer',           [UserAdminController::class, 'create'], 'auth'],
            ['GET',  '/admin/benutzer/{id}',      [UserAdminController::class, 'editForm'], 'auth'],
            ['POST', '/admin/benutzer/{id}',      [UserAdminController::class, 'update'], 'auth'],
            ['POST', '/admin/updates/check',      [SettingsController::class, 'runCheck'], 'auth'],
            ['POST', '/admin/updates/apply',      [SettingsController::class, 'applyUpdate'], 'auth'],
            ['POST', '/admin/updates/repairschema', [SettingsController::class, 'repairSchema'], 'auth'],
            ['GET',  '/admin/rechtliches',        [SettingsController::class, 'legalForm'], 'auth'],
            ['POST', '/admin/rechtliches',        [SettingsController::class, 'legalSave'], 'auth'],
            ['GET',  '/admin/konto',              [AuthController::class, 'accountForm'], 'auth'],
            ['POST', '/admin/konto',              [AuthController::class, 'accountSave'], 'auth'],
            ['GET',  '/admin/passwort-vergessen', [AuthController::class, 'forgotForm'], null],
            ['POST', '/admin/passwort-vergessen', [AuthController::class, 'forgotSubmit'], null],
            ['GET',  '/admin/passwort-zuruecksetzen', [AuthController::class, 'resetForm'], null],
            ['POST', '/admin/passwort-zuruecksetzen', [AuthController::class, 'resetSubmit'], null],
            ['GET',  '/admin/api/lookup',         [LookupController::class, 'search'], 'auth'],

            ['GET',  '/admin/{type}',             [Admin\CrudController::class, 'index'],  'auth'],
            ['GET',  '/admin/{type}/neu',         [Admin\CrudController::class, 'form'],   'auth'],
            ['POST', '/admin/{type}',             [Admin\CrudController::class, 'save'],   'auth'],
            ['GET',  '/admin/{type}/{id}',        [Admin\CrudController::class, 'form'],   'auth'],
            ['POST', '/admin/{type}/{id}',        [Admin\CrudController::class, 'save'],   'auth'],
            ['POST', '/admin/{type}/{id}/status', [Admin\CrudController::class, 'status'], 'auth'],
            ['POST', '/admin/{type}/{id}/loeschen', [Admin\CrudController::class, 'delete'], 'auth'],
        ];
    }
}
