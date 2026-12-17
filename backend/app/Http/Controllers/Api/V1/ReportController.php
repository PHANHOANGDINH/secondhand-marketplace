<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain;
use App\Http\Resources\ReportResource;
use App\Models\Report;
use App\Services\ReportService;
use App\Services\ShopSanctionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** API báo cáo vi phạm (người dùng và quản trị viên). */
class ReportController extends Controller
{
    public function __construct(private ReportService $service) {}

    /** Gửi báo cáo. */
    public function store(Domain\StoreReportRequest $request): JsonResponse
    {
        $report = $this->service->create($request->user(), $request->safe()->except('images'), $request->file('images', []));
        $this->service->decorate(collect([$report]), false);

        return (new ReportResource($report))->response()->setStatusCode(201);
    }

    /** Danh sách báo cáo. */
    public function index(Domain\ReportListRequest $request): AnonymousResourceCollection
    {
        $admin = $request->is('api/v1/admin/reports');
        if ($admin) {
            Gate::authorize('viewAdmin', Report::class);
        }
        $query = Report::query();
        if ($admin) {
            $query->with(['reporter:id,name,deleted_at', 'handler:id,name,deleted_at']);
        } else {
            $query->where('reporter_user_id', $request->user()->id);
        }
        foreach (['status', 'target_type', 'reason'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->validated($field));
            }
        }
        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->validated('from').' 00:00:00');
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<', CarbonImmutable::parse($request->validated('to'))->addDay()->startOfDay());
        }
        $direction = $request->validated('sort', 'newest') === 'oldest' ? 'asc' : 'desc';
        $page = $query->orderBy('created_at', $direction)->orderBy('id', $direction)->paginate($request->integer('per_page', 20))->withQueryString();
        $this->service->decorate($page->getCollection(), $admin);

        return ReportResource::collection($page);
    }

    /** Chi tiết báo cáo. */
    public function show(Domain\DomainRequest $request, Report $report): ReportResource
    {
        $admin = $request->is('api/v1/admin/reports/*');
        if ($admin) {
            Gate::authorize('viewAdmin', Report::class);
            $report->load(['reporter:id,name,deleted_at', 'handler:id,name,deleted_at']);
        } else {
            abort_unless($report->reporter_user_id === $request->user()->id, 404);
            Gate::authorize('view', $report);
        }
        $this->service->decorate(collect([$report]), $admin);

        return new ReportResource($report);
    }

    /** Ảnh bằng chứng: người gửi hoặc quản trị viên. */
    public function evidence(Domain\DomainRequest $request, Report $report, int $index): StreamedResponse
    {
        $user = $request->user();
        abort_unless($report->reporter_user_id === $user->id || $user->role === UserRole::ADMIN, 404);
        $path = ($report->evidence ?? [])[$index] ?? null;
        abort_unless(is_string($path) && Storage::disk(ReportService::DISK)->exists($path), 404);

        return Storage::disk(ReportService::DISK)->response($path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Bối cảnh tố cáo gian hàng để quản trị viên quyết định. */
    public function context(Domain\DomainRequest $request, Report $report, ShopSanctionService $sanctions): JsonResponse
    {
        Gate::authorize('viewAdmin', Report::class);

        return response()->json(['data' => $sanctions->context($report)]);
    }

    /** Quyết định tố cáo gian hàng: bác hoặc chọn chế tài. */
    public function decide(Domain\DecideReportRequest $request, Report $report, ShopSanctionService $sanctions): ReportResource
    {
        $report = $sanctions->decide($request->user(), $report, $request->validated());

        return $this->show($request, $report);
    }

    /** Quản trị viên xử lý báo cáo. */
    public function updateStatus(Domain\ModerateReportRequest $request, Report $report): ReportResource
    {
        $report = $this->service->moderate($request->user(), $report, $request->validated());

        return $this->show($request, $report);
    }
}
