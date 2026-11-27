<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Transactional email over SMTP (STARTTLS + AUTH LOGIN). When SMTP_HOST is empty, mails are
 * written to storage/logs/mail.log instead (local development).
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $text): bool
    {
        $host = AppSettings::get('smtp_host', 'SMTP_HOST');
        if (!$host) {
            $line = sprintf("[%s] To: %s | Subject: %s\n%s\n---\n", gmdate('c'), $to, $subject, $text);
            @file_put_contents(STORAGE_PATH . '/logs/mail.log', $line, FILE_APPEND);
            return true;
        }
        try {
            return self::smtp($host, (int)AppSettings::get('smtp_port', 'SMTP_PORT', '587'), $to, $subject, $text);
        } catch (\Throwable $e) {
            error_log('Mail failed: ' . $e->getMessage());
            return false;
        }
    }

    private static function smtp(string $host, int $port, string $to, string $subject, string $text): bool
    {
        $fp = stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, 10);
        if (!$fp) {
            throw new \RuntimeException("SMTP connect failed: $errstr");
        }
        $read = function () use ($fp): string {
            $out = '';
            while (($line = fgets($fp, 515)) !== false) {
                $out .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $out;
        };
        $cmd = function (string $c, string $expect) use ($fp, $read): void {
            fwrite($fp, $c . "\r\n");
            $r = $read();
            if (!str_starts_with($r, $expect)) {
                throw new \RuntimeException("SMTP unexpected reply to '" . strtok($c, ' ') . "': $r");
            }
        };
        $read();
        $cmd('EHLO bizpage', '250');
        if ($port !== 465) {
            $cmd('STARTTLS', '220');
            stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            $cmd('EHLO bizpage', '250');
        }
        if ($user = AppSettings::get('smtp_user', 'SMTP_USER')) {
            $cmd('AUTH LOGIN', '334');
            $cmd(base64_encode($user), '334');
            $cmd(base64_encode(AppSettings::secret('smtp_password', 'SMTP_PASS')), '235');
        }
        $from = AppSettings::get('smtp_from', 'MAIL_FROM', 'no-reply@localhost');
        $cmd("MAIL FROM:<$from>", '250');
        $cmd("RCPT TO:<$to>", '250');
        $cmd('DATA', '354');
        $headers = "From: BizPage <$from>\r\nTo: <$to>\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
        $body = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $text));
        $cmd($headers . "\r\n" . str_replace("\n", "\r\n", $body) . "\r\n.", '250');
        $cmd('QUIT', '221');
        fclose($fp);
        return true;
    }
}
