<?php

declare(strict_types=1);

namespace CareOfID\Http\View;

use CareOfID\Domain\Identity\PublicProfile;
use CareOfID\Domain\Provider\ProviderDestination;
use CareOfID\Domain\Provider\ProviderRepository;
use InvalidArgumentException;

final class PublicProfileCardRenderer
{
    public function __construct(private ProviderRepository $providers, private ProviderDestination $destinations) {}

    public function renderCareOfIdBrandProfile(): string
    {
        $links = [
            ['facebook', 'https://www.facebook.com/careofid'],
            ['instagram', 'https://www.instagram.com/careofid/'],
            ['linkedin', 'https://www.linkedin.com/company/careofid'],
            ['x', 'https://x.com/careofid'],
            ['youtube', 'https://www.youtube.com/@careofid'],
            ['link', 'https://careofid.com'],
        ];
        $items = '';
        foreach ($links as [$provider, $address]) {
            $safeAddress = PageRenderer::escape($address);
            $icon = '/assets/providers/' . match ($provider) {
                'facebook' => 'facebook.svg',
                'instagram' => 'instagram.svg',
                'linkedin' => 'linkedin.svg',
                'x' => 'x.svg',
                'youtube' => 'youtube.svg',
                default => 'link.svg',
            };
            $items .= '<li><a class="provider-link" href="'.$safeAddress.'" aria-label="Open CareOfID on '.PageRenderer::escape($provider).'">'
                .'<img class="provider-icon" src="'.$icon.'" alt=""><span class="provider-address">'.$safeAddress.'</span></a></li>';
        }
        $qrUrl = '/CareOfID/qr-code.svg';
        $canonicalUrl = 'https://careofid.com/CareOfID';
        $safeCanonicalUrl = PageRenderer::escape($canonicalUrl);

        return <<<HTML
<article class="card profile-card">
<img class="profile-avatar profile-logo" src="/assets/careofid-logo.png" alt="CareOfID logo">
<div><p class="eyebrow">COID Profile</p><h1>CareOfID</h1><p class="profile-coid">@CareOfID</p></div>
<p class="identifier-notice">A COID is a user-selected platform identifier—not proof of identity, trademark ownership, endorsement, or affiliation.</p>
<section aria-labelledby="links-heading-careofid"><h2 id="links-heading-careofid">Links</h2><ul class="provider-links">{$items}</ul></section>
<section class="profile-qr" aria-labelledby="qr-heading-careofid"><h2 id="qr-heading-careofid">Share this COID</h2><button class="qr-enlarge" type="button" data-qr-open aria-label="Enlarge QR code for the CareOfID COID Profile"><img src="{$qrUrl}" alt="QR code for the CareOfID COID Profile" width="220" height="220"></button><p class="qr-hint">Tap QR code to enlarge</p></section>
<dialog class="qr-dialog" data-qr-dialog aria-label="Enlarged QR code for the CareOfID COID Profile"><button class="qr-close" type="button" data-qr-close aria-label="Close enlarged QR code">&times;</button><img src="{$qrUrl}" alt="QR code for the CareOfID COID Profile"></dialog>
<nav class="profile-actions" aria-label="COID actions"><div><a href="{$qrUrl}?download=1" download>Download COID QR code</a></div><div><a href="{$safeCanonicalUrl}" aria-label="Permanent COID Profile address for CareOfID">Permanent COID Profile link</a></div></nav>
</article>
HTML;
    }

    public function render(PublicProfile $profile): string
    {
        $displayCoid = PageRenderer::escape($profile->coid);
        $displayName = PageRenderer::escape($profile->displayName);
        $canonicalUrl = '/' . rawurlencode($profile->coid);
        $qrUrl = $canonicalUrl . '/qr-code.svg';
        $avatar = $profile->profileImagePath === null
            ? '<img class="profile-avatar profile-logo" src="/assets/careofid-logo.png" alt="CareOfID logo">'
            : '<img class="profile-avatar" src="' . $canonicalUrl . '/profile-image" alt="' . $displayName . '">';

        $links = '';
        foreach ($this->providers->publicLinks($profile->coidId) as $link) {
            try {
                $address = $this->destinations->build($link['url_template'], $link['handle_value']);
            } catch (InvalidArgumentException) {
                continue;
            }
            $name = PageRenderer::escape($link['display_name']);
            $href = $canonicalUrl . '/' . rawurlencode($link['slug']);
            $displayAddress = PageRenderer::escape($address);
            $icon = $this->providerIcon($link['slug']);
            $links .= "<li><a class=\"provider-link\" href=\"{$href}\" aria-label=\"Open {$name} profile: {$displayAddress}\"><img class=\"provider-icon\" src=\"{$icon}\" alt=\"\"><span class=\"provider-address\">{$displayAddress}</span></a></li>";
        }

        $linksHtml = $links === '' ? '<p>No public provider links have been added yet.</p>' : '<ul class="provider-links">' . $links . '</ul>';
        $phoneHtml = $profile->phone === null ? '' : '<p class="public-phone"><a href="tel:' . PageRenderer::escape($profile->phone) . '">' . PageRenderer::escape($profile->phone) . '</a></p>';
        $claimHtml = $profile->isClaimable ? '<div class="alert"><strong>This COID is claimable.</strong> If it belongs to you or your organization, <a href="/claim?coid=' . rawurlencode($profile->coid) . '">submit an ownership claim</a>.</div>' : '';

        return <<<HTML
<article class="card profile-card">
{$avatar}
<div><p class="eyebrow">COID Profile</p><h1>{$displayName}</h1><p class="profile-coid">@{$displayCoid}</p>{$phoneHtml}</div>
{$claimHtml}
<p class="identifier-notice">A COID is a user-selected platform identifier—not proof of identity, trademark ownership, endorsement, or affiliation.</p>
<section aria-labelledby="links-heading-{$profile->coidId}"><h2 id="links-heading-{$profile->coidId}">Links</h2>{$linksHtml}</section>
<section class="profile-qr" aria-labelledby="qr-heading-{$profile->coidId}"><h2 id="qr-heading-{$profile->coidId}">Share this COID</h2><button class="qr-enlarge" type="button" data-qr-open aria-label="Enlarge QR code for the {$displayCoid} COID Profile"><img src="{$qrUrl}" alt="QR code for the {$displayCoid} COID Profile" width="220" height="220"></button><p class="qr-hint">Tap QR code to enlarge</p></section>
<dialog class="qr-dialog" data-qr-dialog aria-label="Enlarged QR code for the {$displayCoid} COID Profile"><button class="qr-close" type="button" data-qr-close aria-label="Close enlarged QR code">&times;</button><img src="{$qrUrl}" alt="QR code for the {$displayCoid} COID Profile"></dialog>
<nav class="profile-actions" aria-label="COID actions"><div><a href="{$qrUrl}?download=1" download>Download COID QR code</a></div><div><a href="{$canonicalUrl}" aria-label="Permanent COID Profile address for {$displayCoid}">Permanent COID Profile link</a></div></nav>
</article>
HTML;
    }

    private function providerIcon(string $slug): string
    {
        $icons = ['facebook'=>'facebook.svg','github'=>'github.svg','instagram'=>'instagram.svg','linkedin'=>'linkedin.svg','tiktok'=>'tiktok.svg','twitter'=>'x.svg','x'=>'x.svg','youtube'=>'youtube.svg'];
        return '/assets/providers/' . ($icons[$slug] ?? 'link.svg');
    }
}
