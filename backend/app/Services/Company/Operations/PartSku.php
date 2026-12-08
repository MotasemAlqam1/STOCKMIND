<?php

namespace App\Services\Company\Operations;

use Illuminate\Support\Str;

class PartSku
{
    public function generate(): string
    {
        return 'PART-'.strtoupper((string) Str::ulid());
    }
}
