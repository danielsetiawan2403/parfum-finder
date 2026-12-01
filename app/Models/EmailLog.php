<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailLog extends Model
{
    public const STATUS_SENT    = 'sent';
    public const STATUS_FAILED  = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    public const TYPE_ACCOUNT_DELETED = 'account_deleted';
    public const TYPE_VERIFY_EMAIL    = 'verify_email';
    public const TYPE_PASSWORD_RESET  = 'password_reset';
    public const TYPE_PREMIUM_REMINDER = 'premium_expiry_reminder';
    public const TYPE_CHAT_REPLY      = 'chat_reply_notification';

    protected $fillable = [
        'user_id',
        'recipient_email',
        'recipient_name',
        'type',
        'subject',
        'mailable_class',
        'payload',
        'status',
        'error_message',
        'attempts',
        'sent_at',
        'last_attempt_at',
    ];

    protected $casts = [
        'payload'         => 'array',
        'attempts'        => 'integer',
        'sent_at'         => 'datetime',
        'last_attempt_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_ACCOUNT_DELETED  => 'Penghapusan Akun',
            self::TYPE_VERIFY_EMAIL     => 'Verifikasi Email',
            self::TYPE_PASSWORD_RESET   => 'Reset Password',
            self::TYPE_PREMIUM_REMINDER => 'Pengingat Masa Aktif Premium',
            self::TYPE_CHAT_REPLY       => 'Notifikasi Balasan Chat',
            default                     => ucfirst(str_replace('_', ' ', (string) $this->type)),
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SENT    => 'Terkirim',
            self::STATUS_FAILED  => 'Gagal',
            self::STATUS_SKIPPED => 'Dilewati',
            default              => ucfirst((string) $this->status),
        };
    }
}
