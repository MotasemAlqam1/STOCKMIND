<?php

namespace App\Http\Controllers\Api\Company;

use App\Http\Controllers\Controller;
use App\Http\Requests\Company\{CompanyQuery, WarehouseCatalogMutation};
use App\Http\Resources\Company\CategoryResource;
use App\Models\Category;
use App\Services\Company\Operations\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    public function index(CompanyQuery $request): AnonymousResourceCollection
    {
        return CategoryResource::collection($this->categories->paginate($request->user(), $request->validated()));
    }

    public function store(WarehouseCatalogMutation $request): JsonResponse
    {
        $record = $this->categories->create($request, $request->validated());

        return (new CategoryResource($record))->response()->setStatusCode(201);
    }

    public function show(CompanyQuery $request, Category $category): CategoryResource
    {
        return new CategoryResource($this->categories->get($request->user(), $category));
    }

    public function update(WarehouseCatalogMutation $request, Category $category): CategoryResource
    {
        return new CategoryResource($this->categories->update($request, $category, $request->validated()));
    }

    public function activate(WarehouseCatalogMutation $request, Category $category): CategoryResource
    {
        return new CategoryResource($this->categories->setActive($request, $category, true));
    }

    public function deactivate(WarehouseCatalogMutation $request, Category $category): CategoryResource
    {
        return new CategoryResource($this->categories->setActive($request, $category, false));
    }
}
