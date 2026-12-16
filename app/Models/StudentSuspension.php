<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentSuspension extends Model
{
    protected $fillable = [
        'student_id', 'created_by_user_id', 'starts_on', 'ends_on',
        'internal_reason', 'status', 'cancelled_by_user_id',
        'cancellation_reason', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'cancelled_at' => 'datetime'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by_user_id'); }
    public function tasks(): HasMany { return $this->hasMany(SuspensionTask::class); }
}
