<?php

namespace App\Policies;

use App\Enums\UserStatus;
use App\Models\CartItem;
use App\Models\User;

/** Quyền với món trong giỏ: chỉ chủ giỏ hàng. */
class CartItemPolicy
{
    public function update(User $user, CartItem $item): bool
    {
        return $user->status === UserStatus::ACTIVE && ! $user->trashed() && $item->cart->user_id === $user->id;
    }

    public function delete(User $user, CartItem $item): bool
    {
        return $this->update($user, $item);
    }
}
