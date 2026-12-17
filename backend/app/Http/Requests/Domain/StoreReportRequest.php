<?php

namespace App\Http\Requests\Domain;

use App\Enums\ReportReason;
use App\Enums\ReportTargetType;
use Illuminate\Validation\Rule;

/** Kiểm tra báo cáo vi phạm mới. */
class StoreReportRequest extends DomainRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $this->input('description'))]);
        }
    }

    public function rules(): array
    {
        // An order or a return is attached to a report about a shop only (the service checks it is the reporter's).
        return ['target_type' => ['required', Rule::enum(ReportTargetType::class)], 'target_id' => ['required', 'integer', 'min:1'], 'reason' => ['required', Rule::enum(ReportReason::class)], 'description' => ['required_if:reason,OTHER', 'nullable', 'string', 'max:1000'],
            'shop_order_id' => ['nullable', 'integer', 'min:1', 'prohibited_unless:target_type,SHOP'], 'return_request_id' => ['nullable', 'integer', 'min:1', 'prohibited_unless:target_type,SHOP'],
            'images' => ['nullable', 'array', 'max:'.config('moderation.report_max_images'), 'prohibited_unless:target_type,SHOP'], 'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('moderation.report_image_max_kilobytes')]];
    }

    public function messages(): array
    {
        return ['target_type.*' => 'Loại nội dung không hợp lệ.', 'target_id.*' => 'Vui lòng chọn nội dung hợp lệ.', 'reason.*' => 'Vui lòng chọn lý do báo cáo.', 'description.required_if' => 'Vui lòng mô tả lý do khác.', 'description.string' => 'Mô tả phải là văn bản.', 'description.max' => 'Mô tả không được vượt quá 1.000 ký tự.',
            'shop_order_id.*' => 'Chỉ đính kèm đơn hàng khi tố cáo gian hàng.', 'return_request_id.*' => 'Chỉ đính kèm yêu cầu trả hàng khi tố cáo gian hàng.',
            'images.max' => 'Tối đa '.config('moderation.report_max_images').' ảnh.', 'images.*' => 'Ảnh phải là JPG, PNG hoặc WebP, mỗi ảnh tối đa 5 MB.'];
    }
}
