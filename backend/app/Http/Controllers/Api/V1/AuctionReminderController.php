<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Models\Auction;
use App\Services\AuctionReminderService;
use App\Services\AuctionService;

/** API "Nhắc tôi" cho phiên đấu giá sắp mở. */
class AuctionReminderController extends Controller
{
    /** Người xem đã đặt nhắc chưa (khách: chưa). */
    public function show(DomainRequest $request, string $auction, AuctionService $auctions): array
    {
        return ['data' => AuctionReminderService::state($auctions->publicQuery()->findOrFail($auction), $request->user('sanctum'))];
    }

    /** Đặt nhắc. */
    public function store(DomainRequest $request, string $auction, AuctionService $auctions, AuctionReminderService $reminders): array
    {
        $row = $auctions->publicQuery()->findOrFail($auction);
        $reminders->remind($request->user(), $row);

        return ['data' => AuctionReminderService::state($row, $request->user())];
    }

    /** Hủy nhắc. */
    public function destroy(DomainRequest $request, Auction $auction, AuctionReminderService $reminders): array
    {
        $reminders->cancel($request->user(), $auction);

        return ['data' => AuctionReminderService::state($auction, $request->user())];
    }
}
