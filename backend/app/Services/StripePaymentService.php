<?php

namespace App\Services;

use Stripe\ApiRequestor;
use Stripe\Checkout\Session;
use Stripe\Exception\AuthenticationException;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;

class StripePaymentService
{
    public function sandboxConfigured(): bool
    {
        $secret = config('services.stripe.secret');

        return is_string($secret) && preg_match('/\Ask_test_[A-Za-z0-9]+\z/', $secret)
            && preg_match('/\Aacct_[A-Za-z0-9]+\z/', (string) config('services.stripe.account_id'));
    }

    public function checkoutOrigin(): ?string
    {
        $origin = rtrim((string) config('services.stripe.checkout_origin'), '/');
        $parts = parse_url($origin);
        $host = $parts['host'] ?? '';
        $scheme = $parts['scheme'] ?? '';
        if (!config('services.stripe.checkout_enabled') || !$this->sandboxConfigured()
            || !filter_var($origin, FILTER_VALIDATE_URL)
            || array_diff(array_keys($parts ?: []), ['scheme', 'host', 'port'])
            || ($scheme !== 'https' && !($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true)))) {
            return null;
        }

        return $origin;
    }

    public function createCheckout(array $params, string $key): Session
    {
        if ($this->checkoutOrigin() === null) {
            throw new AuthenticationException('Stripe sandbox Checkout is unavailable.');
        }
        $sessions = $this->client()->checkout->sessions;
        $session = $sessions->create($params, ['idempotency_key' => $key]);
        if (!is_string($session->id) || !preg_match('/\Acs_test_[A-Za-z0-9]+\z/', $session->id)) {
            throw new AuthenticationException('Stripe returned an unexpected Checkout Session.');
        }

        // A create replay may return a cached body after the Session has changed state.
        return $sessions->retrieve($session->id, ['expand' => ['payment_intent']]);
    }

    public function retrieveCheckout(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->retrieve($sessionId, ['expand' => ['payment_intent']]);
    }

    private function client(): StripeClient
    {
        if (!$this->sandboxConfigured()) {
            throw new AuthenticationException('Stripe sandbox is unavailable.');
        }

        $transport = CurlClient::instance();
        $transport->setConnectTimeout(2);
        $transport->setTimeout(8);
        ApiRequestor::setHttpClient($transport);

        $client = new StripeClient([
            'api_key' => config('services.stripe.secret'),
            'stripe_version' => '2026-11-18.endive',
            'max_network_retries' => 0,
        ]);
        if ($client->accounts->retrieve()->id !== config('services.stripe.account_id')) {
            throw new AuthenticationException('Stripe sandbox account could not be verified.');
        }

        return $client;
    }
}

