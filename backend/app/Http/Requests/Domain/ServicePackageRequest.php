<?php

namespace App\Http\Requests\Domain;

use App\Enums\MallTier;
use App\Enums\ServicePackageType;
use Illuminate\Validation\Rule;

/**
 * Kiểm tra gói dịch vụ.
 *
 * The type is chosen once. A bump package says how many bumps, and over how many days when more than one; the others say
 * how many days they run; a Pro shop package how many free bumps a month it gives. Prices are whole đồng, at least
 * what ZaloPay accepts.
 */
class ServicePackageRequest extends ContentRequest
{
    protected function fields(): array
    {
        $package = $this->route('package');
        $type = $package?->type ?? ServicePackageType::tryFrom((string) $this->input('type'));
        $bump = $type === ServicePackageType::BUMP;
        $single = $bump && (int) $this->input('bump_count') === 1;

        return ['name' => ['required', 'string', 'max:120'], ...($package ? [] : ['type' => ['required', Rule::enum(ServicePackageType::class)]]),
            'price' => ['required', 'string', 'regex:/^\d{4,9}(\.0{1,2})?$/D', 'numeric', 'min:1000'],
            'duration_days' => [$single ? 'nullable' : 'required', 'integer', 'min:1', 'max:365'],
            'bump_count' => $bump ? ['required', 'integer', 'min:1', 'max:100'] : ['nullable', 'prohibited'],
            'free_bumps_per_month' => $type === ServicePackageType::PRO_SHOP ? ['required', 'integer', 'min:0', 'max:100'] : ['nullable', 'prohibited'],
            // The Mall tier a shop gets; a change applies to purchases made afterwards (a purchase keeps its snapshot).
            'mall_tier' => $type === ServicePackageType::PRO_SHOP ? ['required', Rule::enum(MallTier::class)] : ['nullable', 'prohibited'],
            'benefits' => ['nullable', 'string', 'max:2000'], 'is_active' => ['required', 'boolean'], 'sort_order' => ['required', 'integer', 'min:0', 'max:100000']];
    }
}
