<?php

namespace App\Http\Controllers\Api\Company;

use App\Models\Subscription;
use App\Services\Company\SubscriptionCheckoutService;
use App\Services\StripePaymentService;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;

class SubscriptionCheckoutController
{
    public function show(Subscription $subscription, SubscriptionCheckoutService $checkout): JsonResponse
    {
        return response()->json(['data' => $checkout->status($subscription)], 200, ['Cache-Control' => 'no-store']);
    }

    public function store(Request $request, Subscription $subscription, SubscriptionCheckoutService $checkout, StripePaymentService $stripe): JsonResponse
    {
        $body = trim($request->getContent());
        if ($request->all() !== [] || ($body !== '' && !($request->isJson() && preg_match('/\A\{\s*\}\z/', $body)))) {
            throw ValidationException::withMessages(['checkout' => ['Send an empty Checkout request.']]);
        }

        try {
            $origin = $stripe->checkoutOrigin();
            if ($origin !== null) {
                $result = $checkout->start($request, $subscription, $origin);

                return response()->json(['data' => $result['data']], $result['status'], ['Cache-Control' => 'no-store']);
            }
        } catch (ApiErrorException) {
            // The reserved attempt remains durable. Never log raw provider exceptions.
        }

        return response()->json(['message' => 'Stripe Checkout is unavailable.', 'code' => 'stripe_unavailable'], 503,
            ['Cache-Control' => 'no-store']);
    }
}
