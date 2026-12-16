<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffPosition extends Model
{
    protected $fillable = [
        'name',
        'code',
        'description',
        'is_active',

    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(StaffAssignment::class);
    }
}
