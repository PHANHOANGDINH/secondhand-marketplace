<?php

namespace App\Http\Requests\Domain;

use Illuminate\Validation\Validator;

/**
 * Kiểm tra câu hỏi gửi chatbot.
 *
 * A question to the advisor chatbot, with the last few turns of the conversation (kept only in the browser).
 * A photo of the item may come with it (multipart); then the text is optional.
 */
class AdvisorChatRequest extends DomainRequest
{
    public function rules(): array
    {
        return [
            'message' => ['nullable', 'required_without:image', 'string', 'min:2', 'max:500'],
            'image' => ['sometimes', 'bail', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'extensions:jpg,jpeg,png,webp', 'max:'.config('advisor.image_max_kilobytes')],
            'history' => ['sometimes', 'array', 'max:10'],
            'history.*.role' => ['required', 'string', 'in:user,model'],
            'history.*.text' => ['required', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->hasFile('image')) {
                return;
            }
            $size = @getimagesize($this->file('image')->getRealPath());
            if (! $size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 20000000) {
                $validator->errors()->add('image', 'An image must contain at most 20 megapixels.');
            }
        }];
    }
}
