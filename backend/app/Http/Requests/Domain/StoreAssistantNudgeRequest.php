<?php

namespace App\Http\Requests\Domain;

use App\Enums\AssistantNudgeType;
use App\Enums\ProductCondition;
use Illuminate\Validation\Rule;

/** Kiểm tra gợi ý do trình duyệt xin (chỉ các loại phía trình duyệt). */
class StoreAssistantNudgeRequest extends AssistantVisitorRequest
{
    public function rules(): array
    {
        $type = $this->input('type');

        return [
            'type' => ['required', Rule::in(array_map(fn (AssistantNudgeType $type): string => $type->value, AssistantNudgeType::client()))],
            'slug' => [Rule::requiredIf(in_array($type, [AssistantNudgeType::PRODUCT_DWELL->value, AssistantNudgeType::AUCTION_UPCOMING->value], true)), 'nullable', 'string', 'max:255'],
            'keyword' => [Rule::requiredIf($type === AssistantNudgeType::SEARCH_EMPTY->value), 'nullable', 'string', 'max:100'],
            'category_id' => [Rule::requiredIf($type === AssistantNudgeType::PRICE_HINT->value), 'nullable', 'integer', 'exists:categories,id'],
            'price' => [Rule::requiredIf($type === AssistantNudgeType::PRICE_HINT->value), 'nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'condition' => ['sometimes', 'nullable', Rule::enum(ProductCondition::class)],
            'name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'exclude_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'situation' => [Rule::requiredIf($type === AssistantNudgeType::CUSTOM->value), 'nullable', 'integer', 'min:1'],
        ];
    }
}
