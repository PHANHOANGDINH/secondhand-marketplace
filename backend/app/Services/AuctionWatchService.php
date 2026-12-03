<?php

namespace App\Services;

use App\Enums\AuctionStatus;
use App\Models\Auction;
use App\Models\AuctionWatcher;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Theo dõi phiên đấu giá và gửi lời nhắc.
 *
 * "Theo dõi phiên": followers get a reminder before the auction starts and before it ends.
 */
class AuctionWatchService
{
    public function __construct(private AuctionNotificationService $notifications) {}

    /** Bắt đầu theo dõi một phiên. */
    public function watch(User $user, Auction $auction): void
    {
        abort_unless(in_array($auction->status, [AuctionStatus::SCHEDULED, AuctionStatus::LIVE], true), 409, 'Only upcoming or live auctions can be followed.');
        abort_if((int) $auction->seller_id === (int) $user->id, 409, 'You cannot follow your own auction.');
        try {
            AuctionWatcher::firstOrCreate(['auction_id' => $auction->id, 'user_id' => $user->id]);
        } catch (UniqueConstraintViolationException) {
            // Followed in a parallel request.
        }
    }

    /** Bỏ theo dõi. */
    public function unwatch(User $user, Auction $auction): void
    {
        AuctionWatcher::where('auction_id', $auction->id)->where('user_id', $user->id)->delete();
    }

    /** Người xem có đang theo dõi không và tổng số người theo dõi. */
    public static function state(Auction $auction, ?User $user): array
    {
        return ['watching' => $user !== null && AuctionWatcher::where('auction_id', $auction->id)->where('user_id', $user->id)->exists(),
            'watchers_count' => AuctionWatcher::where('auction_id', $auction->id)->count()];
    }

    /**
     * Gửi lời nhắc trước khi phiên bắt đầu và trước khi kết thúc.
     *
     * Sends due reminders once per follower and auction phase. Returns how many were sent.
     */
    public function remind(int $limit = 500): int
    {
        $now = now();
        $sent = 0;
        $phases = [
            ['start_reminded_at', AuctionStatus::SCHEDULED, 'starts_at', (int) config('auctions.watch_start_reminder_minutes'), 'AUCTION_STARTING'],
            ['end_reminded_at', AuctionStatus::LIVE, 'ends_at', (int) config('auctions.watch_end_reminder_minutes'), 'AUCTION_ENDING'],
        ];
        foreach ($phases as [$column, $status, $moment, $minutes, $type]) {
            $rows = AuctionWatcher::whereNull($column)
                ->whereHas('auction', fn ($q) => $q->where('status', $status)->where($moment, '>', $now->format('Y-m-d H:i:s.u'))->where($moment, '<=', $now->copy()->addMinutes($minutes)->format('Y-m-d H:i:s.u')))
                ->with('auction.product:id,name')->orderBy('id')->limit($limit - $sent)->get();
            foreach ($rows as $row) {
                $auction = $row->auction;
                $at = $auction->{$moment}->timezone(config('app.timezone'))->format('H:i');
                $price = number_format((float) $auction->current_price, 0, ',', '.').' ₫';
                $message = $type === 'AUCTION_STARTING'
                    ? 'Phiên đấu giá "'.$auction->product->name.'" bắt đầu lúc '.$at.'. Giá khởi điểm '.$price.'.'
                    : 'Phiên đấu giá "'.$auction->product->name.'" sắp kết thúc lúc '.$at.'. Giá hiện tại '.$price.'.';
                $this->notifications->persist($row->user_id, $auction, $type, 'watch:'.$auction->id.':'.$type.':'.$auction->{$moment}->toISOString(), $message, '/auctions/'.$auction->id);
                $row->forceFill([$column => now()])->save();
                $sent++;
            }
            if ($sent >= $limit) {
                break;
            }
        }

        return $sent;
    }
}
