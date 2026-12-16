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

    public function violations(): HasMany\n    {\n        return $this->hasMany(StudentViolation::class);\n    }\n\n    public function suspensions(): HasMany\n    {\n        return $this->hasMany(StudentSuspension::class);\n    }\n\n    public function storyConversations(): HasMany
    {
        return $this->hasMany(StoryConversation::class);
    }
}
