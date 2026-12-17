<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoryIdentitySetting extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['code_hash'];

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }

    public function authorizedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_admin_user_id');
    }
}
