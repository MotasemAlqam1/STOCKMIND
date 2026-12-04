<?php

namespace App\Services\Platform;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class SessionRevocation
{
    public function revoke(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)->delete();
        }
    }
}
