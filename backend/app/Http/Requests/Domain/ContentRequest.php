<?php

namespace App\Http\Requests\Domain;

use Illuminate\Support\Carbon;

/**
 * Lớp cha của các form quản trị nội dung.
 *
 * Changing an existing row names the version it was made from (expected_updated_at); the service answers 409 when someone
 * saved in between.
 */
abstract class ContentRequest extends DomainRequest
{
    abstract protected function fields(): array;

    public function rules(): array
    {
        $existing = collect($this->route()->parameters())->contains(fn ($value): bool => is_object($value));

        return [...$this->fields(), ...($existing ? ['expected_updated_at' => ['required', 'date']] : [])];
    }

    protected function schedule(): array
    {
        return ['starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'], 'is_active' => ['required', 'boolean']];
    }

    /** Dữ liệu đã kiểm tra, thời gian theo giờ lưu trong CSDL. */
    public function content(): array
    {
        $data = $this->validated();
        foreach (['starts_at', 'ends_at'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = Carbon::parse($data[$field])->setTimezone(config('app.timezone'));
            }
        }

        return $data;
    }
}
