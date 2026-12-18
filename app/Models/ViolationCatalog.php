<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ViolationCatalog extends Model
{
    protected $table = 'violation_catalog';

    protected $fillable = [
        'category',
        'description',
        'points',
        'is_active',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function violations(): HasMany
    {
        return $this->hasMany(StudentViolation::class);
    }
}
