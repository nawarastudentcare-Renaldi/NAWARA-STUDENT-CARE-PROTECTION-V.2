<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentViolation extends Model
{
    protected $fillable = [
        'student_id',
        'recorded_by_user_id',
        'violation_catalog_id',
        'incident_date',
        'category',
        'description',
        'points',
        'status',
        'student_response',
        'student_responded_at',
        'verified_by_user_id',
        'verified_at',
        'verification_note',
        'revoked_by_user_id',
        'revocation_reason',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'incident_date' => 'date',
            'student_responded_at' => 'datetime',
            'verified_at' => 'datetime',
            'revoked_at' => 'datetime',
            'points' => 'integer',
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

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(ViolationCatalog::class, 'violation_catalog_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }
}
