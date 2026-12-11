<?php

namespace App\Http\Controllers\Api;

use App\Services\{StripePaymentService, StripeWebhookService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\WebhookSignature;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use UnexpectedValueException;

class StripeWebhookController
{
    public function __invoke(Request $request, StripePaymentService $stripe, StripeWebhookService $webhooks): Response
    {
        $body = $request->getContent();
        if (strlen($body) > 256 * 1024) {
            return $this->error('stripe_payload_too_large', 413);
        }

        $secret = config('services.stripe.webhook_secret');
        if (!$stripe->sandboxConfigured() || !is_string($secret) || !preg_match('/\Awhsec_[A-Za-z0-9]+\z/', $secret)) {
            return $this->error('stripe_unavailable', 503);
        }

        try {
            WebhookSignature::verifyHeader($body, $request->header('Stripe-Signature', ''), $secret, 300);
            $payload = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (SignatureVerificationException) {
            return $this->error('stripe_signature_invalid', 400);
        } catch (JsonException) {
            return $this->error('stripe_event_invalid', 400);
        }

        if (!is_array($payload) || ($payload['object'] ?? null) !== 'event') {
            return $this->error('stripe_event_invalid', 400);
        }
        if (($payload['livemode'] ?? null) !== false
            || !is_string($payload['id'] ?? null) || !preg_match('/\Aevt_[A-Za-z0-9_]{1,200}\z/', $payload['id'])
            || !is_string($payload['type'] ?? null) || !preg_match('/\A[a-z][a-z0-9_.]{1,100}\z/', $payload['type'])
            || !is_int($payload['created'] ?? null) || $payload['created'] <= 0 || $payload['created'] > time() + 300
            || (isset($payload['account']) && $payload['account'] !== config('services.stripe.account_id'))
            || isset($payload['context'])) {
            return $this->error('stripe_event_invalid', 400);
        }

        try {
            $webhooks->handle(Event::constructFrom($payload));
        } catch (UnexpectedValueException) {
            return $this->error('stripe_event_invalid', 400);
        } catch (Throwable $error) {
            Log::warning('Stripe webhook processing will be retried.', ['exception_type' => $error::class]);

            return $this->error('stripe_unavailable', 503);
        }

        return response()->noContent(204, ['Cache-Control' => 'no-store']);
    }

    private function error(string $code, int $status): Response
    {
        return response()->json(['message' => 'Stripe webhook could not be accepted.', 'code' => $code], $status,
            ['Cache-Control' => 'no-store']);
    }
}
