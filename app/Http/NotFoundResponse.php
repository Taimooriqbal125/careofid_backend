<?php

declare(strict_types=1);

namespace CareOfID\Http;

use CareOfID\Http\View\PageRenderer;

final class NotFoundResponse
{
    public static function page(): Response
    {
        $content = '<section class="card auth-card"><h1>Page not found</h1><p>We could not find the page you requested.</p><p><a class="button" href="/">Return home</a></p></section>';
        return Response::html((new PageRenderer())->page('Page not found', $content), 404)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
    }
}
