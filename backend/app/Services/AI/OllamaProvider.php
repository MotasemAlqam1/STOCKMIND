<?php

namespace App\Services\AI;

use App\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

class OllamaProvider implements AiProviderInterface
{
    public function chat(array $messages): string
    {
        try {

            $response = Http::baseUrl(
                config('ai.ollama.base_url')
            )
                ->acceptJson()
                ->connectTimeout(
                    config('ai.ollama.connect_timeout')
                )
                ->timeout(
                    config('ai.ollama.timeout')
                )
                ->post('/api/chat', [

                    'model' => config(
                        'ai.ollama.model'
                    ),

                    'messages' => $messages,

                    'stream' => false,

                    'think' => false,

                    'options' => [
                        'temperature' => config(
                            'ai.ollama.temperature'
                        ),
                    ],

                ])
                ->throw();

            $answer = $response->json(
                'message.content'
            );

            if (!is_string($answer) || trim($answer) === '') {
                throw new RuntimeException(
                    'Ollama returned an empty response.'
                );
            }

            return trim($answer);

        } catch (ConnectionException $exception) {

            throw new RuntimeException(
                'Unable to connect to Ollama.',
                0,
                $exception
            );

        } catch (RequestException $exception) {

            throw new RuntimeException(
                'Ollama request failed.',
                0,
                $exception
            );

        }
    }
}