<?php

namespace Tests\Feature;

use App\Mail\AccountDeletedMail;
use App\Mail\ResetPasswordMail;
use App\Mail\VerifyEmailMail;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_mr02_registration_sends_verification_email_and_signed_link_verifies_account(): void
    {
        Mail::fake();

        $this->post('/register', [
            'name'                  => 'Budi Santoso',
            'username'              => 'budisantoso',
            'email'                 => 'budi@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('perfumes.index'));

        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());

        Mail::assertSent(VerifyEmailMail::class, fn ($m) => $m->hasTo('budi@example.com'));

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id'   => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect(route('perfumes.index'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_mr02_unverified_account_cannot_receive_admin_deletion_email(): void
    {
        Mail::fake();

        $admin      = User::factory()->admin()->create();
        $unverified = User::factory()->unverified()->create(['email' => 'unverified@example.com']);
        $verified   = User::factory()->create(['email' => 'verified@example.com']);

        // Hapus user yang emailnya BELUM terverifikasi -> email TIDAK dikirim (dicatat skipped).
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $unverified), [
                'reason' => 'Melanggar aturan penggunaan platform.',
            ])
            ->assertRedirect(route('admin.users.index'));

        Mail::assertNotSent(AccountDeletedMail::class, fn ($m) => $m->hasTo('unverified@example.com'));
        $this->assertDatabaseHas('email_logs', [
            'recipient_email' => 'unverified@example.com',
            'type'            => EmailLog::TYPE_ACCOUNT_DELETED,
            'status'          => EmailLog::STATUS_SKIPPED,
        ]);

        // Hapus user yang emailnya SUDAH terverifikasi -> email dikirim.
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $verified), [
                'reason' => 'Mengirim spam berulang kali di ulasan.',
            ])
            ->assertRedirect(route('admin.users.index'));

        Mail::assertSent(AccountDeletedMail::class, fn ($m) => $m->hasTo('verified@example.com'));
    }

    public function test_mr02_password_reset_token_is_single_use_and_expires(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email' => 'reset@example.com']);

        $this->post(route('password.email'), ['email' => 'reset@example.com'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $capturedUrl = null;
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use (&$capturedUrl) {
            $capturedUrl = $mail->resetUrl;

            return $mail->hasTo('reset@example.com');
        });

        $this->assertNotNull($capturedUrl);
        $path = parse_url($capturedUrl, PHP_URL_PATH);
        $token = basename((string) $path);

        // Penggunaan pertama: berhasil.
        $this->post(route('password.update'), [
            'token'                 => $token,
            'email'                 => 'reset@example.com',
            'password'              => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));

        // Penggunaan kedua dengan token yang sama: DITOLAK.
        $this->post(route('password.update'), [
            'token'                 => $token,
            'email'                 => 'reset@example.com',
            'password'              => 'anotherpass123',
            'password_confirmation' => 'anotherpass123',
        ])->assertSessionHasErrors('email');

        // Token kedaluwarsa (> 60 menit): DITOLAK.
        DB::table('password_reset_tokens')->insert([
            'email'      => 'reset@example.com',
            'token'      => Hash::make('expired-token-value'),
            'created_at' => now()->subMinutes(65),
        ]);

        $this->post(route('password.update'), [
            'token'                 => 'expired-token-value',
            'email'                 => 'reset@example.com',
            'password'              => 'thirdpass123',
            'password_confirmation' => 'thirdpass123',
        ])->assertSessionHasErrors('email');
    }

    public function test_login_rate_limiting_blocks_after_five_failed_attempts(): void
    {
        $user = User::factory()->create(['password' => 'correctpass']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'username' => $user->username,
                'password' => 'wrongpass',
            ])->assertSessionHasErrors('username');
        }

        // Percobaan ke-6 diblokir oleh rate limiter bahkan dengan password benar.
        $this->post('/login', [
            'username' => $user->username,
            'password' => 'correctpass',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_mr11_user_can_update_profile_and_password(): void
    {
        Mail::fake();

        $user = User::factory()->create(['password' => 'oldpassword']);

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name'     => 'Nama Baru',
                'username' => 'userbaru123',
                'email'    => 'emailbaru@example.com',
            ])
            ->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('userbaru123', $user->username);
        $this->assertSame('emailbaru@example.com', $user->email);
        // Mengubah email mereset status verifikasi & mengirim tautan baru.
        $this->assertFalse($user->hasVerifiedEmail());
        Mail::assertSent(VerifyEmailMail::class, fn ($m) => $m->hasTo('emailbaru@example.com'));

        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password'      => 'oldpassword',
                'password'              => 'newsecret123',
                'password_confirmation' => 'newsecret123',
            ])
            ->assertRedirect(route('profile.edit'));

        $this->assertTrue(Hash::check('newsecret123', $user->fresh()->password));
    }

    public function test_mr12_admin_can_deactivate_activate_and_restore_soft_deleted_user(): void
    {
        $admin    = User::factory()->admin()->create();
        $customer = User::factory()->create(['password' => 'secret123']);

        // Nonaktifkan sementara
        $this->actingAs($admin)
            ->post(route('admin.users.deactivate', $customer), [
                'reason' => 'Aktivitas mencurigakan sementara.',
            ])
            ->assertRedirect();

        $this->assertFalse($customer->fresh()->isActive());

        // Customer nonaktif tidak bisa login.
        $this->post('/logout');
        $this->post('/login', [
            'username' => $customer->username,
            'password' => 'secret123',
        ])->assertSessionHas('account_deactivated');
        $this->assertGuest();

        // Aktifkan kembali
        $this->actingAs($admin)
            ->post(route('admin.users.activate', $customer))
            ->assertRedirect();
        $this->assertTrue($customer->fresh()->isActive());

        // Soft delete lalu pulihkan (restore)
        Mail::fake();
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $customer), [
                'reason' => 'Penghapusan uji coba.',
            ])
            ->assertRedirect();
        $this->assertSoftDeleted('users', ['id' => $customer->id]);

        $this->actingAs($admin)
            ->post(route('admin.users.restore', $customer->id))
            ->assertRedirect();
        $this->assertNotSoftDeleted('users', ['id' => $customer->id]);
    }
}
