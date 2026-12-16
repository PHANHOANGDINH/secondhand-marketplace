<?php

namespace App\Models;

use App\Enums\UserActivityAction;
use Illuminate\Database\Eloquent\Model;

/** Một trong mười thao tác gần nhất của người dùng. */
class UserActivity extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['user_id', 'action', 'target_id', 'keyword'];

    protected function casts(): array
    {
        return ['action' => UserActivityAction::class, 'target_id' => 'integer'];
    }
}
