<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AntiBullyingQuizAttempt extends Model
{
    protected $fillable = ['user_id', 'score', 'total_questions', 'answers', 'completed_at'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'completed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
