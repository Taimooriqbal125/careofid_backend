<?php

declare(strict_types=1);

namespace CareOfID\Domain\Identity;

final class ReservedCoids
{
    /** @var list<string> */
    private const NAMES = [
        'about', 'account', 'actions', 'activity', 'admin', 'api', 'assets',
        'claim', 'contact', 'cron', 'dashboard', 'faq', 'favicon.ico',
        'forgot-password', 'health', 'how-to', 'index.php', 'login', 'logout', 'privacy', 'profile',
        'qr', 'reset-password', 'robots.txt', 'search', 'signup', 'sitemap.xml',
        'shopping', 'stripe', 'terms', 'verify', 'webhook', 'www',
    ];

    public function contains(string $canonical): bool
    {
        return in_array(strtolower($canonical), self::NAMES, true);
    }

    /** @return list<string> */
    public function all(): array
    {
        return self::NAMES;
    }
}
