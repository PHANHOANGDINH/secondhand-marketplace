<?php

namespace App\Http\Requests\Domain;

/** Kiểm tra tin nhắn và tệp đính kèm. */
class SendMessageRequest extends DomainRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('send', $this->route('conversation'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $this->input('body'))]);
        }
    }

    public function after(): array
    {
        return [...parent::after(), function ($validator): void {
            foreach ($this->file('attachments', []) as $index => $file) {
                if (str_starts_with((string) $file->getMimeType(), 'image/') && $file->getSize() > (int) config('messaging.image_max_kilobytes') * 1024) {
                    $validator->errors()->add('attachments.'.$index, 'Mỗi ảnh tối đa 5 MB.');
                }
            }
        }];
    }

    public function rules(): array
    {
        // Text, attachments, or both. Photos and video are limited here; the service checks one video at most.
        $kilobytes = max((int) config('messaging.image_max_kilobytes'), (int) config('messaging.video_max_kilobytes'));

        return [
            'body' => ['required_without:attachments', 'nullable', 'string', 'max:1000'],
            'attachments' => ['sometimes', 'array', 'min:1', 'max:'.config('messaging.max_images')],
            'attachments.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm', 'max:'.$kilobytes],
        ];
    }
}
