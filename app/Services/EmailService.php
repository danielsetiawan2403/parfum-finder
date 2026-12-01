<?php

namespace App\Services;

use App\Mail\AccountDeletedMail;
use App\Mail\ChatReplyNotificationMail;
use App\Mail\PremiumExpiryReminderMail;
use App\Mail\ResetPasswordMail;
use App\Mail\VerifyEmailMail;
use App\Models\EmailLog;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Layanan pengiriman email terpusat (Bagian 6 & MR-13).
 * Semua pengiriman email melewati kelas ini agar:
 *  - konfigurasi pengirim mudah diganti di satu tempat,
 *  - setiap pengiriman (sukses, gagal, dilewati) dicatat di tabel email_logs,
 *  - email yang gagal bisa dikirim ulang oleh admin dari panel Log Email,
 *  - pemberitahuan admin tidak dikirim ke akun yang emailnya belum terverifikasi (MR-02).
 */
class EmailService
{
    public function sendVerificationEmail(User $user): EmailLog
    {
        $code = $this->issueVerificationCode($user);
        $url = $this->makeVerificationUrl($user);
        $mailable = new VerifyEmailMail($user->name, $code, $url, 60);

        return $this->sendAndLog(
            type: EmailLog::TYPE_VERIFY_EMAIL,
            recipientEmail: $user->email,
            recipientName: $user->name,
            subject: 'Kode & Tautan Verifikasi Email Parfum Finder',
            mailable: $mailable,
            payload: [
                'user_id'        => $user->id,
                'recipient_name' => $user->name,
            ],
            userId: $user->id,
        );
    }

    public function sendPasswordResetEmail(User $user, string $code): EmailLog
    {
        $url = route('password.reset', ['token' => $code, 'email' => $user->email]);
        $mailable = new ResetPasswordMail($user->name, $code, $url, 60);

        return $this->sendAndLog(
            type: EmailLog::TYPE_PASSWORD_RESET,
            recipientEmail: $user->email,
            recipientName: $user->name,
            subject: 'Kode Verifikasi Reset Password Parfum Finder',
            mailable: $mailable,
            payload: [
                'recipient_name' => $user->name,
                'reset_code'     => $code,
                'reset_url'      => $url,
            ],
            userId: $user->id,
        );
    }

    /**
     * MR-02 & MR-13: Akun dengan email belum terverifikasi tidak menerima pemberitahuan admin.
     */
    public function sendAccountDeletedEmail(User $user, string $reason): EmailLog
    {
        $subject = 'Akun Parfum Finder kamu telah dihapus';

        if (! $user->hasVerifiedEmail()) {
            return $this->recordSkipped(
                type: EmailLog::TYPE_ACCOUNT_DELETED,
                recipientEmail: $user->email,
                recipientName: $user->name,
                subject: $subject,
                mailableClass: AccountDeletedMail::class,
                reason: 'Email pengguna belum terverifikasi, sehingga pemberitahuan admin tidak dikirim.',
                payload: [
                    'recipient_name' => $user->name,
                    'reason'         => $reason,
                ],
                userId: $user->id,
            );
        }

        $mailable = new AccountDeletedMail($user->name, $reason);

        return $this->sendAndLog(
            type: EmailLog::TYPE_ACCOUNT_DELETED,
            recipientEmail: $user->email,
            recipientName: $user->name,
            subject: $subject,
            mailable: $mailable,
            payload: [
                'recipient_name' => $user->name,
                'reason'         => $reason,
            ],
            userId: $user->id,
        );
    }

