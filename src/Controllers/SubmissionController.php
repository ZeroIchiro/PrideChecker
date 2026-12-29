<?php
declare(strict_types=1);
/**
 * PrideChecker — Öffentliche Formulare: Hinweis einreichen / Korrektur melden.
 *
 * Schutzkombination: CSRF-Token, Honeypot-Feld, Mindestausfüllzeit,
 * IP-basiertes Ratenlimit. Keine rohe IP-Speicherung (gesalzener Hash).
 */

namespace PC\Controllers;

use PC\RateLimiter;
use PC\Repositories\SubmissionRepository;
use PC\Validator;

final class SubmissionController
{
    private const KINDS = [
        'hint'       => ['form' => 'hinweis',    'title' => 'Hinweis einreichen'],
        'correction' => ['form' => 'korrektur',  'title' => 'Korrektur melden'],
    ];

    public function hintForm(array $params = []): void
    {
        $this->renderForm('hint');
    }

    public function correctionForm(array $params = []): void
    {
        $this->renderForm('correction');
    }

    public function hintSubmit(array $params = []): void
    {
        $this->handle('hint');
    }

    public function correctionSubmit(array $params = []): void
    {
        $this->handle('correction');
    }

    private function renderForm(string $kind): void
    {
        $meta = self::KINDS[$kind];
        $values = [
            'subject_type'  => 'person',
            'stance'        => '',
            'subject_label' => trim((string) ($_GET['betreff'] ?? '')),
            'sender_name'   => '',
            'sender_email'  => '',
            'message'       => '',
            'work_year'     => '',
            'field_slugs'   => [],
            'field_detail'  => '',
        ];

        pc_render($meta['form'], [
            'kind'          => $kind,
            'values'        => $values,
            'errors'        => [],
            'person_fields' => \PC\Repositories\FieldRepository::all('person'),
            'werk_fields'   => \PC\Repositories\FieldRepository::all('werk'),
        ], pc_t($meta['title']));
    }

    private function handle(string $kind): void
    {
        $meta = self::KINDS[$kind];

        // Nur Hinweise wählen den Typ; Korrekturen bleiben allgemein.
        $subjectType = 'general';
        if ($kind === 'hint') {
            $candidate = (string) ($_POST['subject_type'] ?? '');
            $subjectType = in_array($candidate, ['person', 'werk', 'general'], true) ? $candidate : 'general';
        }

        $stance = trim((string) ($_POST['stance'] ?? ''));
        $workYear = null;
        if ($subjectType === 'werk') {
            $year = Validator::int((string) ($_POST['work_year'] ?? ''));
            $workYear = ($year !== null && $year >= 1000 && $year <= 2100) ? $year : null;
        }

        $values = [
            'subject_type'  => $subjectType,
            'stance'        => $stance,
            'subject_label' => Validator::text((string) ($_POST['subject_label'] ?? ''), 255),
            'sender_name'   => Validator::text((string) ($_POST['sender_name'] ?? ''), 190),
            'sender_email'  => trim((string) ($_POST['sender_email'] ?? '')),
            'message'       => Validator::longText((string) ($_POST['message'] ?? ''), 10000),
            'work_year'     => $workYear,
            'field_slugs'   => [],
            'field_detail'  => Validator::text((string) ($_POST['field_detail'] ?? ''), 190),
        ];

        $errors = [];
        if ($values['subject_label'] === '') {
            $errors['subject_label'] = pc_t('Bitte gib an, worum es geht (Person, Werk oder ein allgemeines Thema).');
        }
        if ($subjectType !== 'werk' && !array_key_exists($stance, \pc_stances())) {
            $errors['stance'] = pc_t('Bitte wähle die Ausrichtung (Pro oder Anti).');
        }
        if (mb_strlen($values['message']) < 20) {
            $errors['message'] = pc_t('Bitte beschreibe den Hinweis mit mindestens 20 Zeichen.');
        }
        if ($values['sender_email'] !== '' && Validator::email($values['sender_email']) === null) {
            $errors['sender_email'] = pc_t('Die E-Mail-Adresse sieht nicht gültig aus (optional, aber wenn, dann korrekt).');
        }
        $values['sender_email'] = $values['sender_email'] !== '' ? (string) Validator::email($values['sender_email']) : '';

        // Kategorien/Art: nur Slugs der passenden Art; jeweils genau eine
        // (Tätigkeitsbereich und Art des Werks sind Einzel-Auswahlen).
        $fieldKind = $subjectType === 'werk' ? 'werk' : 'person';
        $values['field_slugs'] = \PC\Repositories\FieldRepository::validSlugs(
            array_map('strval', (array) ($_POST['field_slugs'] ?? [])),
            $fieldKind
        );
        if (count($values['field_slugs']) > 1) {
            $values['field_slugs'] = array_slice($values['field_slugs'], 0, 1);
        }

        // Spamschutz
        if (!$this->spamCheckOk($errors)) {
            // Bewusst ohne Details antworten, damit Angreifer nichts lernen.
            $errors['form'] = pc_t('Die Meldung konnte nicht angenommen werden. Bitte versuche es später erneut.');
        }

        if ($errors !== []) {
            pc_render($meta['form'], [
                'kind'          => $kind,
                'values'        => $values,
                'errors'        => $errors,
                'person_fields' => \PC\Repositories\FieldRepository::all('person'),
                'werk_fields'   => \PC\Repositories\FieldRepository::all('werk'),
            ], pc_t($meta['title']));
            return;
        }

        $payload = [
            'kind'           => $kind,
            'stance'         => $subjectType === 'werk' ? null : $stance,
            'subject_type'   => $subjectType,
            'subject_label'  => $values['subject_label'],
            'subject_id'     => null,
            'sender_name'    => $values['sender_name'],
            'sender_email'   => $values['sender_email'],
            'message'        => $values['message'],
            'work_year'      => $values['work_year'],
            'field_slugs'    => $values['field_slugs'] !== [] ? implode(',', $values['field_slugs']) : null,
            'field_detail'   => $values['field_detail'] !== '' ? $values['field_detail'] : null,
            'ip_hash'        => \pc_ip_hash(),
        ];
        SubmissionRepository::create($payload);

        \PC\Mailer::notifySubmission($kind, $payload);

        \pc_redirect($kind === 'hint' ? 'hinweis-einreichen?gesendet=1' : 'korrektur-melden?gesendet=1');
    }

    /** @param array<string,string> $errors */
    private function spamCheckOk(array &$errors): bool
    {
        // Honeypot: Feld ist im CSS unsichtbar und muss leer bleiben.
        if (trim((string) ($_POST['pc_website'] ?? '')) !== '') {
            return false;
        }

        // Mindestausfüllzeit gegen Bots (Formular-Timestamp).
        $openedAt = (int) ($_POST['pc_opened_at'] ?? 0);
        $now = time();
        if ($openedAt <= 0 || $openedAt > $now || ($now - $openedAt) < 3 || ($now - $openedAt) > 86400) {
            return false;
        }

        // Ratenlimit pro IP-Hash.
        if (!RateLimiter::allowSubmission(\pc_ip_hash())) {
            return false;
        }

        return true;
    }
}
