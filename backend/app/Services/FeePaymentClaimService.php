<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\FeePaymentClaim;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Người bán báo đã chuyển khoản phí sàn, quản trị viên xác nhận hoặc từ chối.
 *
 * The seller pays the platform fee by bank transfer to the platform's QR code and reports it here (amount, the bank
 * transaction code, optionally a photo of the receipt). Administrators are told; one of them checks the bank
 * account and confirms it (recorded as a fee payment: CommissionService::recordPayment, which also reopens a shop
 * suspended for the fee) or rejects it with a reason. One open claim per shop.
 */
class FeePaymentClaimService
{
    public const DISK = 'local';

    public function __construct(private CommissionService $commission, private AuditService $audit, private AdminNotificationService $admins) {}

    /** Người bán gửi báo chuyển khoản (có thể kèm ảnh biên lai). */
    public function submit(User $seller, array $data, ?UploadedFile $receipt): FeePaymentClaim
    {
        $path = $receipt ? $this->storeReceipt($receipt) : null;
        try {
            return DB::transaction(function () use ($seller, $data, $path): FeePaymentClaim {
                $shop = Shop::where('owner_id', $seller->id)->lockForUpdate()->first();
                abort_unless($shop !== null, 404);
                $fee = CommissionService::position($shop->id)['fee'];
                $amount = bcadd($data['amount'], '0', 2);
                abort_unless(bccomp($fee, '0', 2) > 0 && bccomp($amount, $fee, 2) <= 0, 409, 'The amount is more than the platform fee owed.');
                abort_if(FeePaymentClaim::where('shop_id', $shop->id)->where('status', FeePaymentClaim::PENDING)->exists(), 409, 'A fee payment is already waiting for confirmation.');
                $claim = FeePaymentClaim::create(['shop_id' => $shop->id, 'submitted_by' => $seller->id, 'amount' => $amount, 'reference' => trim($data['reference']),
                    'note' => isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null, 'receipt_path' => $path, 'status' => FeePaymentClaim::PENDING]);
                $this->audit->record($seller, 'fee_payment_claims', $claim->id, 'fee_claim.submitted', null, FeePaymentClaim::PENDING, $claim->reference.' '.$amount);
                $this->admins->feeClaim($claim, $shop, PlatformFeeService::money($amount));

                return $claim;
            }, 3);
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::disk(self::DISK)->delete($path);
            }
            throw $exception;
        }
    }

    /**
     * Quản trị viên xác nhận hoặc từ chối.
     *
     * `$data`: action CONFIRM|REJECT, expected_status, reason (required to reject).
     */
    public function decide(User $admin, FeePaymentClaim $claim, array $data): FeePaymentClaim
    {
        return DB::transaction(function () use ($admin, $claim, $data): FeePaymentClaim {
            // The shop first, as when a payment is recorded directly.
            $shop = Shop::withTrashed()->whereKey($claim->shop_id)->lockForUpdate()->firstOrFail();
            $locked = FeePaymentClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === $data['expected_status'] && $locked->status === FeePaymentClaim::PENDING, 409, 'The fee payment has already been decided.');
            $reason = isset($data['reason']) && trim($data['reason']) !== '' ? trim($data['reason']) : null;
            $review = ['reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_reason' => $reason];
            if ($data['action'] === 'CONFIRM') {
                $entry = $this->commission->recordPayment($admin, $shop, ['direction' => 'FROM_SHOP', 'amount' => (string) $locked->amount, 'reference' => $locked->reference,
                    'note' => 'Người bán báo chuyển khoản #'.$locked->id.($reason ? ': '.$reason : '')]);
                $locked->forceFill(['status' => FeePaymentClaim::CONFIRMED, 'ledger_entry_id' => $entry->id, ...$review])->save();
            } else {
                $locked->forceFill(['status' => FeePaymentClaim::REJECTED, ...$review])->save();
                $this->notifyRejected($shop, $locked);
            }
            $this->audit->record($admin, 'fee_payment_claims', $locked->id, 'fee_claim.'.strtolower($locked->status), FeePaymentClaim::PENDING, $locked->status, $reason);

            return $locked;
        }, 3);
    }

    /** Lưu ảnh biên lai ở nơi riêng tư. */
    private function storeReceipt(UploadedFile $receipt): string
    {
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$receipt->getMimeType()] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages(['receipt' => ['Use a JPG, PNG or WebP photo.']]);
        }

        return Storage::disk(self::DISK)->putFileAs('fee-receipts', $receipt, Str::uuid().'.'.$extension);
    }

    /** Báo người bán khoản chuyển chưa được xác nhận. */
    private function notifyRejected(Shop $shop, FeePaymentClaim $claim): void
    {
        $owner = User::find($shop->owner_id);
        if (! $owner) {
            return;
        }
        $message = 'Sàn chưa xác nhận được khoản chuyển '.PlatformFeeService::money((string) $claim->amount).' (mã '.$claim->reference.'): '.$claim->review_reason;
        $row = $owner->notifications()->firstOrCreate(['dedup_key' => hash('sha256', 'fee-claim-rejected|'.$claim->id)], ['id' => (string) Str::uuid(), 'type' => 'FEE_CLAIM_REJECTED', 'data' => ['type' => 'FEE_CLAIM_REJECTED', 'message' => $message, 'target_route' => '/seller/finance']]);
        if ($row->wasRecentlyCreated) {
            $payload = (new NotificationResource($row))->resolve();
            DB::afterCommit(fn () => event(new NotificationCreated($owner->id, $payload)));
        }
    }
}
