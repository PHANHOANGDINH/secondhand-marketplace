<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\CategoryService;
use App\Services\CategorySuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** API quản trị danh mục. */
class AdminCategoryController extends Controller
{
    public function __construct(private CategoryService $service) {}

    /** Danh sách danh mục. */
    public function index(Domain\CategoryListRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Category::class);
        $query = Category::query();
        if ($request->exists('parent_id')) {
            $query->where('parent_id', $request->validated('parent_id'));
        }

        return CategoryResource::collection($query->orderBy('id')->paginate($request->integer('per_page', 20))->withQueryString());
    }

    /** Thêm danh mục. */
    public function store(Domain\StoreCategoryRequest $request): JsonResponse
    {
        Gate::authorize('create', Category::class);

        return (new CategoryResource($this->service->save($request->user(), null, $request->validated())))->response()->setStatusCode(201);
    }

    /** Sửa danh mục. */
    public function update(Domain\UpdateCategoryRequest $request, Category $category): CategoryResource
    {
        Gate::authorize('update', $category);

        return new CategoryResource($this->service->save($request->user(), $category, $request->validated()));
    }

    /** Xóa danh mục. */
    public function destroy(Domain\ReasonRequest $request, Category $category): Response
    {
        Gate::authorize('delete', $category);
        $this->service->delete($request->user(), $category, $request->validated('reason'));

        return response()->noContent();
    }

    /** Tên danh mục người bán đề xuất cho các món "Khác", gom theo tên. */
    public function suggestions(CategorySuggestionService $suggestions): JsonResponse
    {
        Gate::authorize('create', Category::class);

        return response()->json(['data' => $suggestions->pending()]);
    }

    /** Xếp các món "Khác" mang một tên đề xuất vào danh mục có sẵn hoặc danh mục mới tạo từ tên đó. */
    public function placeSuggestion(Domain\PlaceCategorySuggestionRequest $request, CategorySuggestionService $suggestions): JsonResponse
    {
        Gate::authorize('create', Category::class);
        $data = $request->validated();
        $result = $suggestions->place($request->user(), $data['key'], $data);

        return response()->json(['data' => ['category' => new CategoryResource($result['category']), 'moved' => $result['moved']]]);
    }
}
