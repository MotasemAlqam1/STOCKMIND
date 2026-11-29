<?php

return [

    'provider' => env('AI_PROVIDER', 'ollama'),

    'ollama' => [

        'base_url' => env(
            'OLLAMA_BASE_URL',
            'http://127.0.0.1:11434'
        ),

        'model' => env(
            'OLLAMA_MODEL',
            'qwen3.5:4b'
        ),

        'timeout' => (int) env(
            'OLLAMA_TIMEOUT',
            120
        ),

        'connect_timeout' => (int) env(
            'OLLAMA_CONNECT_TIMEOUT',
            5
        ),

        'temperature' => (float) env(
            'OLLAMA_TEMPERATURE',
            0.2
        ),

    ],

];