    public function sendPremiumExpiryReminder(User $user, Subscription $subscription): EmailLog
    {
        $subject = 'Pengingat: Masa aktif Premium Parfum Finder segera berakhir';
        $endsAtFormatted = $subscription->ends_at
            ? $subscription->ends_at->copy()->locale('id')->translatedFormat('j F Y')
            : '-';
        $daysLeft = $subscription->ends_at
            ? max(1, (int) ceil(now()->diffInHours($subscription->ends_at, false) / 24))
            : 0;
        $renewUrl = route('premium');

        if (! $user->hasVerifiedEmail()) {
            return $this->recordSkipped(
                type: EmailLog::TYPE_PREMIUM_REMINDER,
                recipientEmail: $user->email,
                recipientName: $user->name,
                subject: $subject,
                mailableClass: PremiumExpiryReminderMail::class,
                reason: 'Email pengguna belum terverifikasi, pengingat masa aktif tidak dikirim.',
                payload: [
                    'recipient_name'    => $user->name,
                    'plan_label'        => $subscription->label,
                    'ends_at_formatted' => $endsAtFormatted,
                    'days_left'         => $daysLeft,
                    'renew_url'         => $renewUrl,
                ],
                userId: $user->id,
            );
        }

        $mailable = new PremiumExpiryReminderMail(
            $user->name,
            $subscription->label,
            $endsAtFormatted,
            $daysLeft,
            $renewUrl,
        );

        return $this->sendAndLog(
            type: EmailLog::TYPE_PREMIUM_REMINDER,
            recipientEmail: $user->email,
            recipientName: $user->name,
            subject: $subject,
            mailable: $mailable,
            payload: [
                'recipient_name'    => $user->name,
                'plan_label'        => $subscription->label,
                'ends_at_formatted' => $endsAtFormatted,
                'days_left'         => $daysLeft,
                'renew_url'         => $renewUrl,
            ],
            userId: $user->id,
        );
    }

    public function sendChatReplyNotification(User $user, string $replyBody): EmailLog
    {
        $subject = 'Balasan baru dari Ahli Parfum di Parfum Finder';
        $preview = Str::limit(trim($replyBody), 240);
        $chatUrl = route('chat.index');

        if (! $user->hasVerifiedEmail()) {
            return $this->recordSkipped(
                type: EmailLog::TYPE_CHAT_REPLY,
                recipientEmail: $user->email,
                recipientName: $user->name,
                subject: $subject,
                mailableClass: ChatReplyNotificationMail::class,
                reason: 'Email pengguna belum terverifikasi, notifikasi balasan chat tidak dikirim.',
                payload: [
                    'recipient_name' => $user->name,
                    'reply_preview'  => $preview,
                    'chat_url'       => $chatUrl,
                ],
                userId: $user->id,
            );
        }

        $mailable = new ChatReplyNotificationMail($user->name, $preview, $chatUrl);

        return $this->sendAndLog(
            type: EmailLog::TYPE_CHAT_REPLY,
            recipientEmail: $user->email,
            recipientName: $user->name,
            subject: $subject,
            mailable: $mailable,
            payload: [
                'recipient_name' => $user->name,
                'reply_preview'  => $preview,
                'chat_url'       => $chatUrl,
            ],
            userId: $user->id,
        );
    }

    /**
     * MR-13: Kirim ulang email yang sebelumnya gagal dari tabel email_logs.
     */
    public function retry(EmailLog $log): EmailLog
    {
        $mailable = $this->rebuildMailable($log);

        $log->attempts = (int) $log->attempts + 1;
        $log->last_attempt_at = now();

        if (! $mailable) {
            $log->status = EmailLog::STATUS_FAILED;
            $log->error_message = 'Data email tidak dapat dibangun ulang untuk pengiriman ulang.';
            $log->save();

            return $log;
        }

        try {
            Mail::to($log->recipient_email)->send($mailable);
            $log->status = EmailLog::STATUS_SENT;
            $log->sent_at = now();
            $log->error_message = null;
        } catch (\Throwable $e) {
            report($e);
            $log->status = EmailLog::STATUS_FAILED;
            $log->error_message = Str::limit($e->getMessage(), 1000);
        }

        $log->save();

        return $log;
    }

