<?php

declare(strict_types=1);

namespace CareOfID\Http\View;

final class PageRenderer
{
    public function __construct(private string $baseUrl = 'http://localhost:8080') {}

    public function publicPage(string $title, string $content, string $path, string $description, string $headerAction = '', bool $organization = false): string
    {
        return $this->page($title, $content, $headerAction,
            new PublicPageMetadata($this->baseUrl, $path, $title, $description, $organization));
    }

    public function page(string $title, string $content, string $headerAction = '', ?PublicPageMetadata $metadata = null): string
    {
        $metadataHtml = $metadata?->html() ?? '';
        $title = self::escape($title);
        $stylesheet = dirname(__DIR__, 3) . '/public/assets/app.css';
        $assetVersion = is_file($stylesheet) ? (string) filemtime($stylesheet) : '1';
        $script = dirname(__DIR__, 3) . '/public/assets/app.js';
        $scriptVersion = is_file($script) ? (string) filemtime($script) : '1';
        return <<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title} · CareOfID</title>
    <link rel="icon" type="image/png" href="/assets/careofid-logo.png">
    {$metadataHtml}
    <link rel="stylesheet" href="/assets/app.css?v={$assetVersion}">
    <script src="/assets/app.js?v={$scriptVersion}" defer></script>
</head>
<body>
<header class="site-header"><a href="/" class="brand">CareOfID</a>{$headerAction}</header>
<main class="page">{$content}</main>
<footer class="site-footer"><a href="/about">About</a><a href="/contact">Contact</a><a href="/terms">Terms</a><a href="/privacy">Privacy</a><a href="/account-deletion">Account deletion</a><a href="/coid-policy">COID Policy</a><a href="/rights">Report infringement</a><a href="/admin">Administrator</a><span>© 2026 CareOfID™</span></footer>
</body>
</html>
HTML;
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function pagination(string $path, array $query, int $page, int $total, int $perPage, string $pageParameter = 'page'): string
    {
        $pages = max(1, (int) ceil($total / $perPage));
        if ($pages <= 1) return '';
        $page = max(1, min($page, $pages));
        $link = static function (int $target, string $label) use ($path, $query, $pageParameter): string {
            $query[$pageParameter] = $target;
            return '<a class="button" href="'.self::escape($path.'?'.http_build_query($query)).'">'.self::escape($label).'</a>';
        };
        $previous = $page > 1 ? $link($page - 1, '← Previous') : '';
        $next = $page < $pages ? $link($page + 1, 'Next →') : '';
        return '<nav class="pagination" aria-label="Pagination">'.$previous.'<span>Page '.$page.' of '.$pages.' · '.$total.' records</span>'.$next.'</nav>';
    }
}
