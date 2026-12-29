<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Account\AccountDeletionService;
use CareOfID\Domain\Account\AuthenticatedPasswordChangeService;
use CareOfID\Domain\Account\EmailChangeService;
use CareOfID\Domain\Account\ProfileUpdateService;
use CareOfID\Domain\Account\UserProfileRepository;
use CareOfID\Domain\Identity\CoidRepository;
use CareOfID\Domain\Identity\PublicProfileRepository;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Domain\Provider\ProviderDestination;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use CareOfID\Infrastructure\Storage\ProfileImageStorage;
use PDO;

final class ApiAccountController
{
    public function __construct(
        private PDO $database,
        private ApiTokenService $tokens,
        private UserProfileRepository $profiles,
        private ProfileUpdateService $profileUpdates,
        private ProfileImageStorage $images,
        private AuthenticatedPasswordChangeService $passwordChanges,
        private EmailChangeService $emailChanges,
        private AccountDeletionService $accountDeletion,
        private CoidRepository $coids,
        private PublicProfileRepository $publicProfiles,
        private ProviderRepository $providers,
        private ProviderDestination $destinations,
        private string $appUrl
    ) {
    }

    public function profile(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }

        $profile = $this->profiles->find((int) $user['id']);
        if ($profile === null) {
            return Response::apiError('profile_not_found', 'The active profile could not be found.', 404);
        }
        $email = $this->database->prepare('SELECT email_normalized FROM users WHERE id = :id');
        $email->execute(['id' => $user['id']]);

        $coid = $this->coids->findByUser((int) $user['id']);
        $path = $coid === null ? null : '/' . rawurlencode($coid['coid']);
        $visible = $coid !== null && $this->publicProfiles->findVisible($coid['coid_lc']) !== null;
        $links = [];
        if ($coid !== null) {
            foreach ($this->providers->administrativeHandles((int) $coid['id']) as $link) {
                try {
                    $url = $this->destinations->build($link['url_template'], $link['handle_value']);
                } catch (\InvalidArgumentException) {
                    $url = null;
                }
                $links[] = [
                    'provider' => $link['slug'],
                    'displayName' => $link['display_name'],
                    'value' => $link['handle_value'],
                    'url' => $url,
                    'status' => $link['handle_status'],
                    'providerStatus' => $link['provider_status'],
                    'forwardPath' => $visible && $link['handle_status'] === 'active' && $link['provider_status'] === 'active' && $url !== null ? $path . '/' . rawurlencode($link['slug']) : null,
                ];
            }
        }
        $hasImage = is_string($profile['profile_image_path']) && $profile['profile_image_path'] !== '';
        $imagePath = $hasImage ? '/api/v1/me/profile/image' : null;
        $imageVersion = $hasImage ? substr(hash('sha256', (string) $profile['profile_image_path']), 0, 16) : null;
        $imageUrl = $imagePath === null ? null : rtrim($this->appUrl, '/') . $imagePath . '?v=' . $imageVersion;
        $profileUrl = $visible && $path !== null ? rtrim($this->appUrl, '/') . $path : null;
        $qrCodePath = $visible && $path !== null ? $path . '/qr-code.svg' : null;
        $qrCodeDownloadPath = $qrCodePath === null ? null : $qrCodePath . '?download=1';

