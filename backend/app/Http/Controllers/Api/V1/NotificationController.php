<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\NotificationListRequest;
use App\Http\Resources\NotificationResource;
use App\Services\OrderNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** API thông báo. */
class NotificationController extends Controller
{
    /** Danh sách thông báo. */
    public function index(NotificationListRequest $request): AnonymousResourceCollection
    {
        $query = $request->user()->notifications();
        $filter = $request->validated('filter', 'all');
        if ($filter === 'unread') {
            $query->whereNull('read_at');
        }
        if ($filter === 'orders') {
            $query->whereIn('type', OrderNotificationService::TYPES);
        }
        if ($filter === 'auction') {
            $query->whereNotIn('type', OrderNotificationService::TYPES);
        }

        return NotificationResource::collection($query->orderByDesc('id')->paginate($request->integer('per_page', 20))->withQueryString())->additional(['unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    /** Số thông báo chưa đọc. */
    public function count(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread_count' => $request->user()->unreadNotifications()->count()]]);
    }

    /** Đánh dấu một thông báo đã đọc. */
    public function read(DomainRequest $request, string $notification): NotificationResource
    {
        $row = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $request->user()->notifications()->whereKey($row->id)->whereNull('read_at')->update(['read_at' => now()]);

        return new NotificationResource($row->refresh());
    }

    /** Đánh dấu tất cả đã đọc. */
    public function readAll(DomainRequest $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['data' => ['unread_count' => $request->user()->unreadNotifications()->count()]]);
    }
}