    public function sendAndLog(
        string $type,
        string $recipientEmail,
        ?string $recipientName,
        string $subject,
        Mailable $mailable,
        array $payload = [],
        ?int $userId = null,
    ): EmailLog {
        $now = now();
        $status = EmailLog::STATUS_SENT;
        $sentAt = $now;
        $errorMessage = null;

        try {
            Mail::to($recipientEmail)->send($mailable);
        } catch (\Throwable $e) {
            report($e);
            $status = EmailLog::STATUS_FAILED;
            $sentAt = null;
            $errorMessage = Str::limit($e->getMessage(), 1000);
        }

        return EmailLog::create([
            'user_id'         => $userId,
            'recipient_email' => $recipientEmail,
            'recipient_name'  => $recipientName,
            'type'            => $type,
            'subject'         => $subject,
            'mailable_class'  => $mailable::class,
            'payload'         => $payload,
            'status'          => $status,
            'error_message'   => $errorMessage,
            'attempts'        => 1,
            'sent_at'         => $sentAt,
            'last_attempt_at' => $now,
        ]);
    }

    public function recordSkipped(
        string $type,
        string $recipientEmail,
        ?string $recipientName,
        string $subject,
        string $mailableClass,
        string $reason,
        array $payload = [],
        ?int $userId = null,
    ): EmailLog {
        return EmailLog::create([
            'user_id'         => $userId,
            'recipient_email' => $recipientEmail,
            'recipient_name'  => $recipientName,
            'type'            => $type,
            'subject'         => $subject,
            'mailable_class'  => $mailableClass,
            'payload'         => $payload,
            'status'          => EmailLog::STATUS_SKIPPED,
            'error_message'   => $reason,
            'attempts'        => 0,
            'sent_at'         => null,
            'last_attempt_at' => now(),
        ]);
    }

    private function rebuildMailable(EmailLog $log): ?Mailable
    {
        $payload = $log->payload ?? [];

        return match ($log->type) {
            EmailLog::TYPE_ACCOUNT_DELETED => new AccountDeletedMail(
                (string) ($payload['recipient_name'] ?? $log->recipient_name ?? 'Pengguna'),
                (string) ($payload['reason'] ?? 'Tidak ada alasan yang dicatat.'),
            ),
            EmailLog::TYPE_VERIFY_EMAIL => $this->rebuildVerifyMailable($log, $payload),
            EmailLog::TYPE_PASSWORD_RESET => isset($payload['reset_url'])
                ? new ResetPasswordMail(
                    (string) ($payload['recipient_name'] ?? $log->recipient_name ?? 'Pengguna'),
                    (string) ($payload['reset_code'] ?? '------'),
                    (string) $payload['reset_url'],
                    60,
                )
                : null,
            EmailLog::TYPE_PREMIUM_REMINDER => new PremiumExpiryReminderMail(
                (string) ($payload['recipient_name'] ?? $log->recipient_name ?? 'Pengguna'),
                (string) ($payload['plan_label'] ?? 'Premium'),
                (string) ($payload['ends_at_formatted'] ?? '-'),
                (int) ($payload['days_left'] ?? 0),
                (string) ($payload['renew_url'] ?? route('premium')),
            ),
            EmailLog::TYPE_CHAT_REPLY => new ChatReplyNotificationMail(
                (string) ($payload['recipient_name'] ?? $log->recipient_name ?? 'Pengguna'),
                (string) ($payload['reply_preview'] ?? ''),
                (string) ($payload['chat_url'] ?? route('chat.index')),
            ),
            default => null,
        };
    }

    private function rebuildVerifyMailable(EmailLog $log, array $payload): ?Mailable
    {
        $userId = $payload['user_id'] ?? $log->user_id;
        $user = $userId ? User::find($userId) : null;

        if (! $user) {
            return null;
        }

        $code = $this->issueVerificationCode($user);

        return new VerifyEmailMail($user->name, $code, $this->makeVerificationUrl($user), 60);
    }

    private function issueVerificationCode(User $user): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $user->forceFill([
            'email_verification_code'       => Hash::make($code),
            'email_verification_expires_at' => now()->addMinutes(60),
        ])->save();

        return $code;
    }

    private function makeVerificationUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id'   => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ],
        );
    }
}
