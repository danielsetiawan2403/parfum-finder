<?php

namespace Tests\Feature;

use App\Mail\AccountDeletedMail;
use App\Mail\ChatReplyNotificationMail;
use App\Models\Cart;
use App\Models\EmailLog;
use App\Models\Perfume;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ChatAndMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_mr14_admin_chat_reply_emails_offline_verified_user_with_cooldown(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create();

        // Customer yang sudah tidak aktif selama 10 menit (offline) & email terverifikasi.
        $offlineUser = User::factory()->create();
        $offlineUser->last_seen_at = now()->subMinutes(10);
        $offlineUser->save();

        // Customer yang sedang aktif baru 1 menit lalu.
        $onlineUser = User::factory()->create();
        $onlineUser->last_seen_at = now()->subMinute();
        $onlineUser->save();

        // Customer offline tapi email belum terverifikasi.
        $unverifiedOffline = User::factory()->unverified()->create();
        $unverifiedOffline->last_seen_at = now()->subMinutes(10);
        $unverifiedOffline->save();

        // Balasan pertama ke offlineUser -> email notifikasi terkirim.
        $this->actingAs($admin)
            ->postJson(route('admin.chats.reply', $offlineUser), ['body' => 'Halo, saya rekomendasikan Versace Eros.'])
            ->assertCreated();

        Mail::assertSent(ChatReplyNotificationMail::class, 1);
        Mail::assertSent(ChatReplyNotificationMail::class, fn ($m) => $m->hasTo($offlineUser->email));

        // Balasan kedua langsung setelahnya -> kena cooldown 15 menit, tidak spam email lagi.
        $this->actingAs($admin)
            ->postJson(route('admin.chats.reply', $offlineUser), ['body' => 'Cocok untuk acara malam!'])
            ->assertCreated();

        Mail::assertSent(ChatReplyNotificationMail::class, 1);

        // Balasan ke onlineUser -> tidak perlu kirim email.
        $this->actingAs($admin)
            ->postJson(route('admin.chats.reply', $onlineUser), ['body' => 'Halo!'])
            ->assertCreated();

        Mail::assertNotSent(ChatReplyNotificationMail::class, fn ($m) => $m->hasTo($onlineUser->email));

        // Balasan ke unverifiedOffline -> tidak mengirim email (dicatat skipped).
        $this->actingAs($admin)
            ->postJson(route('admin.chats.reply', $unverifiedOffline), ['body' => 'Halo!'])
            ->assertCreated();

        Mail::assertNotSent(ChatReplyNotificationMail::class, fn ($m) => $m->hasTo($unverifiedOffline->email));
        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => $unverifiedOffline->email,
            'type'            => EmailLog::TYPE_CHAT_REPLY,
            'status'          => EmailLog::STATUS_SKIPPED,
        ]);
    }

    public function test_mr13_admin_can_retry_failed_email_log(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create();
        $user  = User::factory()->create(['email' => 'retryme@example.com']);

        $log = EmailLog::create([
            'user_id'         => $user->id,
            'recipient_email' => $user->email,
            'recipient_name'  => $user->name,
            'type'            => EmailLog::TYPE_ACCOUNT_DELETED,
            'subject'         => 'Akun Parfum Finder kamu telah dihapus',
            'mailable_class'  => AccountDeletedMail::class,
            'payload'         => [
                'recipient_name' => $user->name,
                'reason'         => 'Melanggar aturan.',
            ],
            'status'          => EmailLog::STATUS_FAILED,
            'error_message'   => 'SMTP connection timed out',
            'attempts'        => 1,
            'last_attempt_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.email-logs.retry', $log))
            ->assertRedirect();

        $log->refresh();
        $this->assertSame(EmailLog::STATUS_SENT, $log->status);
        $this->assertSame(2, $log->attempts);
        $this->assertNull($log->error_message);
        $this->assertNotNull($log->sent_at);

        Mail::assertSent(AccountDeletedMail::class, fn ($m) => $m->hasTo('retryme@example.com'));
    }

    public function test_mr06_backup_and_cleanup_commands_work(): void
    {
        $user    = User::factory()->create();
        $perfume = Perfume::create([
            'name'     => 'YSL Y EDP',
            'category' => 'Pria',
            'price'    => 2400000,
            'stock'    => 10,
        ]);

        // Buat keranjang lama (> 30 hari) & token reset kedaluwarsa.
        $oldCart = Cart::create(['user_id' => $user->id]);
        DB::table('carts')->where('id', $oldCart->id)->update(['updated_at' => now()->subDays(45)]);
        DB::table('password_reset_tokens')->insert([
            'email'      => $user->email,
            'token'      => 'old-token',
            'created_at' => now()->subHours(2),
        ]);

        $this->artisan('app:cleanup-stale-data --cart-days=30')->assertExitCode(0);

        $this->assertDatabaseMissing('carts', ['id' => $oldCart->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        // Jalankan backup database
        $backupDir = storage_path('app/backups');
        $before = File::isDirectory($backupDir)
            ? collect(File::files($backupDir))->map(fn ($f) => $f->getFilename())->all()
            : [];

        $this->artisan('app:backup-database --keep=7')->assertExitCode(0);

        $newFiles = collect(File::files($backupDir))
            ->filter(fn ($f) => str_starts_with($f->getFilename(), 'backup-') && ! in_array($f->getFilename(), $before, true))
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->values();

        $this->assertGreaterThanOrEqual(1, $newFiles->count());

        $latest = $newFiles->first();
        $data = json_decode(File::get($latest->getPathname()), true);
        $this->assertArrayHasKey('tables', $data);
        $this->assertArrayHasKey('perfumes', $data['tables']);
        $this->assertSame('YSL Y EDP', $data['tables']['perfumes'][0]['name']);

        // Bersihkan file backup hasil test
        foreach ($newFiles as $f) {
            File::delete($f->getPathname());
        }
    }
}
