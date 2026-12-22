<?php

namespace App\Http\Requests\Domain;

use App\Models\HomeSlide;
use Illuminate\Validation\Rule;

/** Kiểm tra một slide của dải chạy trang chủ: chữ, biểu tượng trong danh sách có sẵn, tối đa 3 ô nhỏ, nút có đường dẫn. */
class HomeSlideRequest extends ContentRequest
{
    protected function fields(): array
    {
        return [
            'eyebrow' => ['required', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:120'],
            'text' => ['required', 'string', 'max:200'],
            'icon' => ['required', Rule::in(HomeSlide::ICONS)],
            'tone' => ['required', Rule::in(HomeSlide::TONES)],
            'points' => ['present', 'array', 'max:3'],
            'points.*' => ['required', 'array:icon,text'],
            'points.*.icon' => ['required', Rule::in(HomeSlide::ICONS)],
            'points.*.text' => ['required', 'string', 'max:60'],
            'cta' => ['required', 'string', 'max:40'],
            'link' => ['required', ...array_slice(SiteLink::RULES, 1)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
            ...$this->schedule(),
        ];
    }

    public function content(): array
    {
        $data = parent::content();
        // The key order MySQL keeps, so an unchanged slide is seen as unchanged.
        $data['points'] = array_map(fn (array $point): array => ['icon' => $point['icon'], 'text' => $point['text']], array_values($data['points']));

        return $data;
    }
}
