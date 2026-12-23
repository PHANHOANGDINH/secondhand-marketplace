<?php

namespace App\Models;

use App\Enums\MallTier;
use App\Enums\ServicePackageType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Gói dịch vụ đang bán: giá, số ngày, số lần đẩy, quyền lợi (quản trị viên cấu hình). Gói Pro có lượt đẩy tin miễn phí mỗi tháng. */
class ServicePackage extends Model
{
    use SoftDeletes;

    /** Lượt đẩy miễn phí mỗi tháng của Cửa hàng Pro khi gói chưa ghi (cả lượt mua trước khi có quyền lợi này). */
    public const FREE_BUMPS_DEFAULT = 5;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['code', 'name', 'type', 'mall_tier', 'price', 'duration_days', 'bump_count', 'free_bumps_per_month', 'benefits', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['type' => ServicePackageType::class, 'mall_tier' => MallTier::class, 'price' => 'decimal:2', 'duration_days' => 'integer', 'bump_count' => 'integer', 'free_bumps_per_month' => 'integer', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** Những gì người mua nhận, giữ nguyên trong lượt mua dù gói đổi sau này. */
    public function snapshot(): array
    {
        return ['code' => $this->code, 'name' => $this->name, 'type' => $this->type->value, 'mall_tier' => $this->mall_tier?->value, 'price' => $this->price, 'duration_days' => $this->duration_days,
            'bump_count' => $this->bump_count, 'free_bumps_per_month' => $this->free_bumps_per_month, 'benefits' => $this->benefits];
    }
}
