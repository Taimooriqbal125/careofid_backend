<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Payment\CheckoutService;
use CareOfID\Domain\Payment\PaymentSheetService;
use CareOfID\Domain\Payment\PaymentStatusRepository;
use CareOfID\Http\Request;
use CareOfID\Http\Response;
use CareOfID\Infrastructure\Security\ApiTokenService;

final class ApiSubscriptionController
{
    public function __construct(
        private ApiTokenService $tokens,
        private PaymentStatusRepository $subscriptions,
        private CheckoutService $checkout,
        private ?PaymentSheetService $paymentSheet
    ) {
    }

    public function mine(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $subscription = $this->subscriptions->forUser((int) $user['id']);
        if ($subscription === null) {
            return Response::apiSuccess(['subscription' => null]);
        }

        return Response::apiSuccess(['subscription' => [
            'id' => (int) $subscription['id'],
            'plan' => (string) $subscription['plan'],
            'status' => (string) $subscription['status'],
            'cancelAtPeriodEnd' => (bool) $subscription['cancel_at_period_end'],
            'effectiveAt' => $subscription['effective_at'],
            'expiresAt' => $subscription['expires_at'],
            'graceEndsAt' => $subscription['grace_ends_at'],
            'refundStatus' => $subscription['refund_status'],
            'refundRequestedAt' => $subscription['refund_requested_at'],
        ]]);
    }

    public function checkout(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        $result = $this->checkout->start((int) $user['id']);
        if (!$result['successful'] || !is_string($result['url'])) {
            return Response::apiError('checkout_unavailable', $result['message'], 409);
        }
        return Response::apiSuccess(['checkoutUrl' => $result['url'], 'offer' => $result['offer']], 201);
    }

    public function paymentSheet(Request $request): Response
    {
        $user = $this->user($request);
        if ($user === null) return $this->unauthorized();
        try {
            $body = $request->jsonBody();
        } catch (\InvalidArgumentException $exception) {
            return Response::apiError('validation_error', $exception->getMessage(), 422);
        }
        $input = $body['billingAddress'] ?? null;
        if (!is_array($input)) {
            return Response::apiError('validation_error', 'A billingAddress object is required.', 422);
        }
        $address = [
            'line1' => trim((string) ($input['line1'] ?? '')),
            'line2' => trim((string) ($input['line2'] ?? '')),
            'city' => trim((string) ($input['city'] ?? '')),
            'state' => trim((string) ($input['state'] ?? '')),
            'postal_code' => trim((string) ($input['postalCode'] ?? '')),
            'country' => strtoupper(trim((string) ($input['country'] ?? ''))),
        ];
        if ($address['line1'] === '' || $address['city'] === '' || $address['postal_code'] === '' || preg_match('/^[A-Z]{2}$/', $address['country']) !== 1) {
            return Response::apiError('validation_error', 'billingAddress requires line1, city, postalCode, and a two-letter country code.', 422);
        }
        if ($address['line2'] === '') unset($address['line2']);
        if ($address['state'] === '') unset($address['state']);
        if ($this->paymentSheet === null) {
            return Response::apiError('payment_sheet_unavailable', 'Mobile payments are not configured for this environment.', 503);
        }
        $result = $this->paymentSheet->create((int) $user['id'], $address);
        if (!$result['successful']) {
            return Response::apiError('payment_sheet_unavailable', $result['message'], 409);
        }
        return Response::apiSuccess(['paymentSheet' => $result['paymentSheet'], 'message' => $result['message']], 201);
    }

    /** @return array<string, mixed>|null */
    private function user(Request $request): ?array
    {
        $authorization = $request->header('Authorization') ?? '';
        if (preg_match('/^Bearer\s+([a-f0-9]{64})$/iD', trim($authorization), $matches) !== 1) return null;
        return $this->tokens->authenticateUser(strtolower($matches[1]));
    }

    private function unauthorized(): Response
    {
        return Response::apiError('unauthorized', 'A valid bearer access token is required.', 401);
    }
}
