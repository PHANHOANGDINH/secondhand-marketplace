<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Món đã bán trong chỉ mục của chatbot.
 *
 * One sold item in the advisor's search index; `embedding` is a packed float32 vector.
 */
class AdvisorDocument extends Model
{
    protected $fillable = ['order_item_id', 'content', 'content_hash', 'model', 'dimensions', 'embedding'];

    protected $hidden = ['embedding'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * Nén vector để lưu vào DB.
     *
     * @param  list<float>  $values
     */
    public static function pack(array $values): string
    {
        return pack('g*', ...$values);
    }

    /**
     * Giải nén vector đã lưu.
     *
     * @return list<float>
     */
    public function vector(): array
    {
        return array_values(unpack('g*', (string) $this->embedding) ?: []);
    }
}
