<?php

namespace App\Providers;

use App\Contracts\AiProviderInterface;
use App\Services\AI\OllamaProvider;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            AiProviderInterface::class,
            function ($app) {

                return match (config('ai.provider')) {

                    'ollama' => $app->make(
                        OllamaProvider::class
                    ),

                    default => throw new RuntimeException(
                        'Unsupported AI provider.'
                    ),

                };
            }
        );
    }

    public function boot(): void
    {
        //
    }
}