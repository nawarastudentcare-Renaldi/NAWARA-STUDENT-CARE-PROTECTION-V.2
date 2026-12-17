<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormalComplaintMessage extends Model
{
    protected $fillable = [
        'formal_complaint_id',
        'sender_user_id',
        'message',
    ];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(FormalComplaint::class, 'formal_complaint_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
