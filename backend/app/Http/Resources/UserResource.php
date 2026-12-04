<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $company = $this->resource->company;
        return [
            'id'=>$this->id, 'name'=>$this->name, 'email'=>$this->email,
            'phone'=>$this->phone, 'avatar'=>$this->avatar,
            'role'=>$this->role->value, 'company_id'=>$this->company_id,
            'is_active'=>$this->is_active, 'must_change_password'=>$this->must_change_password,
            'email_verified_at'=>$this->email_verified_at?->toISOString(),
            'company'=>$company ? ['id'=>$company->id,'name'=>$company->name,'status'=>$company->status->value,'currency'=>$company->currency] : null,
        ];
    }
}
