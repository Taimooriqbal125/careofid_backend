<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Identity\CoidValidator;
use CareOfID\Domain\Identity\PublicProfileRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Http\AuthenticatedUser;
use CareOfID\Http\Session;
use CareOfID\Http\View\PageRenderer;
use CareOfID\Http\View\PublicProfileCardRenderer;
use CareOfID\Infrastructure\Analytics\ProfileViewRecorder;
use CareOfID\Support\Clock;
use InvalidArgumentException;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Domain\Provider\ProviderDestination;

final class PublicProfileController
{
    public function __construct(
        private CoidValidator $validator,
        private PublicProfileRepository $profiles,
        private ProfileViewRecorder $analytics,
        private Clock $clock,
        private PageRenderer $views,
        private ?ProviderRepository $providers = null,
        private ?ProviderDestination $destinations = null,
        private ?AuthenticatedUser $auth = null,
        private ?Session $session = null,
        private ?PublicProfileCardRenderer $profileCards = null
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $requested = $request->routeParams['coid'] ?? '';
        try {
            $coid = $this->validator->validate($requested);
        } catch (InvalidArgumentException) {
            return $this->notFound();
        }
        $profile = $this->profiles->findVisible($coid->canonical);
        if ($profile === null) {
            return $this->notFound();
        }

        $this->analytics->record($profile->coidId, $request->clientIp, $request->userAgent, $this->clock->now());
        $accountAction = '<a class="header-action" href="/login">Sign in</a>';
        $middleAction = '<a class="header-action" href="/signup">Create account</a>';
        if ($this->auth?->id() !== null && $this->session !== null) {
            $csrf = PageRenderer::escape($this->session->token());
            $accountAction = '<form class="inline-link-form" method="post" action="/logout"><input type="hidden" name="_csrf" value="'.$csrf.'"><button class="link-button header-action" type="submit">Sign out</button></form>';
            $middleAction = '<a class="header-action" href="/dashboard">Back to Dashboard</a>';
        }
        $headerActions = '<nav class="header-actions" aria-label="Site and account navigation"><a class="header-action" href="/">Home</a>'.$middleAction.$accountAction.'</nav>';
        $renderer = $this->profileCards ?? ($this->providers !== null && $this->destinations !== null ? new PublicProfileCardRenderer($this->providers, $this->destinations) : null);
        $content = $renderer?->render($profile) ?? '<article class="card profile-card"><h1>'.PageRenderer::escape($profile->displayName).'</h1><p class="profile-coid">@'.PageRenderer::escape($profile->coid).'</p></article>';
        return Response::html($this->views->publicPage($profile->displayName . ' (@' . $profile->coid . ')', $content, '/' . rawurlencode($profile->coid), 'Explore the public links selected for ' . $profile->displayName . ' (@' . $profile->coid . ') on CareOfID.', $headerActions))
            ->withHeader('Cache-Control', 'private, no-store');
    }

    private function notFound(): Response
    {
        $content = '<section class="card auth-card"><h1>Profile not found</h1><p>The profile is unavailable or does not exist.</p><a class="button" href="/">Return home</a></section>';
        return Response::html($this->views->page('Profile not found', $content), 404)
            ->withHeader('Cache-Control', 'no-store');
    }

}
