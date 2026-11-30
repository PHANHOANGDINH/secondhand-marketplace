<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Models\Auction;
use App\Services\AuctionService;
use App\Services\AuctionWatchService;

class AuctionWatchController extends Controller
{
    /** Follower count for everyone; whether the signed-in visitor follows. */
    public function show(DomainRequest $request, string $auction, AuctionService $auctions): array
    {
        $row = $auctions->publicQuery()->findOrFail($auction);

        return ['data' => AuctionWatchService::state($row, $request->user('sanctum'))];
    }

    public function store(DomainRequest $request, string $auction, AuctionService $auctions, AuctionWatchService $watch): array
    {
        $row = $auctions->publicQuery()->findOrFail($auction);
        $watch->watch($request->user(), $row);

        return ['data' => AuctionWatchService::state($row, $request->user())];
    }

    public function destroy(DomainRequest $request, Auction $auction, AuctionWatchService $watch): array
    {
        $watch->unwatch($request->user(), $auction);

        return ['data' => AuctionWatchService::state($auction, $request->user())];
    }
}
