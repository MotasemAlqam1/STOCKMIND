<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Services\AI\AiChatService;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use InvalidArgumentException;

class AiChatServiceTest extends TestCase
{
    public function test_ai_returns_an_answer(): void
    {
        config([
            'ai.provider' => 'ollama',
            'ai.ollama.base_url' => 'http://127.0.0.1:11434',
            'ai.ollama.model' => 'qwen3.5:4b',
        ]);

        Http::preventStrayRequests();

        Http::fake([
            'http://127.0.0.1:11434/api/chat' =>
                Http::response([
                    'message' => [
                        'content' => 'STOCKMIND AI is ready.',
                    ],
                    'done' => true,
                ], 200),
        ]);

        $service = app(AiChatService::class);

        $answer = $service->ask('Hello');

        $this->assertSame(
            'STOCKMIND AI is ready.',
            $answer
        );

        Http::assertSentCount(1);

        Http::assertSent(function ($request) {
            return $request->url()
                === 'http://127.0.0.1:11434/api/chat'
                && $request['model'] === 'qwen3.5:4b'
                && $request['stream'] === false
                && $request['messages'][1]['content'] === 'Hello';
        });
    }

    public function test_empty_question_is_rejected(): void
    {
        config(['ai.provider' => 'ollama']);

        Http::fake();

        $service = app(AiChatService::class);

        $this->expectException(
            InvalidArgumentException::class
        );

        try {
            $service->ask('   ');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_ai_handles_provider_errors(): void
    {
        config([
            'ai.provider' => 'ollama',
            'ai.ollama.base_url' => 'http://127.0.0.1:11434',
        ]);

        Http::preventStrayRequests();

        Http::fake([
            'http://127.0.0.1:11434/api/chat' =>
                Http::response([
                    'error' => 'Service unavailable',
                ], 503),
        ]);

        $service = app(AiChatService::class);

        $this->expectException(
            RuntimeException::class
        );

        $this->expectExceptionMessage(
            'Ollama request failed.'
        );

        $service->ask('Hello');
    }

    public function test_ai_handles_connection_failure(): void
    {
        config(['ai.provider' => 'ollama']);

        Http::fake([
            '*' => Http::failedConnection(),
        ]);

        $service = app(AiChatService::class);

        $this->expectException(
            RuntimeException::class
        );

        $this->expectExceptionMessage(
            'Unable to connect to Ollama.'
        );

        $service->ask('Hello');
    }
}