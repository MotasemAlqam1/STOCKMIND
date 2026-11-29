<?php

namespace App\Services;

use Stripe\StripeClient;
use Stripe\Checkout\Session;
use RuntimeException;

class StripePaymentService
{
    private StripeClient $stripe;

    public function __construct()
    {
        $secret = config('services.stripe.secret');

        if (
            !is_string($secret) ||
            !str_starts_with($secret, 'sk_test_')
        ) {
            throw new RuntimeException(
                'A Stripe test secret key is required.'
            );
        }

        $this->stripe = new StripeClient($secret);
    }

    public function retrieveCheckout(
        string $sessionId
    ): Session {
        return $this->stripe
            ->checkout
            ->sessions
            ->retrieve($sessionId);
    }
}

