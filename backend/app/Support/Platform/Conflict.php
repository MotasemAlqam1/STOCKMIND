<?php

namespace App\Support\Platform;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class Conflict extends ConflictHttpException
{
    public function __construct(private readonly string $identifier, string $message)
    {
        parent::__construct($message);
    }

    public function render()
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->identifier], 409);
    }
}
