<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentViolation extends Model
{
    protected $fillable = [
        'student_id', 'recorded_by_user_id', 'incident_date', 'category',
        'description', 'points', 'status', 'revoked_by_user_id',
        'revocation_reason', 'revoked_at',
    ];

    protected function casts(): array
    {
        return ['incident_date' => 'date', 'revoked_at' => 'datetime', 'points' => 'integer'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by_user_id'); }
}
