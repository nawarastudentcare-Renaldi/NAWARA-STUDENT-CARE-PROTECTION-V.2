<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuspensionTask extends Model
{
    protected $fillable = [
        'student_suspension_id', 'created_by_user_id', 'title', 'instructions',
        'due_date', 'student_response', 'submitted_at', 'reviewed_by_user_id',
        'review_feedback', 'reviewed_at', 'status',
    ];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function suspension(): BelongsTo { return $this->belongsTo(StudentSuspension::class, 'student_suspension_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by_user_id'); }
}
