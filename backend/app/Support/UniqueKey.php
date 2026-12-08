<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;

class UniqueKey
{
    public static function matches(UniqueConstraintViolationException $error, string $index, string $columns): bool
    {
        $detail = $error->errorInfo[2] ?? '';

        return str_ends_with($detail, "'{$index}'") || str_ends_with($detail, ".{$index}'")
            || $detail === 'UNIQUE constraint failed: '.$columns;
    }
}
