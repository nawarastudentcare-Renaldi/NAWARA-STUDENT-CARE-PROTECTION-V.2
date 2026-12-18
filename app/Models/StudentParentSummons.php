<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentParentSummons extends Model
{
    protected $fillable = [
        'student_id',
        'recorded_by_user_id',
        'summons_date',
        'purpose',
        'meeting_outcome',
        'follow_up',
    ];

    protected function casts(): array
    {
        return [
            'summons_date' => 'date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
