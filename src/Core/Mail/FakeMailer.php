<?php

declare(strict_types=1);

namespace Core\Mail;

final class FakeMailer implements MailerInterface
{
    /** @var list<array{to_email: string, to_name: string, subject: string, html: string, text: string}> */
    private array $sent = [];

    public function __construct(
        private readonly ?string $logPath = null,
    ) {
    }

    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): bool
    {
        $entry = [
            'to_email' => $toEmail,
            'to_name' => $toName,
            'subject' => $subject,
            'html' => $htmlBody,
            'text' => $textBody !== '' ? $textBody : strip_tags($htmlBody),
        ];
        $this->sent[] = $entry;

        if ($this->logPath !== null) {
            $dir = dirname($this->logPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0750, true);
            }
            $line = sprintf(
                "[%s] TO: %s <%s> | SUBJECT: %s\n%s\n---\n",
                date('Y-m-d H:i:s'),
                $toName,
                $toEmail,
                $subject,
                $entry['text']
            );
            file_put_contents($this->logPath, $line, FILE_APPEND | LOCK_EX);
        }

        return true;
    }

    /**
     * @return list<array{to_email: string, to_name: string, subject: string, html: string, text: string}>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    public function clear(): void
    {
        $this->sent = [];
    }
}
