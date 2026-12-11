<?php

namespace App\Contracts;

interface AiProviderInterface
{
    public function chat(array $messages, ?array $schema = null): string;
}
