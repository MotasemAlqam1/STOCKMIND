<?php

namespace App\Http\Resources\Company;

use App\Services\Company\Operations\PartImageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category_name' => $this->whenLoaded('category', fn ($category) => $category->name),
            'name' => $this->name,
            'name_ar' => $this->name_ar,
            'sku' => $this->sku,
            'oem_number' => $this->oem_number,
            'barcode' => $this->barcode,
            'manufacturer' => $this->manufacturer,
            'vehicle_make' => $this->vehicle_make,
            'vehicle_model' => $this->vehicle_model,
            'year_from' => $this->year_from,
            'year_to' => $this->year_to,
            'description' => $this->description,
            'image_url' => PartImageService::url($this->resource),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
