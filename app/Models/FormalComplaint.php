<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormalComplaint extends Model
{
    protected $fillable = [
        'student_id',
        'assigned_to_user_id',
        'assigned_by_user_id',
        'reference_number',
        'category',
        'title',
        'description',
        'attachment_path',
        'attachment_mime',
        'attachment_size',
        'status',
        'public_summary',
        'internal_notes',
        'assigned_at',
        'assignment_reason',
        'escalated_at',
        'escalation_note',
        'resolved_at',
        'retention_expires_at',
        'retention_reminder_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'escalated_at' => 'datetime',
            'resolved_at' => 'datetime',
            'retention_expires_at' => 'datetime',
            'retention_reminder_sent_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    public function teamAssignments(): HasMany
    {
        return $this->hasMany(FormalComplaintTeamAssignment::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(FormalComplaintMessage::class)->orderBy('created_at');
    }
}
