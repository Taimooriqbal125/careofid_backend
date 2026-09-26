<?php

declare(strict_types=1);

namespace CareOfID\Infrastructure\Messaging;

use RuntimeException;

final class SmtpClient
{
    public function __construct(
        private string $host,
        private int $port,
        private string $fromAddress,
        private string $fromName,
        private string $encryption = 'none',
        private string $username = '',
        private string $password = '',
        private string $allowedRecipients = ''
    ) {
    }

    public function send(string $recipient, string $subject, string $text, string $messageId): void
    {
        $this->assertRecipientAllowed($recipient);
        $senderDomain = substr(strrchr($this->fromAddress, '@') ?: '', 1);
        $ehloName = $senderDomain !== '' ? $senderDomain : 'localhost';
        $transport = $this->encryption === 'ssl' ? 'ssl' : 'tcp';
        $socket = @stream_socket_client(
            sprintf('%s://%s:%d', $transport, $this->host, $this->port),
            $errorCode,
            $errorMessage,
            10,
            STREAM_CLIENT_CONNECT
        );
        if (!is_resource($socket)) {
            throw new RuntimeException(sprintf('SMTP connection failed (%d).', $errorCode));
        }
        stream_set_timeout($socket, 10);

        try {
            $this->expect($socket, [220]);
            $this->command($socket, 'EHLO ' . $ehloName, [250]);
            if ($this->encryption === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP TLS negotiation failed.');
                }
                $this->command($socket, 'EHLO ' . $ehloName, [250]);
            }
            $this->authenticate($socket);
            $this->command($socket, 'MAIL FROM:<' . $this->fromAddress . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);

            $headers = [
                'Message-ID: ' . $messageId,
                'Date: ' . gmdate(DATE_RFC2822),
                'From: ' . $this->header($this->fromName) . ' <' . $this->fromAddress . '>',
                'To: <' . $recipient . '>',
                'Subject: ' . $this->header($subject),
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];
            $body = preg_replace('/(?m)^\./', '..', str_replace(["\r\n", "\r"], "\n", $text));
            fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", $body ?? $text) . "\r\n.\r\n");
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket */
    private function authenticate($socket): void
    {
        if ($this->username === '' && $this->password === '') {
            return;
        }
        if ($this->username === '' || $this->password === '') {
            throw new RuntimeException('SMTP username and password must both be configured.');
        }

        $this->command($socket, 'AUTH LOGIN', [334]);
        $this->command($socket, base64_encode($this->username), [334]);
        $this->command($socket, base64_encode($this->password), [235]);
    }

    private function assertRecipientAllowed(string $recipient): void
    {
        if (trim($this->allowedRecipients) === '') {
            return;
        }

        $allowed = array_filter(array_map(
            static fn (string $value): string => strtolower(trim($value)),
            explode(',', $this->allowedRecipients)
        ));
        if (!in_array(strtolower(trim($recipient)), $allowed, true)) {
            throw new RuntimeException('SMTP recipient is not permitted in this environment.');
        }
    }

    /** @param resource $socket @param list<int> $codes */
    private function command($socket, string $command, array $codes): void
    {
        fwrite($socket, $command . "\r\n");
        $this->expect($socket, $codes);
    }

    /** @param resource $socket @param list<int> $codes */
    private function expect($socket, array $codes): void
    {
        $response = '';
        do {
            $line = fgets($socket, 2048);
            if ($line === false) {
                throw new RuntimeException('SMTP server closed the connection.');
            }
            $response .= $line;
        } while (isset($line[3]) && $line[3] === '-');

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new RuntimeException(sprintf('SMTP command failed with status %d.', $code));
        }
    }

    private function header(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $value)) . '?=';
    }
}
