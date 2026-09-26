<?php

declare(strict_types=1);

namespace CareOfID\Http\View;

use InvalidArgumentException;

final class PublicPageMetadata
{
    public function __construct(
        private string $baseUrl,
        private string $path,
        private string $title,
        private string $description,
        private bool $organization = false
    ) {
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20]/', $baseUrl)
            || !str_starts_with($path, '/') || str_starts_with($path, '//')
            || preg_match('/[?#\\\\\x00-\x20]/', $path)) {
            throw new InvalidArgumentException('Public metadata requires a configured site URL and a canonical path.');
        }
    }

    public function html(): string
    {
        $base = rtrim($this->baseUrl, '/');
        $url = $base . $this->path;
        $image = $base . '/assets/careofid-logo.png';
        $title = $this->title . ' · CareOfID';
        $tags = '<link rel="canonical" href="' . PageRenderer::escape($url) . '">' . "\n";
        foreach ([
            ['name', 'description', $this->description],
            ['property', 'og:type', 'website'],
            ['property', 'og:site_name', 'CareOfID'],
            ['property', 'og:title', $title],
            ['property', 'og:description', $this->description],
            ['property', 'og:url', $url],
            ['property', 'og:image', $image],
            ['property', 'og:image:alt', 'CareOfID logo'],
            ['name', 'twitter:card', 'summary'],
            ['name', 'twitter:title', $title],
            ['name', 'twitter:description', $this->description],
            ['name', 'twitter:image', $image],
            ['name', 'twitter:image:alt', 'CareOfID logo'],
        ] as [$attribute, $name, $value]) {
            $tags .= '<meta ' . $attribute . '="' . $name . '" content="' . PageRenderer::escape($value) . '">' . "\n";
        }
        if ($this->organization && $this->path === '/') {
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                '@id' => $base . '/#organization',
                'name' => 'CareOfID',
                'url' => $base . '/',
                'logo' => $image,
            ];
            $tags .= '<script type="application/ld+json">' . json_encode($schema,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            ) . '</script>' . "\n";
        }
        return $tags;
    }
}
