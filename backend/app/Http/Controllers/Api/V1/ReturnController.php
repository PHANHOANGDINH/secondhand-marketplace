<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\ReturnActionRequest;
use App\Http\Requests\Domain\ReturnListRequest;
use App\Http\Requests\Domain\StoreReturnRequest;
use App\Http\Resources\ReturnRequestResource;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use App\Models\Shop;
use App\Services\ReturnService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** API trả hàng. */
class ReturnController extends Controller
{
    private const RELATIONS = ['orderItem', 'shopOrder.order', 'shopOrder.shop'];

    /** Người mua gửi yêu cầu trả hàng. */
    public function store(StoreReturnRequest $request, OrderItem $orderItem, ReturnService $service): JsonResponse
    {
        $return = $service->request($request->user(), $orderItem, $request->safe()->except('images'), $request->file('images', []));

        return (new ReturnRequestResource($return->load(self::RELATIONS), 'buyer'))->response()->setStatusCode(201);
    }

    /** Thao tác của người mua. */
    public function buyerAction(ReturnActionRequest $request, ReturnRequest $returnRequest, ReturnService $service): ReturnRequestResource
    {
        return $this->act($request, $returnRequest, $service, 'buyer');
    }

    /** Yêu cầu trả hàng của gian hàng. */
    public function sellerIndex(ReturnListRequest $request): array
    {
        $shops = Shop::withTrashed()->where('owner_id', $request->user()->id)->select('id');

        return $this->page($request, ReturnRequest::whereIn('shop_id', $shops), 'seller');
    }

    /** Thao tác của người bán. */
    public function sellerAction(ReturnActionRequest $request, ReturnRequest $returnRequest, ReturnService $service): ReturnRequestResource
    {
        return $this->act($request, $returnRequest, $service, 'seller');
    }

    /** Yêu cầu trả hàng của toàn sàn. */
    public function adminIndex(ReturnListRequest $request): array
    {
        return $this->page($request, ReturnRequest::query(), 'admin');
    }

    /** Thao tác của quản trị viên. */
    public function adminAction(ReturnActionRequest $request, ReturnRequest $returnRequest, ReturnService $service): ReturnRequestResource
    {
        return $this->act($request, $returnRequest, $service, 'admin');
    }

    /**
     * Xem ảnh bằng chứng.
     *
     * The buyer's photos, only for the buyer, the shop owner and administrators (stored privately).
     */
    public function evidence(DomainRequest $request, ReturnRequest $returnRequest, int $index): StreamedResponse
    {
        abort_unless(ReturnService::visibleTo($request->user(), $returnRequest), 404);
        $path = ($returnRequest->evidence ?? [])[$index] ?? null;
        abort_unless(is_string($path) && Storage::disk(ReturnService::DISK)->exists($path), 404);

        return Storage::disk(ReturnService::DISK)->response($path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Phần chung của ba loại thao tác trả hàng. */
    private function act(ReturnActionRequest $request, ReturnRequest $returnRequest, ReturnService $service, string $role): ReturnRequestResource
    {
        $data = $request->validated();
        $return = $service->act($request->user(), $returnRequest, $role, $data['action'], $data);

        return new ReturnRequestResource($return->load(self::RELATIONS), $role);
    }

    /** Phần chung của danh sách trả hàng có phân trang. */
    private function page(ReturnListRequest $request, Builder $query, string $role): array
    {
        if ($request->filled('status')) {
            $query->where('status', ReturnStatus::from($request->input('status')));
        }
        $page = $query->with(self::RELATIONS)->latest('id')->paginate($request->integer('per_page', 20))->withQueryString();

        return ['data' => ReturnRequestResource::forRole($page->items(), $role), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]];
    }
}
