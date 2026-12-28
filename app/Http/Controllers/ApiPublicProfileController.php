<?php
declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Identity\CoidValidator;
use CareOfID\Domain\Identity\PublicProfileRepository;
use CareOfID\Domain\Provider\ProviderDestination;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Analytics\ProfileViewRecorder;
use CareOfID\Support\Clock;
use InvalidArgumentException;

final class ApiPublicProfileController
{
    public function __construct(
        private CoidValidator $validator,
        private PublicProfileRepository $profiles,
        private ProviderRepository $providers,
        private ProviderDestination $destinations,
        private ProfileViewRecorder $analytics,
        private Clock $clock
    ) {}

    public function __invoke(Request $request): Response
    {
        try {
            $coid = $this->validator->validate($request->routeParams['coid'] ?? '');
        } catch (InvalidArgumentException) {
            return $this->notFound();
        }
        $profile = $this->profiles->findVisible($coid->canonical);
        if ($profile === null) return $this->notFound();

        $path = '/' . rawurlencode($profile->coid);
        $links = [];
        foreach ($this->providers->publicLinks($profile->coidId) as $link) {
            try {
                $url = $this->destinations->build($link['url_template'], $link['handle_value']);
            } catch (InvalidArgumentException) {
                continue;
            }
            $links[] = [
                'provider' => $link['slug'],
                'displayName' => $link['display_name'],
                'url' => $url,
                'forwardPath' => $path . '/' . rawurlencode($link['slug']),
            ];
        }
        $this->analytics->record($profile->coidId, $request->clientIp, $request->userAgent, $this->clock->now());
        return Response::apiSuccess([
            'coid' => $profile->coid,
            'name' => $profile->displayName,
            'phone' => $profile->phone,
            'isClaimable' => $profile->isClaimable,
            'profilePath' => $path,
            'profileImagePath' => $profile->profileImagePath === null ? null : $path . '/profile-image',
            'links' => $links,
            'qrCodePath' => $path . '/qr-code.svg',
            'qrCodeDownloadPath' => $path . '/qr-code.svg?download=1',
        ]);
    }

    private function notFound(): Response
    {
        return Response::apiError('profile_not_found', 'The profile is unavailable or does not exist.', 404);
    }
}
