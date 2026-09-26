<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Provider\DestinationLimitRepository;
use CareOfID\Domain\Identity\PublicProfileRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
use CareOfID\Http\View\PublicProfileCardRenderer;

final class HomeController
{
    public function __construct(private PageRenderer $views, private Session $session, private DestinationLimitRepository $limits, private bool $pilotInvitationOnly = false, private ?PublicProfileRepository $profiles = null, private ?PublicProfileCardRenderer $profileCards = null) {}
    public function __invoke(Request $request): Response
    {
        $notice=$this->session->pullFlash('contact_notice');if(($request->query['account']??null)==='deleted')$notice='Your CareOfID account has been permanently deleted.';$message=$notice===null?'':'<div class="alert alert-success" role="status">'.PageRenderer::escape($notice).'</div>';
        $registration = $this->pilotInvitationOnly
            ? '<aside class="alert"><strong>Private pilot:</strong> New account registration is currently available through a unique email invitation. <a href="/signup">Use your invitation</a>.</aside>'
            : '<p><a class="button" href="/signup">Claim your COID free</a></p>';
        $featuredProfile = $this->profiles?->findVisible('careofid');
        $featured = $featuredProfile !== null && $this->profileCards !== null
            ? '<section class="featured-profile" aria-label="Featured CareOfID public profile">'.$this->profileCards->render($featuredProfile).'</section>'
            : '';
        $content=<<<HTML
<section class="card hero">{$message}<img src="/assets/careofid-logo.png" alt="" width="96" height="96"><h1>One ID. Every Social Link.</h1><p>Find a COID Profile or create your own memorable identity.</p>{$registration}<form class="search-form" method="get" action="/search"><label for="home-search">COID or name</label><div><input id="home-search" name="q" required maxlength="100" placeholder="Example: cnn"><button>Search</button></div></form></section>{$featured}
HTML;
        return Response::html($this->views->publicPage('One ID for Your Social Links', $content, '/', 'Bring your social profiles and websites together with one memorable COID. Create a free CareOfID profile and share your selected links or QR code.', '<nav class="header-actions" aria-label="Account"><a class="header-action" href="/login">Sign in</a><a class="header-action" href="/signup">Create account</a></nav>', organization: true));
    }
}
