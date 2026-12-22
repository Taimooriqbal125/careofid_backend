<?php

declare(strict_types=1);

namespace CareOfID\Http;

use CareOfID\Config\Config;
use Throwable;

final class Kernel
{
    public function __construct(private Router $router, private Config $config)
    {
    }

    public function handle(Request $request): Response
    {
        $correlationId = $request->correlationId !== '' ? $request->correlationId : bin2hex(random_bytes(8));

        try {
            $response = $this->router->dispatch($request);
        } catch (Throwable $exception) {
            error_log(sprintf(
                '[%s] %s: %s in %s:%d',
                $correlationId,
                $exception::class,
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine()
            ));

            if (str_starts_with($request->path, '/api/')) {
                $response = $exception instanceof \InvalidArgumentException
                    ? Response::apiError('invalid_request', $exception->getMessage(), 400)
                    : Response::apiError('internal_error', 'The request could not be completed.', 500);
            } elseif (str_starts_with($request->path, '/health')) {
                $response = Response::json(['status' => 'unavailable', 'correlation_id' => $correlationId], 503);
            } else {
                $response = Response::html(sprintf(
                    '<!doctype html><title>Service error</title><h1>Something went wrong</h1><p>Reference: %s</p>',
                    htmlspecialchars($correlationId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                ), 500);
            }
        }

        $response = $response
            ->withHeader('X-Correlation-ID', $correlationId)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->withHeader('Content-Security-Policy', "default-src 'self'; base-uri 'self'; form-action 'self' https://checkout.stripe.com; frame-ancestors 'none'; object-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'");

        $environment = $this->config->string('app.environment');
        if ($environment === 'production') {
            $response = $response->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        } elseif ($environment === 'staging') {
            $response = $response->withHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
        }
        if ($this->config->boolean('app.pilot_invitation_only')) {
            $response = $response->withHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
        }

        $privatePrefixes = ['/admin', '/account', '/coid/', '/profile', '/handles', '/claim', '/shopping', '/verify'];
        $privatePath = false;
        foreach ($privatePrefixes as $prefix) {
            if (str_starts_with($request->path, $prefix)) {
                $privatePath = true;
                break;
            }
        }
        if ($privatePath || in_array($request->path, ['/login', '/signup', '/forgot-password', '/reset-password', '/dashboard'], true)) {
            $response = $response
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
        }

        return $response;
    }
}
