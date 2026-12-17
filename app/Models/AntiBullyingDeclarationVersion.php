<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class AntiBullyingDeclarationVersion extends Model
{
    protected $fillable = [
        'version',
        'title',
        'items',
        'status',
        'created_by_user_id',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
