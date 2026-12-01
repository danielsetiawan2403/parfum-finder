<?php

namespace App\Console\Commands;

use App\Models\EmailLog;
use App\Models\Subscription;
use App\Services\EmailService;
use Illuminate\Console\Command;

class SendPremiumExpiryRemindersCommand extends Command
{
    protected $signature = 'app:send-premium-reminders {--days=7 : Jumlah hari sebelum habis untuk mengirim pengingat}';

    protected $description = 'MR-04: Mengirim email pengingat masa aktif Premium yang segera habis (khusus akun dengan email terverifikasi).';

    public function handle(EmailService $emailService): int
    {
        $days = max(1, (int) $this->option('days'));
        $now = now();
        $threshold = $now->copy()->addDays($days);

        $expiring = Subscription::query()
            ->with('user')
            ->verifiedPaid()
            ->whereNull('expiry_reminded_at')
            ->where('ends_at', '>', $now)
            ->where('ends_at', '<=', $threshold)
            ->get();

        $sent = 0;
        $skipped = 0;

        foreach ($expiring as $subscription) {
            $user = $subscription->user;

            if (! $user || $user->trashed() || ! $user->isActive()) {
                continue;
            }

            // Jangan kirim pengingat jika user sudah memperpanjang melampaui batas pengingat.
            $hasExtended = Subscription::query()
                ->where('user_id', $user->id)
                ->verifiedPaid()
                ->where('ends_at', '>', $threshold)
                ->exists();

            if ($hasExtended) {
                $subscription->update(['expiry_reminded_at' => now()]);
                continue;
            }

            $log = $emailService->sendPremiumExpiryReminder($user, $subscription);

            if ($log->status === EmailLog::STATUS_SENT) {
                $subscription->update(['expiry_reminded_at' => now()]);
                $sent++;
            } else {
                $skipped++;
            }
        }

        $this->info("Pengingat Premium selesai: {$sent} terkirim, {$skipped} dilewati/gagal.");

        return self::SUCCESS;
    }
}
