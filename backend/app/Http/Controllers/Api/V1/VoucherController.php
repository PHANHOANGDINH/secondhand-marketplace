<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\CheckoutPreviewRequest;
use App\Http\Requests\Domain\VoucherListRequest;
use App\Http\Requests\Domain\VoucherRequest;
use App\Http\Resources\VoucherResource;
use App\Models\Shop;
use App\Models\Voucher;
use App\Services\VoucherManagementService;
use App\Services\VoucherService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** API mã giảm giá (người bán và quản trị viên). */
class VoucherController extends Controller
{
    public function __construct(private VoucherManagementService $vouchers) {}

    /**
     * Xem trước giá sau khi áp mã.
     *
     * POST /checkout/preview: prices the cart with the given codes. Writes nothing.
     */
    public function preview(CheckoutPreviewRequest $request, VoucherService $pricing): JsonResponse
    {
        return response()->json(['data' => $pricing->preview($request->user(), $request->input('cart_item_ids', []), $request->input('platform_voucher'), $request->input('shop_vouchers', []))]);
    }

    // ---- Seller: vouchers of the signed-in user's own shop only.

    /** Gian hàng của người đang đăng nhập. */
    private function shop(Request $request): Shop
    {
        $shop = $request->user()->shop()->firstOrFail();
        Gate::authorize('view', $shop);

        return $shop;
    }

    /**
     * Voucher thuộc gian hàng của người đang đăng nhập.
     *
     * A voucher id from another shop (or a platform voucher) is simply not found here.
     */
    private function own(Request $request, string $voucher): Voucher
    {
        $row = Voucher::where('scope', Voucher::SHOP)->where('shop_id', $this->shop($request)->id)->findOrFail($voucher);
        Gate::authorize('update', $row);

        return $row;
    }

    /** Voucher của gian hàng. */
    public function sellerIndex(VoucherListRequest $request): AnonymousResourceCollection
    {
        $query = $this->vouchers->query()->where('scope', Voucher::SHOP)->where('shop_id', $this->shop($request)->id);
        $summary = $this->summary($query);
        $query->when($request->filled('status'), fn ($rows) => $rows->where('status', $request->input('status')));

        return VoucherResource::collection($query->paginate($request->integer('per_page', 20))->withQueryString())->additional(['summary' => $summary]);
    }

    /**
     * Số liệu cho đầu trang: tổng số mã, số mã đang áp dụng, tổng lượt đã dùng (của mọi trang, trước lọc trạng thái).
     *
     * Figures for the top of the screen over every page, in one query. "Active" matches the resource's ACTIVE state.
     *
     * @return array{total: int, active: int, used: int}
     */
    private function summary(Builder $query): array
    {
        $now = now();
        $row = (clone $query)->setEagerLoads([])->reorder()->toBase()->select([])->selectRaw(
            'COUNT(*) AS total, COALESCE(SUM(used_count), 0) AS used, COALESCE(SUM(CASE WHEN status = ? AND starts_at <= ? AND ends_at >= ? AND (usage_limit IS NULL OR used_count < usage_limit) THEN 1 ELSE 0 END), 0) AS active',
            [Voucher::ACTIVE, $now, $now],
        )->first();

        return ['total' => (int) $row->total, 'active' => (int) $row->active, 'used' => (int) $row->used];
    }

    /** Tạo voucher của gian hàng. */
    public function sellerStore(VoucherRequest $request): JsonResponse
    {
        $shop = $this->shop($request);
        Gate::authorize('update', $shop);

        return (new VoucherResource($this->vouchers->create($request->user(), $shop, $request->validated())))->response()->setStatusCode(201);
    }

    /** Sửa voucher của gian hàng. */
    public function sellerUpdate(VoucherRequest $request, string $voucher): VoucherResource
    {
        return new VoucherResource($this->vouchers->update($request->user(), $this->own($request, $voucher), $request->validated()));
    }

    /** Ngừng voucher của gian hàng. */
    public function sellerDestroy(Request $request, string $voucher): VoucherResource
    {
        return new VoucherResource($this->vouchers->deactivate($request->user(), $this->own($request, $voucher)));
    }

    // ---- Admin: sees every voucher, manages platform vouchers.

    /** Danh sách voucher cho quản trị viên. */
    public function adminIndex(VoucherListRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAdmin', Voucher::class);
        $query = $this->vouchers->query()
            ->when($request->filled('scope'), fn ($rows) => $rows->where('scope', $request->input('scope')));
        $summary = $this->summary($query);
        $query->when($request->filled('status'), fn ($rows) => $rows->where('status', $request->input('status')));

        return VoucherResource::collection($query->paginate($request->integer('per_page', 20))->withQueryString())->additional(['summary' => $summary]);
    }

    /** Tạo voucher của sàn. */
    public function adminStore(VoucherRequest $request): JsonResponse
    {
        Gate::authorize('createPlatform', Voucher::class);

        return (new VoucherResource($this->vouchers->create($request->user(), null, $request->validated())))->response()->setStatusCode(201);
    }

    /** Sửa voucher của sàn. */
    public function adminUpdate(VoucherRequest $request, string $voucher): VoucherResource
    {
        $row = Voucher::where('scope', Voucher::PLATFORM)->findOrFail($voucher);
        Gate::authorize('update', $row);

        return new VoucherResource($this->vouchers->update($request->user(), $row, $request->validated()));
    }

    /** Ngừng voucher của sàn. */
    public function adminDestroy(Request $request, string $voucher): VoucherResource
    {
        $row = Voucher::where('scope', Voucher::PLATFORM)->findOrFail($voucher);
        Gate::authorize('delete', $row);

        return new VoucherResource($this->vouchers->deactivate($request->user(), $row));
    }
}
