<?php

namespace App\Policies;

use App\Enums\UserStatus;
use App\Models\ShopOrder;
use App\Models\User;

/** Quyền với phần đơn: người bán xử lý, người mua hủy. */
class ShopOrderPolicy
{
    public function view(User $user, ShopOrder $part): bool
    {
        return ! $user->trashed() && $user->status === UserStatus::ACTIVE && $part->shop->owner_id === $user->id;
    }

    public function update(User $user, ShopOrder $part): bool
    {
        return $this->view($user, $part);
    }

    public function cancel(User $user, ShopOrder $part): bool
    {
        return ! $user->trashed() && $user->status === UserStatus::ACTIVE && $part->order->buyer_id === $user->id;
    }
}
