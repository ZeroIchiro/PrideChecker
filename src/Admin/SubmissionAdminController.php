<?php
declare(strict_types=1);
/**
 * PrideChecker — Verwaltung der öffentlichen Hinweise und Korrekturen.
 */

namespace PC\Admin;

use PC\Auth;
use PC\Flash;
use PC\Repositories\FieldRepository;
use PC\Repositories\SettingRepository;
use PC\Repositories\SubmissionRepository;
use PC\Validator;

final class SubmissionAdminController
{
    public function index(array $params = []): void
    {
        $filters = [
            'kind'   => in_array($_GET['art'] ?? '', ['hint', 'correction'], true) ? (string) $_GET['art'] : '',
            'status' => in_array($_GET['status'] ?? '', ['new', 'in_review', 'accepted', 'rejected', 'resolved'], true)
                ? (string) $_GET['status'] : '',
            'stance' => in_array($_GET['haltung'] ?? '', ['pro', 'anti'], true) ? (string) $_GET['haltung'] : '',
        ];

        $page = max(1, (int) ($_GET['seite'] ?? 1));
        $result = SubmissionRepository::page($filters, $page, SettingRepository::itemsPerPage());

        pc_render('admin/submissions', [
            'result'  => $result,
            'filters' => $filters,
            'canManage' => Auth::can('publish'),
        ], pc_t('Hinweise & Korrekturen'), ['layout' => 'admin/layout', 'nav' => 'submissions']);
    }

    public function show(array $params): void
    {
        $submission = SubmissionRepository::find((int) ($params['id'] ?? 0));
        if ($submission === null) {
            \PC\Router::fail(404, pc_t('Meldung nicht gefunden.'));
            return;
        }

        pc_render('admin/submission', [
            'submission' => $submission,
            'canManage'  => Auth::can('publish'),
            'field_names' => FieldRepository::namesForSlugs(
                array_filter(array_map('trim', explode(',', (string) ($submission['field_slugs'] ?? ''))))
            ),
            'field_detail' => (string) ($submission['field_detail'] ?? ''),
        ], pc_t('Meldung #:id', [':id' => $submission['id']]), ['layout' => 'admin/layout', 'nav' => 'submissions']);
    }

    public function setStatus(array $params): void
    {
        if (!Auth::can('publish')) {
            Flash::set('error', pc_t('Dafür fehlt dir die Berechtigung (Redaktionsebene erforderlich).'));
            \pc_redirect('admin/hinweise');
        }

        $id = (int) ($params['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        $note = Validator::longText((string) ($_POST['admin_note'] ?? ''), 2000);

        if (!SubmissionRepository::setStatus($id, $status, $note)) {
            Flash::set('error', pc_t('Unbekannter Status.'));
        } else {
            Flash::set('ok', pc_t('Meldung aktualisiert.'));
        }
        \pc_redirect('admin/hinweise/' . $id);
    }
}
