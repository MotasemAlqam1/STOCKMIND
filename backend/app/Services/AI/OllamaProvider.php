<?php

namespace App\Services\AI;

use App\Contracts\AiProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OllamaProvider implements AiProviderInterface
{
    public function chat(array $messages, ?array $schema = null): string
    {
        $origin = rtrim((string) config('ai.ollama.base_url'), '/');
        $model = config('ai.ollama.model');
        if (!preg_match('~\Ahttp://(?:127\.0\.0\.1|localhost|\[::1\])(?::[0-9]{1,5})?\z~D', $origin)
            || !is_string($model) || !preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,79}\z/D', $model)
            || str_contains(strtolower($model), 'cloud')) {
            throw new AiProviderFailure('ai_unavailable', 503, 'Ollama request failed.');
        }

        try {
            $response = Http::baseUrl($origin)->acceptJson()->withOptions(['allow_redirects' => false, 'proxy' => ''])
                ->connectTimeout(max(1, min(2, (int) config('ai.ollama.connect_timeout'))))
                ->timeout(max(1, min(20, (int) config('ai.ollama.timeout'))))
                ->post('/api/chat', [
                    'model' => $model, 'messages' => $messages, 'stream' => false, 'think' => false,
                    'options' => [
                        'temperature' => $schema === null ? (float) config('ai.ollama.temperature') : 0,
                        'num_ctx' => 4096, 'num_predict' => 256,
                    ],
                    ...($schema === null ? [] : ['format' => $schema]),
                ]);
        } catch (ConnectionException $exception) {
            if ((int) $exception->getCode() === 28 || str_contains($exception->getMessage(), 'cURL error 28')) {
                throw new AiProviderFailure('ai_timeout', 504, 'Ollama request timed out.');
            }

            throw new AiProviderFailure('ai_unavailable', 503, 'Unable to connect to Ollama.');
        }

        if (!$response->successful()) {
            throw new AiProviderFailure('ai_unavailable', 503, 'Ollama request failed.');
        }
        $payload = strlen($response->body()) <= 32768 ? $response->json() : null;
        $answer = $payload['message']['content'] ?? null;
        if (!is_string($answer) || trim($answer) === '' || strlen($answer) > 4096
            || ($schema !== null && (($payload['done'] ?? null) !== true || !empty($payload['message']['tool_calls'])))) {
            throw new AiProviderFailure('ai_invalid_response', 502, 'Ollama returned an invalid response.');
        }

        return trim($answer);
    }
}
