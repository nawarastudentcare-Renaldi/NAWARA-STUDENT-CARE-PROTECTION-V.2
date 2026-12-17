<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\FormalComplaint;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProcessFormalComplaintRetention extends Command
{
    protected $signature = 'nawara:process-complaint-retention';

    protected $description = 'Send case retention reminders and delete complaints after the six-month retention period';

    public function handle(): int
    {
        $reminderCheckedAt = now();
        $reminderDeadline = $reminderCheckedAt->copy()->addDays(30);

        FormalComplaint::query()
            ->whereNotNull('retention_expires_at')
            ->whereNull('retention_reminder_sent_at')
            ->where('retention_expires_at', '>', now())
            ->where('retention_expires_at', '<=', $reminderDeadline)
            ->chunkById(100, function ($complaints) use ($reminderCheckedAt, $reminderDeadline) {
                foreach ($complaints as $complaint) {
                    DB::transaction(function () use ($complaint, $reminderCheckedAt, $reminderDeadline) {
                        $locked = FormalComplaint::query()->lockForUpdate()->find($complaint->id);
                        if (
                            !$locked
                            || !$locked->retention_expires_at
                            || $locked->retention_reminder_sent_at
                            || !$locked->retention_expires_at->gt($reminderCheckedAt)
                            || $locked->retention_expires_at->gt($reminderDeadline)
                        ) {
                            return;
                        }

                        $userId = $locked->assigned_to_user_id;

                        // Keep the reminder eligible for a later run if the case has no
                        // assigned handler yet; never mark an undelivered reminder as sent.
                        if (!$userId) {
                            return;
                        }

                        DB::table('notifications')->insert([
                                'id' => (string) Str::uuid(),
                                'type' => 'formal_complaint_retention_reminder',
                                'notifiable_type' => \App\Models\User::class,
                                'notifiable_id' => $userId,
                                'data' => json_encode([
                                    'title' => 'Pengingat arsip pengaduan',
                                    'message' => 'Pengaduan ' . $locked->reference_number . ' akan dihapus otomatis dalam paling lama 30 hari. Unduh dan simpan dokumen yang diperlukan sesuai kewenangan.',
                                    'formal_complaint_id' => $locked->id,
                                    'reference_number' => $locked->reference_number,
                                    'retention_expires_at' => $locked->retention_expires_at->toDateTimeString(),
                                ], JSON_THROW_ON_ERROR),
                                'created_at' => now(),
                                'updated_at' => now(),
                        ]);

                        $locked->forceFill(['retention_reminder_sent_at' => now()])->save();
                    });
                }
            });

        FormalComplaint::query()
            ->whereNotNull('retention_expires_at')
            ->where('retention_expires_at', '<=', now())
            ->chunkById(100, function ($complaints) {
                foreach ($complaints as $complaint) {
                    $attachmentPath = DB::transaction(function () use ($complaint) {
                        $locked = FormalComplaint::query()->lockForUpdate()->find($complaint->id);
                        if (!$locked || !$locked->retention_expires_at || $locked->retention_expires_at->isFuture()) {
                            return null;
                        }

                        // Preserve the audit trail's event, actor, and timestamp while removing case-linked
                        // identifiers and payloads that may contain sensitive student or case information.
                        AuditLog::query()
                            ->where('subject_type', FormalComplaint::class)
                            ->where('subject_id', $locked->id)
                            ->update([
                                'subject_type' => null,
                                'subject_id' => null,
                                'old_values' => null,
                                'new_values' => null,
                                'ip_address' => null,
                                'user_agent' => null,
                            ]);

                        DB::table('notifications')
                            ->where('type', 'formal_complaint_retention_reminder')
                            ->where('data->formal_complaint_id', $locked->id)
                            ->delete();

                        // Keep an aggregate policy event only; do not retain the case ID,
                        // reference number, student linkage, or case status after expiry.
                        AuditLog::create([
                            'actor_user_id' => null,
                            'event' => 'complaint.retention_deleted',
                            'subject_type' => null,
                            'subject_id' => null,
                            'old_values' => ['retention_policy' => 'six_months'],
                            'new_values' => ['case_content_deleted' => true, 'private_evidence_deleted_after_commit' => true],
                            'created_at' => now(),
                        ]);

                        $path = $locked->attachment_path;
                        $locked->delete();

                        return $path;
                    });

                    // Delete private evidence only after the database transaction commits successfully.
                    if ($attachmentPath) {
                        Storage::disk('local')->delete($attachmentPath);
                    }
                }
            });

        $this->info('Complaint retention processing completed.');

        return self::SUCCESS;
    }
}
