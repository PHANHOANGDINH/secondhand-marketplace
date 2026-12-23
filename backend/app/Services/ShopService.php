<?php

namespace App\Services;

use App\Enums\ShopSanctionType;
use App\Enums\ShopStatus;
use App\Enums\UserStatus;
use App\Models\Shop;
use App\Models\ShopSanction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** Gian hàng: tạo, sửa, đổi logo, duyệt và khóa. */
class ShopService
{
    public function __construct(private SlugGenerator $slugs, private AuditService $audit, private SquarePicture $pictures) {}

    /** Các gian hàng đang hoạt động, hiển thị công khai. */
    public function publicQuery(): Builder
    {
        // A shop hidden by a sanction ("Tạm ẩn gian hàng") is not public until it ends (ShopSanctionService).
        return Shop::where('status', ShopStatus::ACTIVE)->whereNull('sanction_hidden_at')->whereHas('owner', fn (Builder $q) => $q->where('status', UserStatus::ACTIVE));
    }

    /** Mở gian hàng (mỗi người một gian hàng). */
    public function create(User $user, array $data): Shop
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return DB::transaction(function () use ($user, $data): Shop {
                    $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    Gate::forUser($owner)->authorize('create', Shop::class);
                    abort_if(Shop::withTrashed()->where('owner_id', $owner->id)->exists(), 409, 'You already have a shop.');
                    $shop = $owner->shop()->create([...$data, 'slug' => $this->slugs->generate(Shop::withTrashed(), $data['name'], 180), 'status' => ShopStatus::ACTIVE]);
                    // Shops open at once; admins suspend a shop when reports show it misbehaves.
                    $this->audit->record($owner, 'shops', $shop->id, 'shop.created', null, ShopStatus::ACTIVE->value, null);

                    return $shop;
                }, 3);
            } catch (UniqueConstraintViolationException) {
                // Retry in a new transaction after a competing slug allocation.
            }
        }
        abort(409, 'Shop creation conflicted. Please retry.');
    }

    /** Sửa thông tin gian hàng. */
    public function update(User $user, Shop $shop, array $data): Shop
    {
        return DB::transaction(function () use ($user, $shop, $data): Shop {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked = Shop::whereKey($shop->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('update', $locked);
            $locked->fill($data);
            $changed = array_keys($locked->getDirty());
            if ($changed) {
                $locked->save();
                // Editing shop details does not trigger re-moderation; the audit names the fields, not their text.
                $this->audit->record($owner, 'shops', $locked->id, 'shop.updated', $locked->status->value, $locked->status->value, 'fields: '.implode(', ', $changed));
            }

            return $locked;
        }, 3);
    }

    /** Thay logo. */
    public function replaceLogo(User $user, Shop $shop, UploadedFile $file): Shop
    {
        $path = $this->pictures->store($file, 'shop-logos/'.$shop->id);
        try {
            [$locked, $previous] = $this->swapLogo($user, $shop, $path);
        } catch (Throwable $exception) {
            $this->pictures->discard($path);
            throw $exception;
        }
        $this->pictures->discard($previous);

        return $locked;
    }

    /** Gỡ logo. */
    public function removeLogo(User $user, Shop $shop): Shop
    {
        [$locked, $previous] = $this->swapLogo($user, $shop, null);
        $this->pictures->discard($previous);

        return $locked;
    }

    /**
     * Đổi đường dẫn logo trong DB và trả về đường dẫn cũ.
     *
     * @return array{0: Shop, 1: ?string} the saved shop and the path it no longer uses
     */
    private function swapLogo(User $user, Shop $shop, ?string $path): array
    {
        return DB::transaction(function () use ($user, $shop, $path): array {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked = Shop::whereKey($shop->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('update', $locked);
            $previous = $locked->logo_path;
            if ($previous !== $path) {
                $locked->forceFill(['logo_path' => $path])->save();
                $this->audit->record($owner, 'shops', $locked->id, 'shop.updated', $locked->status->value, $locked->status->value, 'fields: logo_path');
            }

            return [$locked, $previous];
        }, 3);
    }

    /** Lời giới thiệu trên trang Cửa hàng Pro. */
    public function setIntroduction(User $user, Shop $shop, ?string $text): Shop
    {
        return $this->changePro($user, $shop, 'introduction', $text)[0];
    }

    /** Thay ảnh bìa Cửa hàng Pro. */
    public function replaceCover(User $user, Shop $shop, UploadedFile $file): Shop
    {
        $path = $this->pictures->storeWide($file, 'shop-covers/'.$shop->id);
        try {
            [$locked, $previous] = $this->changePro($user, $shop, 'cover_path', $path);
        } catch (Throwable $exception) {
            $this->pictures->discard($path);
            throw $exception;
        }
        $this->pictures->discard($previous);

        return $locked;
    }

    /** Gỡ ảnh bìa. */
    public function removeCover(User $user, Shop $shop): Shop
    {
        [$locked, $previous] = $this->changePro($user, $shop, 'cover_path', null);
        $this->pictures->discard($previous);

        return $locked;
    }

    /**
     * Đổi một phần của trang Cửa hàng Pro; bỏ trống thì lúc nào cũng được.
     *
     * @return array{0: Shop, 1: ?string} the saved shop and the value before
     */
    private function changePro(User $user, Shop $shop, string $field, ?string $value): array
    {
        return DB::transaction(function () use ($user, $shop, $field, $value): array {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked = Shop::whereKey($shop->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('update', $locked);
            abort_unless($value === null || $locked->proBoosts()->exists(), 403, 'Phần này dành cho gian hàng Mall.');
            $previous = $locked->{$field};
            if ($previous !== $value) {
                $locked->forceFill([$field => $value])->save();
                $this->audit->record($owner, 'shops', $locked->id, 'shop.updated', $locked->status->value, $locked->status->value, 'fields: '.$field);
            }

            return [$locked, $previous];
        }, 3);
    }

    /** Gửi duyệt lại gian hàng bị từ chối. */
    public function submit(User $user, Shop $shop): Shop
    {
        return DB::transaction(function () use ($user, $shop): Shop {
            $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked = Shop::whereKey($shop->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($owner)->authorize('submit', $locked);
            abort_unless($locked->status === ShopStatus::REJECTED, 409, 'Only rejected shops can be submitted again.');
            $locked->update(['status' => ShopStatus::PENDING]);
            $this->audit->record($owner, 'shops', $locked->id, 'shop.submitted', ShopStatus::REJECTED->value, ShopStatus::PENDING->value, null);

            return $locked;
        }, 3);
    }

    /** Quản trị viên duyệt, từ chối, khóa hoặc mở lại gian hàng. */
    public function moderate(User $user, Shop $shop, array $data): Shop
    {
        return DB::transaction(function () use ($user, $shop, $data): Shop {
            $accounts = User::withTrashed()->whereIn('id', [$user->id, $shop->owner_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked = Shop::whereKey($shop->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($accounts[$user->id])->authorize('moderate', $locked);
            $from = $locked->status->value;
            $allowed = ['PENDING' => ['ACTIVE', 'REJECTED'], 'ACTIVE' => ['SUSPENDED'], 'SUSPENDED' => ['ACTIVE'], 'REJECTED' => []];
            abort_unless($data['expected_status'] === $from && in_array($data['status'], $allowed[$from], true), 409, 'Shop status has changed or transition is invalid.');
            if ($data['status'] === ShopStatus::ACTIVE->value) {
                $owner = $accounts[$locked->owner_id];
                abort_unless($owner->status === UserStatus::ACTIVE && ! $owner->trashed(), 409, 'Shop owner is not active.');
            }
            $locked->forceFill(['status' => $data['status'], 'moderation_reason' => $data['reason']])->save();
            $this->audit->record($accounts[$user->id], 'shops', $locked->id, 'shop.moderated', $from, $data['status'], $data['reason']);
            if ($from === ShopStatus::SUSPENDED->value) {
                // Reopening ends a "Khóa gian hàng" sanction, from the shops page or an approved appeal.
                ShopSanction::inForce()->where('shop_id', $locked->id)->where('type', ShopSanctionType::LOCK->value)
                    ->update(['lifted_at' => now()->format('Y-m-d H:i:s.u'), 'lifted_by' => $user->id, 'lift_reason' => $data['reason'], 'updated_at' => now()->format('Y-m-d H:i:s.u')]);
            }
            if ($data['status'] === ShopStatus::SUSPENDED->value) {
                // Resolved lazily: AuctionService depends on this service through ProductQuery.
                app(AuctionService::class)->cancelForSuspendedShop($accounts[$user->id], $locked, 'Gian hàng bị tạm đình chỉ');
            }
            app(ListingBoostService::class)->syncShop($locked, $accounts[$user->id]);

            return $locked;
        }, 3);
    }
}
