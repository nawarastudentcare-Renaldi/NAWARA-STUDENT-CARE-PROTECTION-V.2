<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfficialReport extends Model
{
    protected $fillable = [
        'report_number',
        'report_hash',
        'filters',
        'summary',
        'issued_by_user_id',
        'issued_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'summary' => 'array',
            'issued_at' => 'datetime',
        ];
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ReportApproval::class);
    }
}
