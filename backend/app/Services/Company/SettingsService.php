<?php

namespace App\Services\Company;

use App\Models\{Company, User};
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class SettingsService
{
    public function __construct(private readonly OperationalWrite $writes) {}

    public function show(User $actor): Company
    {
        $company = Company::query()->forTenant()->firstOrFail();
        Gate::forUser($actor)->authorize('view', $company);

        return $company;
    }

    public function update(Request $request, array $data): Company
    {
        return $this->writes->run($request, function (Company $company, User $actor) use ($data) {
            Gate::forUser($actor)->authorize('update', $company);
            $company->fill(Arr::only($data, ['name', 'email', 'phone', 'address']))->save();

            return $company;
        });
    }
}