        return Response::apiSuccess(['profile' => [
            'id' => (int) $profile['id'],
            'email' => (string) $email->fetchColumn(),
            'firstName' => (string) $profile['first_name'],
            'lastName' => $profile['last_name'],
            'name' => trim((string) $profile['first_name'] . ' ' . (string) ($profile['last_name'] ?? '')),
            'phone' => $profile['phone_e164'],
            'isPhonePublic' => (bool) $profile['is_phone_public'],
            'hasProfileImage' => $hasImage,
            'isProfileImagePublic' => (bool) $profile['is_profile_image_public'],
            'profileImagePath' => $imagePath,
            'profileImageUrl' => $imageUrl,
            'profileImageVersion' => $imageVersion,
            'profileImageRequiresAuthorization' => $hasImage,
            'coid' => $coid === null ? null : (string) $coid['coid'],
            'coidStatus' => $coid === null ? null : (string) $coid['status'],
            'isCoidMasked' => $coid === null ? null : (bool) $coid['is_masked'],
            'profilePath' => $visible ? $path : null,
            'profileUrl' => $profileUrl,
            'links' => $links,
            'qrCodePath' => $qrCodePath,
            'qrCodeUrl' => $qrCodePath === null ? null : rtrim($this->appUrl, '/') . $qrCodePath,
            'qrCodeDownloadPath' => $qrCodeDownloadPath,
            'qrCodeDownloadUrl' => $qrCodeDownloadPath === null ? null : rtrim($this->appUrl, '/') . $qrCodeDownloadPath,
        ]]);
    }

    public function updateProfile(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $body = $request->jsonBody();
        $current = $this->profiles->find((int) $user['id']);
        if ($current === null) {
            return Response::apiError('profile_not_found', 'The active profile could not be found.', 404);
        }
        $result = $this->profileUpdates->update(
            (int) $user['id'],
            $this->stringAnyOrDefault($body, ['firstName', 'first_name'], (string) $current['first_name']),
            $this->stringAnyOrDefault($body, ['lastName', 'last_name'], (string) ($current['last_name'] ?? '')),
            $this->stringAnyOrDefault($body, ['phone', 'phoneNumber', 'phoneNo', 'phone_e164'], (string) ($current['phone_e164'] ?? '')),
            $this->booleanAnyOrDefault($body, ['isPhonePublic', 'phonePublic', 'is_phone_public'], (bool) $current['is_phone_public']),
            $this->booleanAnyOrDefault($body, ['isProfileImagePublic', 'imagePublic', 'is_profile_image_public'], (bool) $current['is_profile_image_public']),
            $this->booleanAny($body, ['removeImage', 'remove_image']),
            is_array($request->files['profileImage'] ?? null) ? $request->files['profileImage'] : null,
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );

        if (!$result->successful) {
            return Response::apiError('profile_update_failed', $result->message, 422);
        }

        return Response::apiSuccess(['message' => $result->message]);
    }

    public function profileImage(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }

        $profile = $this->profiles->find((int) $user['id']);
        $name = is_array($profile) && is_string($profile['profile_image_path']) ? $profile['profile_image_path'] : '';
        $path = $name === '' ? null : $this->images->path($name);
        if ($path === null) {
            return Response::apiError('profile_image_not_found', 'No profile image is available.', 404);
        }

        $body = file_get_contents($path);
        if ($body === false) {
            return Response::apiError('profile_image_unavailable', 'The profile image could not be read.', 404);
        }
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
        return new Response($body, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($body),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadProfileImage(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $profile = $this->profiles->find((int) $user['id']);
        if ($profile === null) {
            return Response::apiError('profile_not_found', 'The active profile could not be found.', 404);
        }

        $result = $this->profileUpdates->update(
            (int) $user['id'],
            (string) $profile['first_name'],
            (string) ($profile['last_name'] ?? ''),
            (string) ($profile['phone_e164'] ?? ''),
            (bool) $profile['is_phone_public'],
            (bool) $profile['is_profile_image_public'],
            false,
            is_array($request->files['profileImage'] ?? null) ? $request->files['profileImage'] : null,
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->successful) {
            return Response::apiError('profile_image_upload_failed', $result->message, 422);
        }

        return Response::apiSuccess(['message' => $result->message]);
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $body = $request->jsonBody();
        $newPassword = $this->string($body, 'newPassword');
        $result = $this->passwordChanges->changeUser(
            (int) $user['id'],
            $this->string($body, 'currentPassword'),
            $newPassword,
            $this->string($body, 'newPasswordConfirmation') ?: $newPassword,
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->successful) {
            return Response::apiError('password_change_failed', $result->message, 422);
        }

        return Response::apiSuccess(['message' => $result->message, 'reauthenticationRequired' => true]);
    }

    public function emailChangeState(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $state = $this->emailChanges->state((int) $user['id']);
        return Response::apiSuccess(['request' => $state === null ? null : [
            'id' => (int) $state['id'],
            'oldEmail' => (string) $state['old_email_normalized'],
            'newEmail' => (string) $state['new_email_normalized'],
            'status' => (string) $state['status'],
            'createdAt' => (string) $state['created_at'],
        ]]);
    }

    public function startEmailChange(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $body = $request->jsonBody();
        $result = $this->emailChanges->start(
            (int) $user['id'],
            $this->string($body, 'newEmail'),
            $this->string($body, 'currentPassword'),
            $this->string($body, 'reason'),
            $request->clientKey(),
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->successful) {
            return Response::apiError('email_change_rejected', $result->message, 422);
        }

        return Response::apiSuccess(['message' => $result->message, 'nextStep' => 'verify_current_email'], 202);
    }

    public function verifyEmailChange(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $before = $this->emailChanges->state((int) $user['id']);
        $body = $request->jsonBody();
        $result = $this->emailChanges->verify(
            (int) $user['id'],
            $this->string($body, 'code'),
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->successful) {
            return Response::apiError('email_change_verification_failed', $result->message, 422);
        }

        $completed = is_array($before) && $before['status'] === 'pending_new';
        return Response::apiSuccess([
            'message' => $result->message,
            'status' => $completed ? 'completed' : 'pending_new',
            'reauthenticationRequired' => $completed,
        ]);
    }

    public function resendEmailChangeCode(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $result = $this->emailChanges->resend((int) $user['id'], $request->clientKey(), $request->clientIp, $request->userAgent);
        if (!$result->successful) {
            return Response::apiError('email_change_resend_failed', $result->message, 422);
        }

        return Response::apiSuccess(['message' => $result->message], 202);
    }

    public function deleteAccount(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) {
            return $this->unauthorized();
        }
        $body = $request->jsonBody();
        $result = $this->accountDeletion->delete(
            (int) $user['id'],
            $this->string($body, 'currentPassword'),
            $this->string($body, 'confirmation'),
            $request->correlationId,
            $request->clientIp,
            $request->userAgent
        );
        if (!$result->successful) {
            return Response::apiError('account_deletion_rejected', $result->message, 422);
        }

        return Response::apiSuccess(['message' => $result->message]);
    }

    /** @return array<string, mixed>|null */
    private function user(Request $request): ?array
    {
        $authorization = $request->header('Authorization') ?? '';
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', trim($authorization), $matches) !== 1) {
            return null;
        }
        return $this->tokens->authenticateUser(strtolower($matches[1]));
    }

    private function unauthorized(): Response
    {
        return Response::apiError('unauthorized', 'A valid bearer access token is required.', 401);
    }

    /** @param array<string, mixed> $body */
    private function string(array $body, string $key): string
    {
        return is_string($body[$key] ?? null) ? $body[$key] : '';
    }

    /** @param array<string, mixed> $body */
    private function boolean(array $body, string $key): bool
    {
        return ($body[$key] ?? false) === true || ($body[$key] ?? null) === 1 || ($body[$key] ?? null) === 'true';
    }

    /** @param array<string, mixed> $body @param list<string> $keys */
    private function stringAny(array $body, array $keys): string
    {
        foreach ($keys as $key) {
            if (is_string($body[$key] ?? null)) return $body[$key];
        }
        return '';
    }

    /** @param array<string, mixed> $body @param list<string> $keys */
    private function stringAnyOrDefault(array $body, array $keys, string $default): string
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $body)) return is_string($body[$key]) ? $body[$key] : '';
        }
        return $default;
    }

    /** @param array<string, mixed> $body @param list<string> $keys */
    private function booleanAny(array $body, array $keys): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $body)) return $this->boolean($body, $key);
        }
        return false;
    }

    /** @param array<string, mixed> $body @param list<string> $keys */
    private function booleanAnyOrDefault(array $body, array $keys, bool $default): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $body)) return $this->boolean($body, $key);
        }
        return $default;
    }
}
