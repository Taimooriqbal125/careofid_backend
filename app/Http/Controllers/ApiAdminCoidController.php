<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Admin\SuperadminCoidRepository;
use CareOfID\Domain\Admin\AdminLoginService;
use CareOfID\Domain\Admin\SuperadminCoidService;
use CareOfID\Domain\Admin\AdminDestinationService;
use CareOfID\Domain\Provider\ProviderRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;
use CareOfID\Infrastructure\Storage\ProfileImageStorage;

final class ApiAdminCoidController
{
    public function __construct(private ApiTokenService $tokens, private SuperadminCoidRepository $coids, private ProfileImageStorage $images, private AdminLoginService $login, private ProviderRepository $providers, private SuperadminCoidService $service, private AdminDestinationService $destinationService) {}

    public function index(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $result = $this->coids->search((string) ($request->query['q'] ?? ''), (string) ($request->query['status'] ?? 'all'), (string) ($request->query['type'] ?? 'all'), (string) ($request->query['visibility'] ?? 'all'), max(1, (int) ($request->query['page'] ?? 1)), min(100, max(10, (int) ($request->query['perPage'] ?? 25))));
        return Response::apiSuccess(['coids' => array_map($this->publicCoid(...), $result['results']), 'pagination' => ['page' => (int) $result['page'], 'perPage' => (int) $result['per_page'], 'total' => (int) $result['total']]]);
    }

    public function show(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $coid = $id ? $this->coids->find($id) : null;
        return $coid === null ? Response::apiError('not_found', 'COID not found.', 404) : Response::apiSuccess(['coid' => $this->publicCoid($coid)]);
    }

    public function history(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        if ($id === null || $this->coids->find($id) === null) return Response::apiError('not_found', 'COID not found.', 404);
        $events = array_map(static function (array $event): array {
            $detail = json_decode((string) $event['detail'], true);
            return ['action' => (string) $event['action'], 'administratorEmail' => $event['administrator_email'], 'createdAt' => $event['created_at'], 'reason' => is_array($detail) ? (string) ($detail['reason'] ?? '') : ''];
        }, $this->coids->history($id, 100));
        return Response::apiSuccess(['coidId' => $id, 'history' => $events]);
    }

