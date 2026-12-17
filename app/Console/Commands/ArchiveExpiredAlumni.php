<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ArchiveExpiredAlumni extends Command
{
    protected $signature = 'nawara:archive-expired-alumni';

    protected $description = 'Archive alumni whose one-year retention period has expired without deleting linked records';

    public function handle(): int
    {
        $archivedCount = 0;

        Student::query()
            ->where('enrollment_status', 'alumni')
            ->whereNotNull('alumni_retention_expires_at')
            ->where('alumni_retention_expires_at', '<=', now())
            ->whereNull('alumni_archived_at')
            ->chunkById(100, function ($students) use (&$archivedCount): void {
                foreach ($students as $student) {
                    DB::transaction(function () use ($student, &$archivedCount): void {
                        $locked = Student::query()->lockForUpdate()->find($student->id);

                        if (
                            ! $locked
                            || $locked->enrollment_status !== 'alumni'
                            || ! $locked->alumni_retention_expires_at
                            || $locked->alumni_retention_expires_at->isFuture()
                            || $locked->alumni_archived_at
                        ) {
                            return;
                        }

                        // Never archive the student record while a linked account is missing:
                        // otherwise there is no account to deactivate and the orphan may remain usable.
                        $linkedUser = User::query()
                            ->lockForUpdate()
                            ->find($locked->user_id);
                        if (! $linkedUser) {
                            $this->warn("Student {$locked->id} skipped: linked user account not found.");
                            return;
                        }

                        $archivedAt = now();
                        $previousAccountStatus = $linkedUser->status;
                        $linkedUser->forceFill(['status' => 'inactive'])->save();

                        $locked->forceFill([
                            'enrollment_status' => 'archived',
                            'alumni_archived_at' => $archivedAt,
                        ])->save();

                        AuditLog::create([
                            'actor_user_id' => null,
                            'event' => 'student.alumni_archived',
                            'subject_type' => Student::class,
                            'subject_id' => $locked->id,
                            'old_values' => [
                                'enrollment_status' => 'alumni',
                                'alumni_retention_expires_at' => $locked->alumni_retention_expires_at->toIso8601String(),
                                'account_status' => $previousAccountStatus,
                            ],
                            'new_values' => [
                                'enrollment_status' => 'archived',
                                'alumni_archived_at' => $archivedAt->toIso8601String(),
                                'account_status' => 'inactive',
                                'linked_records_preserved' => true,
                            ],
                            'created_at' => $archivedAt,
                        ]);

                        $archivedCount++;
                    });
                }
            });

        $this->info("Alumni archived: {$archivedCount}. Linked student, class, and case records were preserved.");

        return self::SUCCESS;
    }
}
