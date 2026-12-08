<?php

namespace App\Services\Platform;

use App\Services\PasswordChangeService;
use Illuminate\Http\Request;

class ProfileService
{
    public function __construct(private readonly PasswordChangeService $passwords) {}

    public function changePassword(Request $request, array $data): void
    {
        $this->passwords->change($request, $data, platform: true);
    }
}
