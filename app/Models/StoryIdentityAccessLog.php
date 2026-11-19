<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoryIdentityAccessLog extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'accessed_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(
            StoryConversation::class,
            'story_conversation_id'
        );
    }

    public function accessedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'accessed_by_user_id'
        );
    }
}
