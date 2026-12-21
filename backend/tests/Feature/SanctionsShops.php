<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\ShopSanction;
use App\Models\User;

/** Chế tài đặt thẳng cho một gian hàng (không qua tố cáo). */
trait SanctionsShops
{
    private function sanction(Shop $shop, string $type = 'DEMOTE', int $days = 30): ShopSanction
    {
        return ShopSanction::create(['shop_id' => $shop->id, 'type' => $type, 'reason' => 'Vi phạm quy chế', 'starts_at' => now(),
            'ends_at' => $type === 'LOCK' ? null : now()->addDays($days), 'created_by' => User::factory()->admin()->create()->id]);
    }

    private function liftSanctions(Shop $shop): void
    {
        ShopSanction::where('shop_id', $shop->id)->update(['lifted_at' => now()->format('Y-m-d H:i:s.u')]);
    }
}
