<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportApproval extends Model
{
    protected $fillable = [
        'official_report_id',
        'signer_user_id',
        'signer_role',
        'report_hash',
        'signed_at',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(OfficialReport::class, 'official_report_id');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signer_user_id');
    }
}
