<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyMutation, CompanyQuery};
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Company\AccountWrite;

class ProfileController extends Controller
{
    public function show(CompanyQuery $request): UserResource
    {
        $actor = User::query()->forTenant()->findOrFail($request->user()->id);

        return new UserResource($actor->load('company'));
    }

    public function update(CompanyMutation $request, AccountWrite $writes): UserResource
    {
        $actor = $writes->run($request, function (User $actor) use ($request) {
            $actor->fill($request->validated())->save();

            return $actor->load('company');
        });

        return new UserResource($actor);
    }
}
