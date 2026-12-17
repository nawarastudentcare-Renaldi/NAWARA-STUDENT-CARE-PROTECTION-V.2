<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AntiBullyingDeclaration extends Model
{
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Catatan komitmen deklarasi tidak dapat diubah.');
        });

        static::deleting(function (): void {
            throw new LogicException('Catatan komitmen deklarasi tidak dapat dihapus.');
        });
    }

    protected $fillable = [
        'user_id',
        'declaration_version',
        'declaration_text',
        'class_name',
        'accepted_at',
    ];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
