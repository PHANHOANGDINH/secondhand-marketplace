<?php

namespace App\Services;

use App\Enums\AuctionStatus;
use App\Models\Auction;
use App\Models\AuctionReminder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * "Nhắc tôi" một phiên đấu giá sắp mở.
 *
 * The person is reminded 15 minutes before the start and again when the auction opens, once each: a notification
 * and Passi's bubble. Sent whatever the per-visit limits and rests ("Nhắc tôi" was asked for); never for an
 * auction cancelled or ended in the meantime. The 15-minute notification shares its key with the "Theo dõi phiên"
 * one, so someone who does both gets it once.
 */
class AuctionReminderService
{
    public function __construct(private AuctionNotificationService $notifications, private AssistantNudgeService $nudges) {}

    /** Đặt nhắc cho một phiên chưa mở. */
    public function remind(User $user, Auction $auction): void
    {
        abort_unless($auction->status === AuctionStatus::SCHEDULED && $auction->starts_at->isFuture(), 409, 'Only auctions that have not opened yet can be reminded.');
        abort_if((int) $auction->seller_id === (int) $user->id, 409, 'You cannot be reminded of your own auction.');
        $at = $auction->starts_at->copy()->subMinutes((int) config('assistant.auction_reminder_minutes'));
        try {
            AuctionReminder::firstOrCreate(['user_id' => $user->id, 'auction_id' => $auction->id], ['remind_at' => $at->isPast() ? now() : $at]);
        } catch (UniqueConstraintViolationException) {
            // Asked twice at once.
        }
    }

    /** Hủy nhắc. */
    public function cancel(User $user, Auction $auction): void
    {
        AuctionReminder::where('user_id', $user->id)->where('auction_id', $auction->id)->delete();
    }

    /** Người xem đã đặt nhắc phiên này chưa. */
    public static function state(Auction $auction, ?User $user): array
    {
        return ['reminded' => $user !== null && AuctionReminder::where('user_id', $user->id)->where('auction_id', $auction->id)->exists()];
    }

    /**
     * Gửi các lời nhắc đến hạn: trước giờ mở, rồi lúc phiên mở.
     *
     * @return int how many reminders were sent
     */
    public function send(int $limit = 500): int
    {
        $now = now()->format('Y-m-d H:i:s.u');
        $sent = 0;
        $before = AuctionReminder::whereNull('sent_at')->where('remind_at', '<=', $now)
            ->whereHas('auction', fn ($q) => $q->where('status', AuctionStatus::SCHEDULED)->where('starts_at', '>', $now))
            ->orderBy('remind_at')->orderBy('id')->limit($limit)->pluck('id');
        foreach ($before as $id) {
            $sent += $this->deliver((int) $id, false) ? 1 : 0;
        }
        $opened = AuctionReminder::whereNull('opened_sent_at')->whereHas('auction', fn ($q) => $q->where('status', AuctionStatus::LIVE)->where('starts_at', '<=', $now))
            ->orderBy('id')->limit(max(0, $limit - $sent))->pluck('id');
        foreach ($opened as $id) {
            $sent += $this->deliver((int) $id, true) ? 1 : 0;
        }

        return $sent;
    }

    /** Một lời nhắc, đúng một lần (khóa dòng, kiểm tra lại trạng thái phiên). */
    private function deliver(int $id, bool $opened): bool
    {
        return DB::transaction(function () use ($id, $opened): bool {
            $row = AuctionReminder::whereKey($id)->lockForUpdate()->first();
            $auction = $row ? Auction::with('product:id,name')->find($row->auction_id) : null;
            if (! $row || ! $auction?->product || ($opened ? $row->opened_sent_at !== null || $auction->status !== AuctionStatus::LIVE
                : $row->sent_at !== null || $auction->status !== AuctionStatus::SCHEDULED)) {
                return false;
            }
            $row->forceFill($opened ? ['opened_sent_at' => now(), 'sent_at' => $row->sent_at ?? now()] : ['sent_at' => now()])->save();
            $at = $auction->starts_at->copy()->setTimezone(SellerReportRange::TIMEZONE)->format('H:i');
            $price = PlatformFeeService::money((string) $auction->start_price);
            if ($opened) {
                $this->notifications->persist($row->user_id, $auction, 'AUCTION_OPENED', 'reminder:'.$auction->id.':opened', 'Phiên "'.$auction->product->name.'" vừa mở, vào đặt giá nhé.', '/auctions/'.$auction->id);
            } else {
                $this->notifications->persist($row->user_id, $auction, 'AUCTION_STARTING', 'watch:'.$auction->id.':AUCTION_STARTING:'.$auction->starts_at->toISOString(),
                    'Phiên đấu giá "'.$auction->product->name.'" bắt đầu lúc '.$at.'. Giá khởi điểm '.$price.'.', '/auctions/'.$auction->id);
            }
            $this->nudges->reminder((int) $row->user_id, $auction, $opened);

            return true;
        });
    }
}
