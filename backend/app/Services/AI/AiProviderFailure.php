<?php

namespace App\Services\AI;

use RuntimeException;

class AiProviderFailure extends RuntimeException
{
    public function __construct(public readonly string $identifier, public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}
