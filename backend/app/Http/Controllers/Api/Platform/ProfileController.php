<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformMutation;
use App\Http\Resources\UserResource;
use App\Services\Platform\ProfileService;
use Illuminate\Http\{Request, Response};

class ProfileController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user()->load('company'));
    }

    public function update(PlatformMutation $request): UserResource
    {
        $user = $request->user();
        $user->fill($request->validated())->save();

        return new UserResource($user->load('company'));
    }

    public function password(PlatformMutation $request, ProfileService $profiles): Response
    {
        $profiles->changePassword($request, $request->validated());

        return response()->noContent();
    }
}
