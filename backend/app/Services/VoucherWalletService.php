<?php

namespace App\Services;

use App\Enums\ShopStatus;
use App\Models\User;
use App\Models\UserVoucher;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Kho voucher của người mua.
 *
 * The buyer's voucher wallet: public vouchers saved from shop pages and vouchers earned by missions.
 */
class VoucherWalletService
{
    /**
     * Lưu voucher vào kho.
     *
     * Saves a public voucher that is running now. Saving twice is harmless.
     */
    public function save(User $buyer, Voucher $voucher): UserVoucher
    {
        abort_unless($voucher->visibility === Voucher::PUBLIC, 404);
        abort_unless($voucher->status === Voucher::ACTIVE && $voucher->ends_at->isFuture(), 409, 'This voucher is no longer available.');
        abort_if($voucher->usage_limit !== null && $voucher->used_count >= $voucher->usage_limit, 409, 'This voucher has been used up.');
        if ($voucher->scope === Voucher::SHOP) {
            $shop = $voucher->shop;
            abort_unless($shop && ! $shop->trashed() && $shop->status === ShopStatus::ACTIVE, 409, 'The shop is not active.');
            abort_if((int) $shop->owner_id === (int) $buyer->id, 409, 'You cannot save a voucher of your own shop.');
        }
        try {
            return UserVoucher::firstOrCreate(['user_id' => $buyer->id, 'voucher_id' => $voucher->id], ['source' => UserVoucher::SAVED]);
        } catch (UniqueConstraintViolationException) {
            return UserVoucher::where('user_id', $buyer->id)->where('voucher_id', $voucher->id)->firstOrFail();
        }
    }

    /**
     * Các voucher trong kho kèm tình trạng hiện tại.
     *
     * Wallet entries with what each voucher can do now: USABLE, SCHEDULED, USED or EXPIRED.
     */
    public function wallet(User $buyer): Collection
    {
        $rows = UserVoucher::where('user_id', $buyer->id)->with('voucher.shop')->latest('id')->limit(200)->get();
        $used = VoucherRedemption::where('user_id', $buyer->id)->whereIn('voucher_id', $rows->pluck('voucher_id'))->whereNull('released_at')
            ->selectRaw('voucher_id, COUNT(*) AS total')->groupBy('voucher_id')->pluck('total', 'voucher_id');

        return $rows->each(function (UserVoucher $row) use ($used): void {
            $voucher = $row->voucher;
            $row->setAttribute('state', match (true) {
                $voucher->per_user_limit !== null && (int) ($used[$voucher->id] ?? 0) >= $voucher->per_user_limit => 'USED',
                $voucher->status !== Voucher::ACTIVE || $voucher->ends_at->isPast() => 'EXPIRED',
                $voucher->usage_limit !== null && $voucher->used_count >= $voucher->usage_limit => 'EXPIRED',
                $voucher->starts_at->isFuture() => 'SCHEDULED',
                default => 'USABLE',
            });
        });
    }
}
