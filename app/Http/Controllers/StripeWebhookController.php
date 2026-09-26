<?php

declare(strict_types=1);

namespace CareOfID\Http\Controllers;

use CareOfID\Domain\Payment\StripeWebhookService;
use CareOfID\Http\Request;
use CareOfID\Http\Response;

final class StripeWebhookController
{
    public function __construct(private StripeWebhookService $service)
    {
    }

    public function __invoke(Request $request): Response
    {
        $signature = '';
        foreach ($request->headers as $name => $value) {
            if (strcasecmp((string) $name, 'Stripe-Signature') === 0 && is_string($value)) {
                $signature = $value;
                break;
            }
        }
        $result = $this->service->receive($request->rawBody, $signature);
        if (!$result['accepted']) {
            $status = str_contains($result['message'], 'not configured') ? 503 : 400;
            return Response::json(['received' => false], $status)->withHeader('Cache-Control', 'no-store');
        }
        return Response::json(['received' => true, 'duplicate' => $result['duplicate']])->withHeader('Cache-Control', 'no-store');
    }
}
