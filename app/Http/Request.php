<?php

declare(strict_types=1);

namespace CareOfID\Http;

final class Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $form
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $headers = [],
        public readonly array $query = [],
        public readonly array $form = [],
        public readonly ?string $clientIp = null,
        public readonly string $userAgent = '',
        public readonly string $correlationId = '',
        public readonly array $routeParams = [],
        public readonly array $files = [],
        public readonly string $rawBody = ''
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $headers = function_exists('getallheaders') ? getallheaders() : [];

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            is_string($path) && $path !== '' ? '/' . ltrim($path, '/') : '/',
            is_array($headers) ? $headers : [],
            $_GET,
            $_POST,
            isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null,
            isset($_SERVER['HTTP_USER_AGENT']) && is_string($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
            bin2hex(random_bytes(8)),
            [],
            $_FILES,
            (string) file_get_contents('php://input')
        );
    }

    public function clientKey(): string
    {
        return hash('sha256', ($this->clientIp ?? 'unknown') . '|' . mb_substr($this->userAgent, 0, 200));
    }

    /** @param array<string, string> $params */
    public function withRouteParams(array $params): self
    {
        return new self(
            $this->method,
            $this->path,
            $this->headers,
            $this->query,
            $this->form,
            $this->clientIp,
            $this->userAgent,
            $this->correlationId,
            $params,
            $this->files,
            $this->rawBody
        );
    }
}
