<?php
declare(strict_types=1);
/**
 * PrideChecker — Einmalige Meldungen (Flash) über Sessions.
 */

namespace PC;

final class Flash
{
    public static function set(string $type, string $message): void
    {
        Session::set('pc_flash', ['type' => $type, 'message' => $message]);
    }

    public static function take(): ?array
    {
        $flash = Session::get('pc_flash');
        Session::forget('pc_flash');
        return is_array($flash) ? $flash : null;
    }

    /** Validierungsfehler + alte Eingaben für die erneute Formularanzeige. */
    public static function setErrors(array $messages, array $values): void
    {
        Session::set('pc_form_errors', ['messages' => $messages, 'values' => $values]);
    }

    public static function takeErrors(): array
    {
        $errors = Session::get('pc_form_errors');
        Session::forget('pc_form_errors');
        return is_array($errors) ? $errors : [];
    }
}
