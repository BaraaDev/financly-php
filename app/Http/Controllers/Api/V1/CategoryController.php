<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Categories\CreateCategory;
use App\Enums\CategoryKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Category::class);

        $validated = $request->validate([
            'kind' => ['nullable', Rule::enum(CategoryKind::class)],
            'archived' => ['nullable', 'boolean'],
        ]);

        $categories = Category::query()
            ->with('parent')
            ->when($request->boolean('archived'), fn ($query) => $query->archived(), fn ($query) => $query->active())
            ->when(isset($validated['kind']), fn ($query) => $query->ofKind(CategoryKind::from($validated['kind'])))
            ->orderBy('kind')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return CategoryResource::collection($categories);
    }

    public function store(StoreCategoryRequest $request, Workspace $workspace, CreateCategory $createCategory): JsonResponse
    {
        return CategoryResource::make($createCategory->handle($workspace, $request->validated())->load('parent'))
            ->response()
            ->setStatusCode(201);
    }
}
