<?php

declare(strict_types=1);

namespace CareOfID\Http;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = []
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8']
        );
    }

    /** @param array<string, mixed> $data */
    public static function apiSuccess(array $data = [], int $status = 200): self
    {
        return self::json(['success' => true, 'data' => (object) $data], $status)
            ->withHeader('Cache-Control', 'no-store');
    }

    /** @param array<string, mixed> $details */
    public static function apiError(string $code, string $message, int $status, array $details = []): self
    {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }

        return self::json(['success' => false, 'error' => $error], $status)
            ->withHeader('Cache-Control', 'no-store');
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        if (!str_starts_with($location, '/')) {
            throw new \InvalidArgumentException('Application redirects must use an absolute local path.');
        }
        return new self('', $status, ['Location' => $location]);
    }

    public static function externalRedirect(string $location): self
    {
        $parts = parse_url($location);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('External redirect must be a safe HTTPS URL.');
        }
        return new self('', 302, ['Location' => $location, 'Cache-Control' => 'no-store']);
    }

    public function withHeader(string $name, string $value): self
    {
        $clone = clone $this;
        $clone->headers[$name] = $value;
        return $clone;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }

    public function statusCode(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $header => $value) {
            if (strcasecmp($header, $name) === 0) return $value;
        }
        return null;
    }
}
