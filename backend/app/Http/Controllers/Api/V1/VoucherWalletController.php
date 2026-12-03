<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\VoucherOptionsRequest;
use App\Http\Resources\WalletVoucherResource;
use App\Models\UserVoucher;
use App\Models\Voucher;
use App\Services\ShopService;
use App\Services\VoucherService;
use App\Services\VoucherWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** API kho voucher của người mua. */
class VoucherWalletController extends Controller
{
    /** Các voucher trong kho. */
    public function index(DomainRequest $request, VoucherWalletService $wallet): AnonymousResourceCollection
    {
        return WalletVoucherResource::collection($wallet->wallet($request->user()));
    }

    /** Lưu voucher. */
    public function save(DomainRequest $request, Voucher $voucher, VoucherWalletService $wallet): JsonResponse
    {
        $entry = $wallet->save($request->user(), $voucher);

        return (new WalletVoucherResource($entry->load('voucher.shop')->setAttribute('state', 'USABLE')))->response()->setStatusCode($entry->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Voucher có thể chọn khi đặt hàng.
     *
     * Vouchers to pick at checkout for the chosen cart lines (or the whole cart).
     */
    public function options(VoucherOptionsRequest $request, VoucherService $pricing): array
    {
        return ['data' => $pricing->options($request->user(), $request->input('cart_item_ids', []))];
    }

    /**
     * Voucher công khai của gian hàng.
     *
     * Public vouchers of a public shop, for its page ("Lưu" puts one in the wallet); guests see them too.
     */
    public function shopVouchers(DomainRequest $request, string $slug, ShopService $shops): array
    {
        $shop = $shops->publicQuery()->where('slug', $slug)->firstOrFail();
        $user = $request->user('sanctum');
        $saved = $user ? UserVoucher::where('user_id', $user->id)->pluck('voucher_id') : collect();

        return ['data' => $shop->activeVouchers()->orderBy('id')->limit(20)->get()->map(fn (Voucher $voucher): array => [
            'id' => (string) $voucher->id, 'code' => $voucher->code, 'type' => $voucher->type, 'value' => $voucher->value,
            'min_order' => $voucher->min_order, 'max_discount' => $voucher->max_discount, 'ends_at' => $voucher->ends_at->toISOString(),
            'saved' => $saved->contains($voucher->id),
        ])->all()];
    }
}
