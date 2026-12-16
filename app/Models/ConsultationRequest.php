<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationRequest extends Model
{
    protected $fillable = [
        'student_id', 'counselor_staff_profile_id', 'topic', 'details',
        'preferred_at', 'status', 'response_note', 'responded_at',
    ];

    protected function casts(): array
    {
        return ['preferred_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function counselor(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'counselor_staff_profile_id');
    }
}