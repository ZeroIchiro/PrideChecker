<?php
declare(strict_types=1);
/**
 * PrideChecker — Minimaler SMTP-Versand (STARTTLS + AUTH LOGIN).
 *
 * Konfiguration in config/config.php:
 *   'mail' => [
 *       'host' => 'smtp.example.org',   // leer = kein Versand
 *       'port' => 587,
 *       'user' => 'benutzer',
 *       'pass' => 'geheim',
 *       'from' => 'pridechecker@example.org',
 *   ],
 * Bewusst ohne Bibliotheken: Nur was für Hinweis-Benachrichtigungen und
 * Passwort-Resets nötig ist. Fehler scheitern still (false) — Meldungen
 * sind bereits gespeichert, bevor der Versand versucht wird.
 */

namespace PC;

final class Mailer
{
    public static function configured(): bool
    {
        $config = PC_CONFIG['mail'] ?? [];
        return is_array($config) && ($config['host'] ?? '') !== '';
    }

    /** Sendet eine Text-Mail (UTF-8, quoted-printable). */
    public static function send(string $to, string $subject, string $body): bool
    {
        if (!self::configured()) {
            return false;
        }
        $config = PC_CONFIG['mail'];
        $host = (string) $config['host'];
        $port = (int) ($config['port'] ?? 587);
        $from = (string) ($config['from'] ?? '');
        if ($from === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $socket = @fsockopen($host, $port, $errno, $errstr, 15);
        if ($socket === false) {
            return false;
        }
        stream_set_timeout($socket, 15);

        $fail = static function () use ($socket): bool {
            fclose($socket);
            return false;
        };
        $read = static function () use ($socket): string {
            $data = '';
            while (($line = fgets($socket, 1024)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break; // letzte Zeile einer mehrzeiligen SMTP-Antwort
                }
            }
            return $data;
        };
        $command = static function (string $line, array $expect) use ($socket, $read, $fail): ?string {
            fwrite($socket, $line . "\r\n");
            $response = $read();
            if (!in_array((int) substr($response, 0, 3), $expect, true)) {
                return null;
            }
            return $response;
        };

        $ehloHost = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
        $greeting = $read();
        if ((int) substr($greeting, 0, 3) !== 220) {
            return $fail();
        }
        $firstEhlo = $command('EHLO ' . $ehloHost, [250]);
        if ($firstEhlo === null || !str_contains($firstEhlo, 'STARTTLS')) {
            return $fail();
        }
        if ($command('STARTTLS', [220]) === null) {
            return $fail();
        }
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return $fail();
        }
        if ($command('EHLO ' . $ehloHost, [250]) === null) {
            return $fail();
        }
        if ($command('AUTH LOGIN', [334]) === null) {
            return $fail();
        }
        if ($command(base64_encode((string) ($config['user'] ?? '')), [334]) === null) {
            return $fail();
        }
        if ($command(base64_encode((string) ($config['pass'] ?? '')), [235]) === null) {
            return $fail();
        }
        if ($command('MAIL FROM:<' . $from . '>', [250]) === null) {
            return $fail();
        }
        if ($command('RCPT TO:<' . $to . '>', [250, 251]) === null) {
            return $fail();
        }
        if ($command('DATA', [354]) === null) {
            return $fail();
        }

        $text = 'From: ' . $from . "\r\n"
            . 'To: ' . $to . "\r\n"
            . 'Subject: ' . mb_encode_mimeheader($subject) . "\r\n"
            . 'Date: ' . date('r') . "\r\n"
            . 'MIME-Version: 1.0' . "\r\n"
            . 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
            . 'Content-Transfer-Encoding: quoted-printable' . "\r\n\r\n"
            . preg_replace('/^\./m', '..', quoted_printable_encode($body));

        fwrite($socket, $text . "\r\n.\r\n");
        $response = $read();
        if ((int) substr($response, 0, 3) !== 250) {
            return $fail();
        }
        $command('QUIT', [221]);
        fclose($socket);
        return true;
    }

    /** Benachrichtigung über eine neue Meldung (scheitert still). */
    public static function notifySubmission(string $kind, array $data): void
    {
        try {
            if (!self::configured()) {
                return;
            }
            $to = \PC\Repositories\SettingRepository::get('contact_email');
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            $kindLabel = $kind === 'hint' ? 'Hinweis' : 'Korrektur';
            $typeLabel = ['person' => 'Person', 'werk' => 'Werk', 'general' => 'Allgemein'][$data['subject_type']] ?? 'Allgemein';

            $lines = ['Es ist eine neue Meldung eingegangen.', '', 'Art: ' . $kindLabel, 'Typ: ' . $typeLabel,
                'Betreff: ' . $data['subject_label']];
            if (!empty($data['stance'])) {
                $lines[] = 'Haltung: ' . mb_strtoupper($data['stance']);
            }
            if (!empty($data['work_year'])) {
                $lines[] = 'Jahr: ' . $data['work_year'];
            }
            if (!empty($data['field_slugs'])) {
                $lines[] = 'Bereiche/Art: ' . str_replace(',', ', ', (string) $data['field_slugs']);
            }
            $lines[] = '';
            $lines[] = 'Beschreibung/Belege:';
            $lines[] = (string) $data['message'];
            if (($data['sender_name'] ?? '') !== '') {
                $lines[] = '';
                $lines[] = 'Absender: ' . $data['sender_name']
                    . (($data['sender_email'] ?? '') !== '' ? ' <' . $data['sender_email'] . '>' : '');
            }
            $lines[] = '';
            $lines[] = 'Redaktion: ' . (\PC\Session::isHttps() ? 'https://' : 'http://')
                . ($_SERVER['HTTP_HOST'] ?? 'localhost') . \PC\pc_url('admin/hinweise');

            self::send($to, 'PrideChecker — neuer ' . $kindLabel . ': ' . mb_substr((string) $data['subject_label'], 0, 60),
                implode("\r\n", $lines));
        } catch (\Throwable) {
            // Versand scheitert still — die Meldung ist bereits gespeichert.
        }
    }
}
