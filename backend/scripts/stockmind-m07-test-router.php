<?php

use App\Contracts\AiProviderInterface;
use App\Models\Payment;
use App\Services\AI\AiProviderFailure;
use App\Services\StripePaymentService;
use Illuminate\Http\Request;
use Stripe\Checkout\Session;

if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(404);

    return;
}

require __DIR__.'/stockmind-m07-test-support.php';

try {
    [$app, $proof] = milestone07Boot();
} catch (Throwable) {
    http_response_code(503);

    return;
}

if (($_SERVER['REQUEST_URI'] ?? '') === '/__stockmind_m07_fixture_verify' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($proof, JSON_THROW_ON_ERROR);

    return;
}

$app->instance(StripePaymentService::class, new class extends StripePaymentService {
    public function createCheckout(array $params, string $key): Session
    {
        $payment = Payment::query()->findOrFail((int) $params['client_reference_id']);
        if ($params['line_items'][0]['price_data']['unit_amount'] !== 125 || $params['line_items'][0]['price_data']['currency'] !== 'usd'
            || $params['mode'] !== 'payment' || $params['allowed_payment_method_types'] !== ['card']
            || $params['ui_mode'] !== 'hosted_page' || $params['adaptive_pricing']['enabled'] !== false
            || !preg_match('/\Astockmind-checkout-v1-[a-f0-9]{64}\z/', $key)) {
            throw new RuntimeException('Unexpected Checkout fixture payload.');
        }

        return Session::constructFrom(milestone07Session($payment, false));
    }

    public function retrieveCheckout(string $sessionId): Session
    {
        if (!preg_match('/\Acs_test_(Open|Paid)Fixture([1-9][0-9]*)\z/', $sessionId, $parts)) {
            throw new RuntimeException('Unknown Checkout fixture.');
        }

        return Session::constructFrom(milestone07Session(Payment::query()->findOrFail((int) $parts[2]), $parts[1] === 'Paid'));
    }
});

$app->instance(AiProviderInterface::class, new class implements AiProviderInterface {
    public function chat(array $messages, ?array $schema = null): string
    {
        $input = json_decode($messages[1]['content'], true, flags: JSON_THROW_ON_ERROR);
        if ($input['question'] === 'Simulate unavailable provider') {
            throw new AiProviderFailure('ai_unavailable', 503, 'Ollama request failed.');
        }

        return json_encode([
            'outcome' => 'answer', 'explanation_key' => $input['explanation_key'],
            'fact_ids' => [$input['question'] === 'Request unsupported facts' ? 'unsupported_fact' : 'on_hand'],
        ], JSON_THROW_ON_ERROR);
    }
});

$app->handleRequest(Request::capture());
