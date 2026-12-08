<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyMutation, CompanyQuery};
use App\Http\Resources\Company\CompanySettingsResource;
use App\Services\Company\SettingsService;

class SettingsController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function show(CompanyQuery $request): CompanySettingsResource
    {
        return new CompanySettingsResource($this->settings->show($request->user()));
    }

    public function update(CompanyMutation $request): CompanySettingsResource
    {
        return new CompanySettingsResource($this->settings->update($request, $request->validated()));
    }
}
