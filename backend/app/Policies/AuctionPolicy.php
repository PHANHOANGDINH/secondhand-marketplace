<?php

namespace App\Policies;

use App\Enums\UserStatus;
use App\Models\Auction;
use App\Models\User;

/** Quyền với phiên đấu giá: người bán quản lý, người khác trả giá, người thắng đặt hàng. */
class AuctionPolicy
{
    private function active(User $user): bool
    {
        return $user->status === UserStatus::ACTIVE && ! $user->trashed();
    }

    public function create(User $user): bool
    {
        return $this->active($user);
    }

    public function viewAny(User $user): bool
    {
        return $this->active($user);
    }

    public function view(User $user, Auction $auction): bool
    {
        return $this->active($user) && $user->id === $auction->seller_id;
    }

    public function cancel(User $user, Auction $auction): bool
    {
        return $this->view($user, $auction);
    }

    /** "Bán ngay": only the seller of the auction may accept its highest bid. */
    public function acceptBid(User $user, Auction $auction): bool
    {
        return $this->view($user, $auction);
    }

    public function checkout(User $user, Auction $auction): bool
    {
        return $this->active($user) && $user->id === $auction->winner_user_id && $user->id !== $auction->seller_id;
    }

    public function bid(User $user, Auction $auction): bool
    {
        return $this->active($user) && $user->id !== $auction->seller_id;
    }

    public function viewAdmin(User $user): bool
    {
        return (new UserPolicy)->viewAny($user);
    }

    /** Admins may stop an auction even after bids, but never one they sell themselves. */
    public function cancelAsAdmin(User $user, Auction $auction): bool
    {
        return $this->viewAdmin($user) && $user->id !== $auction->seller_id;
    }
}
