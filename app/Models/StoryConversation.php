<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoryConversation extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'is_anonymous' => 'boolean',
            'closed_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function counselor(): BelongsTo
    {
        return $this->belongsTo(
            StaffProfile::class,
            'counselor_staff_profile_id'
        );
    }

    public function messages(): HasMany
    {
        return $this->hasMany(StoryMessage::class);
    }

    public function identityAccessLogs(): HasMany
    {
        return $this->hasMany(StoryIdentityAccessLog::class);
    }

    public function identityDisclosureRequests(): HasMany
    {
        return $this->hasMany(StoryIdentityDisclosureRequest::class, 'story_conversation_id');
    }
}
