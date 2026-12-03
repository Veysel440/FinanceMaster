<?php

namespace App\Http\Controllers\Api\Category;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\Category\CategoryResource;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function __construct(
        protected CategoryService $categoryService
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => CategoryResource::collection($this->categoryService->getUserCategories()),
        ]);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->createCategory($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Kategori başarıyla eklendi.',
            'data'    => new CategoryResource($category),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $category = $this->categoryService->getCategory($id);
        if (!$category) {
            return $this->notFound('Kategori bulunamadı.');
        }
        Gate::authorize('view', $category);

        return response()->json(['success' => true, 'data' => new CategoryResource($category)]);
    }

    public function update(UpdateCategoryRequest $request, int $id): JsonResponse
    {
        $category = $this->categoryService->getCategory($id);
        if (!$category) {
            return $this->notFound('Kategori bulunamadı.');
        }
        Gate::authorize('update', $category);

        $this->categoryService->updateCategory($category, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Kategori güncellendi.',
            'data'    => new CategoryResource($category),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $category = $this->categoryService->getCategory($id);
        if (!$category) {
            return $this->notFound('Kategori bulunamadı.');
        }
        Gate::authorize('delete', $category);

        if ($this->categoryService->hasTransactions($category)) {
            return response()->json([
                'success' => false,
                'message' => 'Bu kategoride işlemler var; önce işlemleri başka kategoriye taşı veya sil.',
            ], 409);
        }

        $this->categoryService->deleteCategory($category);

        return response()->json(['success' => true, 'message' => 'Kategori silindi.']);
    }
}
