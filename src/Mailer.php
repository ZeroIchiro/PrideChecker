<?php
declare(strict_types=1);
/**
 * PrideChecker — Minimaler SMTP-Versand (STARTTLS + AUTH LOGIN).
 *
 * Konfiguration, in dieser Reihenfolge:
 *   1. Admin „Einstellungen → E-Mail-Versand" (pc_settings: mail_host,
 *      mail_port, mail_user, mail_pass, mail_from)
 *   2. Fallback: 'mail'-Block in config/config.php
 * Bewusst ohne Bibliotheken: Nur was für Hinweis-Benachrichtigungen und
 * Passwort-Resets nötig ist. Versandfehler scheitern still — Meldungen
 * sind bereits gespeichert, bevor der Versand versucht wird.
 */

namespace PC;

use PC\Repositories\SettingRepository;

final class Mailer
{
    /** Effektive Konfiguration: GUI-Einstellungen überschreiben config.php. */
    private static function config(): array
    {
        $config = PC_CONFIG['mail'] ?? [];
        if (!is_array($config)) {
            $config = [];
        }
        foreach (['host', 'port', 'user', 'pass', 'from'] as $key) {
            $value = SettingRepository::get('mail_' . $key);
            if ($value !== '') {
                $config[$key] = $value;
            }
        }
        return $config;
    }

    public static function configured(): bool
    {
        return (self::config()['host'] ?? '') !== '';
    }

    /**
     * Sendet eine Text-Mail (UTF-8, quoted-printable).
     * true = gesendet; string = verständliche Fehlerursache.
     */
    public static function send(string $to, string $subject, string $body): true|string
    {
        $config = self::config();
        $host = (string) ($config['host'] ?? '');
        if ($host === '') {
            return 'Kein SMTP-Host konfiguriert.';
        }
        $port = (int) ($config['port'] ?? 587);
        $from = (string) ($config['from'] ?? '');
        if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return 'Keine gültige Absenderadresse (From) konfiguriert.';
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return 'Ungültige Ziel-Adresse.';
        }

        $socket = @fsockopen($host, $port, $errno, $errstr, 15);
        if ($socket === false) {
            return 'Verbindung zu ' . $host . ':' . $port
                . ' fehlgeschlagen (' . ($errstr !== '' ? $errstr : 'Zeitüberschreitung') . ').';
        }
        stream_set_timeout($socket, 15);

        $code = static fn (string $response): int => (int) substr($response, 0, 3);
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
        $command = static function (string $line) use ($socket, $read): string {
            fwrite($socket, $line . "\r\n");
            return $read();
        };

        $greeting = $read();
        if ($code($greeting) !== 220) {
            fclose($socket);
            return 'Server antwortet nicht korrekt (SMTP 220 erwartet).';
        }
        $ehloHost = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
        $first = $command('EHLO ' . $ehloHost);
        if ($code($first) !== 250) {
            fclose($socket);
            return 'SMTP-Begrüßung (EHLO) abgelehnt.';
        }
        if (!str_contains($first, 'STARTTLS')) {
            fclose($socket);
            return 'Server bietet kein STARTTLS an — unverschlüsselter Versand wurde abgebrochen.';
        }
        if ($code($command('STARTTLS')) !== 220) {
            fclose($socket);
            return 'STARTTLS konnte nicht aktiviert werden.';
        }
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($socket);
            return 'TLS-Handshake fehlgeschlagen (Zertifikat oder Protokoll).';
        }
        if ($code($command('EHLO ' . $ehloHost)) !== 250) {
            fclose($socket);
            return 'SMTP-Begrüßung nach TLS abgelehnt.';
        }
        if ($code($command('AUTH LOGIN')) !== 334) {
            fclose($socket);
            return 'Server unterstützt keine SMTP-Anmeldung (AUTH LOGIN).';
        }
        if ($code($command(base64_encode((string) ($config['user'] ?? '')))) !== 334) {
            fclose($socket);
            return 'SMTP-Anmeldung fehlgeschlagen (Benutzername abgelehnt).';
        }
        if ($code($command(base64_encode((string) ($config['pass'] ?? '')))) !== 235) {
            fclose($socket);
            return 'SMTP-Anmeldung fehlgeschlagen (Benutzer oder Passwort falsch).';
        }
        if ($code($command('MAIL FROM:<' . $from . '>')) !== 250) {
            fclose($socket);
            return 'Absenderadresse wurde vom Server abgelehnt (MAIL FROM).';
        }
        $rcpt = $command('RCPT TO:<' . $to . '>');
        if (!in_array($code($rcpt), [250, 251], true)) {
            fclose($socket);
            return 'Ziel-Adresse wurde vom Server abgelehnt (RCPT TO).';
        }
        if ($code($command('DATA')) !== 354) {
            fclose($socket);
            return 'Server lehnt die Datenphase ab (DATA).';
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
        if ($code($response) !== 250) {
            fclose($socket);
            return 'Nachricht wurde vom Server abgelehnt (Endantwort ' . substr($response, 0, 3) . ').';
        }
        $command('QUIT');
        fclose($socket);
        return true;
    }

    /** Testmail aus der Einstellungsseite (true oder Fehlerursache). */
    public static function sendTest(string $to): true|string
    {
        return self::send(
            $to,
            'PrideChecker — Testmail',
            "Dies ist eine Testmail aus den PrideChecker-Einstellungen.\r\n\r\n"
            . 'Wenn diese Mail ankommt, ist der Mailversand korrekt konfiguriert.'
        );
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
                $lines[] = 'Haltung: ' . \PC\pc_stance_label((string) $data['stance']);
            }
            if (!empty($data['work_year'])) {
                $lines[] = 'Jahr: ' . $data['work_year'];
            }
            if (!empty($data['field_slugs'])) {
                $lines[] = 'Bereiche/Art: ' . str_replace(',', ', ', (string) $data['field_slugs'])
                    . (!empty($data['field_detail']) ? ' — ' . $data['field_detail'] : '');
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
