<?php

namespace App\Services\AI;

use App\Contracts\AiProviderInterface;
use InvalidArgumentException;

class AiChatService
{
    public function __construct(
        private readonly AiProviderInterface $provider
    ) {
    }

    public function ask(string $question): string
    {
        $question = trim($question);

        if ($question === '') {
            throw new InvalidArgumentException(
                'Question cannot be empty.'
            );
        }

        return $this->provider->chat([

            [
                'role' => 'system',

                'content' =>
                    'You are STOCKMIND, an assistant for '
                    . 'auto parts warehouse management. '
                    . 'Answer in the user\'s language. '
                    . 'Be concise and accurate. '
                    . 'Do not invent inventory data. '
                    . 'If information is unavailable, say so.',
            ],

            [
                'role' => 'user',
                'content' => $question,
            ],

        ]);
    }
}