<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogCategory\StoreCatalogCategoryRequest;
use App\Http\Requests\CatalogCategory\UpdateCatalogCategoryRequest;
use App\Models\CatalogCategory;
use App\Services\CatalogCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogCategoryController extends Controller
{
    public function __construct(
        private CatalogCategoryService $catalogCategoryService,
    ) {}

    public function index(): View
    {
        return view('catalog-categories.index');
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->catalogCategoryService->paginate(
            $request->string('search')->toString(),
            $request->string('status', 'all')->toString(),
            $request->integer('page', 1),
            $request->integer('per_page', 10),
        );

        $payload = $paginator->toArray();
        $payload['stats'] = $this->catalogCategoryService->stats();

        return response()->json($payload);
    }

    public function store(StoreCatalogCategoryRequest $request): JsonResponse
    {
        $category = $this->catalogCategoryService->create($request->validated());

        return response()->json(['data' => $category], 201);
    }

    public function update(UpdateCatalogCategoryRequest $request, CatalogCategory $catalogCategory): JsonResponse
    {
        $category = $this->catalogCategoryService->update($catalogCategory, $request->validated());

        return response()->json(['data' => $category]);
    }

    public function toggle(CatalogCategory $catalogCategory): JsonResponse
    {
        $category = $this->catalogCategoryService->toggleActive($catalogCategory);

        return response()->json(['data' => $category]);
    }

    public function destroy(CatalogCategory $catalogCategory): JsonResponse
    {
        $this->catalogCategoryService->delete($catalogCategory);

        return response()->json(['message' => 'Category deleted successfully.']);
    }
}
