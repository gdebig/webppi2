<?php

declare(strict_types=1);

namespace Core\Mail;

use PHPMailer\PHPMailer\PHPMailer;

final class Mailer implements MailerInterface
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config,
    ) {
    }

    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): bool
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = is_string($this->config['host'] ?? null) ? $this->config['host'] : '127.0.0.1';
        $mail->Port = is_numeric($this->config['port'] ?? null) ? (int) $this->config['port'] : 587;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;

        $username = is_string($this->config['username'] ?? null) ? $this->config['username'] : '';
        $password = is_string($this->config['password'] ?? null) ? $this->config['password'] : '';
        if ($username !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
        }

        $encryption = is_string($this->config['encryption'] ?? null) ? strtolower($this->config['encryption']) : 'tls';
        if ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        }

        $fromAddress = is_string($this->config['from_address'] ?? null) ? $this->config['from_address'] : 'no-reply@fair.eng.ui.ac.id';
        $fromName = is_string($this->config['from_name'] ?? null) ? $this->config['from_name'] : 'FAIR2 PPI FT UI';

        $mail->setFrom($fromAddress, $fromName);
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body = $htmlBody;
        $mail->AltBody = $textBody !== '' ? $textBody : strip_tags($htmlBody);

        return $mail->send();
    }
}