    public function image(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return Response::apiError('not_found', 'Profile image not found.', 404);
        $id = $this->id($request);
        $coid = $id ? $this->coids->find($id) : null;
        $name = is_array($coid) && is_string($coid['profile_image_path']) ? $coid['profile_image_path'] : null;
        $path = $name === null ? null : $this->images->path($name);
        if ($path === null) return Response::apiError('not_found', 'Profile image not found.', 404);
        $contents = file_get_contents($path);
        if ($contents === false) return Response::apiError('not_found', 'Profile image not found.', 404);
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
        return new Response($contents, 200, ['Content-Type' => $mime, 'Content-Length' => (string) strlen($contents), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function update(Request $request): Response
    {
        $admin = $this->writer($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $current = $id ? $this->coids->find($id) : null;
        if ($current === null) return Response::apiError('not_found', 'COID not found.', 404);
        $body = $request->jsonBody();
        if (!$this->confirmed($admin, $body)) return $this->passwordError();
        $result = $this->service->update(
            (int) $admin['id'], $id,
            (string) ($body['coid'] ?? $current['coid']),
            (string) ($body['firstName'] ?? $current['first_name']),
            (string) ($body['lastName'] ?? $current['last_name'] ?? ''),
            (string) ($body['status'] ?? $current['status']),
            $this->boolField($body, 'isMasked', (bool) $current['is_masked']),
            $this->boolField($body, 'isClaimable', (bool) $current['is_claimable']),
            null,
            (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent,
            (string) ($body['phone'] ?? $current['phone_e164'] ?? ''),
            $this->boolField($body, 'isPhonePublic', (bool) $current['is_phone_public']),
            $this->boolField($body, 'isProfileImagePublic', (bool) $current['is_profile_image_public']),
            false, null, array_key_exists('email', $body) ? (string) $body['email'] : null
        );
        return $result->successful ? $this->updatedCoid($id, $result->message) : $this->serviceError($result->message);
    }

    public function listDestinations(Request $request): Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $result = $id === null ? null : $this->destinationService->read($id);
        return $result === null ? Response::apiError('not_found', 'COID not found.', 404) : Response::apiSuccess($result);
    }

    public function editDestinations(Request $request): Response
    {
        $admin=$this->writer($request);if($admin instanceof Response)return $admin;
        $id=$this->id($request);if($id===null)return Response::apiError('not_found','COID not found.',404);
        $body=$request->jsonBody();if(!$this->confirmed($admin,$body))return $this->passwordError();
        if(!is_int($body['version']??null)||$body['version']<0||!is_string($body['providerRulesVersion']??null)||preg_match('/^[a-f0-9]{64}$/D',$body['providerRulesVersion'])!==1||!is_array($body['edits']??null)||!array_is_list($body['edits'])||!is_string($body['reason']??null))return Response::apiError('validation_error','Provide version, providerRulesVersion, edits, and reason.',422);
        try{$result=$this->destinationService->edit((int)$admin['id'],$id,$body['version'],$body['providerRulesVersion'],$body['edits'],$body['reason'],$request->correlationId,$request->clientIp,$request->userAgent);}
        catch(\InvalidArgumentException $e){return Response::apiError('validation_error',$e->getMessage(),422);}
        if(($result['error']??null)==='conflict')return Response::apiError('destination_conflict','Destinations or provider rules changed. Reload and review before saving.',409);
        if(($result['error']??null)==='not_found')return Response::apiError('not_found','COID not found.',404);
        if(($result['error']??null)==='forbidden')return Response::apiError('forbidden','Administrator access is required to change COIDs.',403);
        return Response::apiSuccess($result);
    }

    public function destinations(Request $request): Response
    {
        $admin = $this->writer($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $current = $id ? $this->coids->find($id) : null;
        if ($current === null) return Response::apiError('not_found', 'COID not found.', 404);
        $body = $request->jsonBody();
        if (!$this->confirmed($admin, $body)) return $this->passwordError();
        $items = $body['items'] ?? null;
        if (!is_array($items) || !array_is_list($items)) return Response::apiError('validation_error', 'The items field must be an array.', 422);
        $handles = [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['providerId']) || !is_string($item['value'] ?? null)) return Response::apiError('validation_error', 'Each destination needs a providerId and string value.', 422);
            $providerId = filter_var($item['providerId'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($providerId === false) return Response::apiError('validation_error', 'Each providerId must be a positive integer.', 422);
            $handles[(int) $providerId] = $item['value'];
        }
        $result = $this->service->update((int) $admin['id'], $id, (string) $current['coid'], (string) $current['first_name'], (string) ($current['last_name'] ?? ''), (string) $current['status'], (bool) $current['is_masked'], (bool) $current['is_claimable'], $handles, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent, (string) ($current['phone_e164'] ?? ''), (bool) $current['is_phone_public'], (bool) $current['is_profile_image_public']);
        return $result->successful ? $this->updatedCoid($id, $result->message) : $this->serviceError($result->message);
    }

    public function uploadImage(Request $request): Response
    {
        $admin = $this->writer($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $current = $id ? $this->coids->find($id) : null;
        if ($current === null) return Response::apiError('not_found', 'COID not found.', 404);
        if (!$this->login->confirm((int) $admin['id'], (string) ($request->form['currentPassword'] ?? ''))) return $this->passwordError();
        $result = $this->service->update((int) $admin['id'], $id, (string) $current['coid'], (string) $current['first_name'], (string) ($current['last_name'] ?? ''), (string) $current['status'], (bool) $current['is_masked'], (bool) $current['is_claimable'], null, (string) ($request->form['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent, (string) ($current['phone_e164'] ?? ''), (bool) $current['is_phone_public'], (bool) $current['is_profile_image_public'], false, is_array($request->files['image'] ?? null) ? $request->files['image'] : null);
        return $result->successful ? $this->updatedCoid($id, $result->message) : $this->serviceError($result->message);
    }

    public function deleteImage(Request $request): Response
    {
        $admin = $this->writer($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        $current = $id ? $this->coids->find($id) : null;
        if ($current === null) return Response::apiError('not_found', 'COID not found.', 404);
        $body = $request->jsonBody();
        if (!$this->confirmed($admin, $body)) return $this->passwordError();
        $result = $this->service->update((int) $admin['id'], $id, (string) $current['coid'], (string) $current['first_name'], (string) ($current['last_name'] ?? ''), (string) $current['status'], (bool) $current['is_masked'], (bool) $current['is_claimable'], null, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent, (string) ($current['phone_e164'] ?? ''), (bool) $current['is_phone_public'], false, true);
        return $result->successful ? $this->updatedCoid($id, $result->message) : $this->serviceError($result->message);
    }

    public function deactivate(Request $request): Response
    {
        $admin = $this->writer($request);
        if ($admin instanceof Response) return $admin;
        $id = $this->id($request);
        if ($id === null || $this->coids->find($id) === null) return Response::apiError('not_found', 'COID not found.', 404);
        $body = $request->jsonBody();
        if (!$this->confirmed($admin, $body)) return $this->passwordError();
        $result = $this->service->deactivate((int) $admin['id'], $id, (string) ($body['reason'] ?? ''), $request->correlationId, $request->clientIp, $request->userAgent);
        return $result->successful ? Response::apiSuccess(['message' => $result->message]) : $this->serviceError($result->message);
    }

    private function writer(Request $request): array|Response
    {
        $admin = $this->admin($request);
        if ($admin instanceof Response) return $admin;
        return in_array($admin['role'], ['admin', 'superadmin'], true) ? $admin : Response::apiError('forbidden', 'Administrator access is required to change COIDs.', 403);
    }

    private function confirmed(array $admin, array $body): bool
    {
        return $this->login->confirm((int) $admin['id'], (string) ($body['currentPassword'] ?? ''));
    }

    private function boolField(array $body, string $name, bool $fallback): bool
    {
        if (!array_key_exists($name, $body)) return $fallback;
        return filter_var($body[$name], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false;
    }

    private function updatedCoid(int $id, string $message): Response
    {
        return Response::apiSuccess(['coid' => $this->publicCoid($this->coids->find($id) ?? []), 'message' => $message]);
    }

    private function serviceError(string $message): Response
    {
        $missing = str_contains($message, 'not found') || str_contains($message, 'unavailable');
        return Response::apiError($missing ? 'not_found' : 'validation_error', $message, $missing ? 404 : 422);
    }

    private function passwordError(): Response
    {
        return Response::apiError('current_password_required', 'The current administrator password is incorrect.', 403);
    }

    private function admin(Request $request): array|Response
    {
        $authorization = trim($request->header('Authorization') ?? '');
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', $authorization, $matches) !== 1) return Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401);
        $admin = $this->tokens->authenticateAdmin(strtolower($matches[1]));
        return $admin === null ? Response::apiError('unauthorized', 'A valid administrator bearer access token is required.', 401) : $admin;
    }

    private function id(Request $request): ?int
    {
        $id = filter_var($request->routeParams['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    private function publicCoid(array $coid): array
    {
        return ['id' => (int) ($coid['id'] ?? 0), 'coid' => (string) ($coid['coid'] ?? ''), 'firstName' => (string) ($coid['first_name'] ?? ''), 'lastName' => $coid['last_name'] ?? null, 'email' => $coid['email_normalized'] ?? null, 'accountType' => $coid['account_type'] ?? null, 'lifecycleState' => $coid['lifecycle_state'] ?? null, 'status' => (string) ($coid['status'] ?? ''), 'isMasked' => (bool) ($coid['is_masked'] ?? false), 'isClaimable' => (bool) ($coid['is_claimable'] ?? false), 'phone' => $coid['phone_e164'] ?? null, 'isPhonePublic' => (bool) ($coid['is_phone_public'] ?? false), 'hasProfileImage' => is_string($coid['profile_image_path'] ?? null), 'isProfileImagePublic' => (bool) ($coid['is_profile_image_public'] ?? false), 'activeDestinationCount' => (int) ($coid['active_destination_count'] ?? 0), 'destinationLimitOverride' => isset($coid['destination_limit_override']) ? (int) $coid['destination_limit_override'] : null, 'createdAt' => $coid['created_at'] ?? null, 'emailVerifiedAt' => $coid['email_verified_at'] ?? null];
    }
}
