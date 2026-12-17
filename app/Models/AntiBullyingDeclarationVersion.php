<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class AntiBullyingDeclarationVersion extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            if ($version->getOriginal('status') === 'draft') {
                return;
            }

            $isArchivingPublishedVersion = $version->getOriginal('status') === 'published'
                && $version->status === 'archived'
                && ! $version->isDirty(['version', 'title', 'items', 'created_by_user_id', 'published_at']);

            if (! $isArchivingPublishedVersion
                && $version->isDirty(['version', 'title', 'items', 'status', 'created_by_user_id', 'published_at'])) {
                throw new LogicException('Isi deklarasi yang telah diterbitkan tidak dapat diubah.');
            }
        });

        static::deleting(function (self $version): void {
            if ($version->status !== 'draft') {
                throw new LogicException('Versi deklarasi yang telah diterbitkan tidak dapat dihapus.');
            }
        });
    }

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
