<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $fillable = [
        'nis',
        'gender',
        'date_of_birth',
        'program',
        'enrollment_status',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'alumni_at' => 'datetime',
            'alumni_retention_expires_at' => 'datetime',
            'alumni_archived_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function classHistories(): HasMany
    {
        return $this->hasMany(StudentClassHistory::class);
    }

    public function violations(): HasMany
    {
        return $this->hasMany(StudentViolation::class);
    }

    public function suspensions(): HasMany
    {
        return $this->hasMany(StudentSuspension::class);
    }

    public function parentSummons(): HasMany
    {
        return $this->hasMany(StudentParentSummons::class);
    }

    public function storyConversations(): HasMany
    {
        return $this->hasMany(StoryConversation::class);
    }
}
