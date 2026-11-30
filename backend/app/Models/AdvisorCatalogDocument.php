<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A public listing (PRODUCT) or an upcoming/live auction (AUCTION) in the advisor's index. */
class AdvisorCatalogDocument extends Model
{
    public const PRODUCT = 'PRODUCT';

    public const AUCTION = 'AUCTION';

    protected $fillable = ['source_type', 'source_id', 'content', 'content_hash', 'model', 'dimensions', 'embedding'];

    protected $hidden = ['embedding'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return list<float> */
    public function vector(): array
    {
        return array_values(unpack('g*', (string) $this->embedding) ?: []);
    }
}
