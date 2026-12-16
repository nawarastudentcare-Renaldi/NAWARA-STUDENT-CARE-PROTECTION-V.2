<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormalComplaintTeamAssignment extends Model
{
    protected $fillable = [
        'formal_complaint_id',
        'staff_profile_id',
        'assigned_by_user_id',
        'assigned_at',
        'status',
        'progress_note',
        'last_updated_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'last_updated_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(FormalComplaint::class, 'formal_complaint_id');
    }

    public function staffProfile(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }
}
