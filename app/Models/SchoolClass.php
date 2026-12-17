<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class SchoolClass extends Model
{
    public const MAX_CAPACITY = 35;

    protected $fillable = [
        'name',
        'grade_level',
        'program',
        'capacity',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (SchoolClass $schoolClass): void {
            if ($schoolClass->capacity === null) {
                $schoolClass->capacity = self::MAX_CAPACITY;
            }

            if ($schoolClass->capacity < 1 || $schoolClass->capacity > self::MAX_CAPACITY) {
                throw ValidationException::withMessages([
                    'capacity' => 'Kapasitas kelas harus antara 1 sampai '.self::MAX_CAPACITY.' murid.',
                ]);
            }
        });
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function studentClassHistories(): HasMany
    {
        return $this->hasMany(StudentClassHistory::class);
    }

    public function activeStudentCount(): int
    {
        return $this->studentClassHistories()
            ->where('status', 'active')
            ->whereHas('student', fn ($query) => $query->where('enrollment_status', 'active'))
            ->count();
    }

    public function hasCapacityFor(int $additionalStudents = 1): bool
    {
        if ($additionalStudents < 1) {
            return false;
        }

        return $this->activeStudentCount() + $additionalStudents <= $this->capacity;
    }
}
