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

    public function test_mr02_registration_redirects_to_verification_form_and_completing_verification_goes_to_login(): void
    {
        Mail::fake();

        // Setelah register TIDAK langsung login ke dashboard, melainkan ke form verifikasi email.
        $this->post('/register', [
            'name'                  => 'Budi Santoso',
            'username'              => 'budisantoso',
            'email'                 => 'budi@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.form'));

        $this->assertGuest();

        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());

        $capturedCode = null;
        Mail::assertSent(VerifyEmailMail::class, function (VerifyEmailMail $mail) use (&$capturedCode) {
            $capturedCode = $mail->verificationCode;

            return $mail->hasTo('budi@example.com');
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $capturedCode);

        // Login sebelum verifikasi ditolak dan diarahkan ke form verifikasi.
        $this->post('/login', [
            'username' => 'budisantoso',
            'password' => 'password123',
        ])->assertRedirect(route('verification.form'));
        $this->assertGuest();

        // Verifikasi lewat form kode 6 digit -> selesai diarahkan ke halaman login.
        $this->post(route('verification.code'), [
            'email' => 'budi@example.com',
            'code'  => $capturedCode,
        ])->assertRedirect(route('login'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        // Sekarang login berhasil masuk ke dashboard.
        $this->post('/login', [
            'username' => 'budisantoso',
            'password' => 'password123',
        ])->assertRedirect(route('perfumes.index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_mr02_signed_verification_link_also_verifies_and_redirects_to_login(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'linkuser@example.com']);

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id'   => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->get($url)->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertGuest();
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

    public function test_mr02_password_reset_flow_verifies_code_then_updates_password_and_is_single_use_and_expires(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email' => 'reset@example.com']);

        // Langkah 1: Submit email di Lupa Password -> diarahkan ke halaman verifikasi email (kode 6 digit).
        $this->post(route('password.email'), ['email' => 'reset@example.com'])
            ->assertRedirect(route('password.verify.form'))
            ->assertSessionHas('success');

        $capturedCode = null;
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use (&$capturedCode) {
            $capturedCode = $mail->resetCode;

            return $mail->hasTo('reset@example.com');
        });

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $capturedCode);

        // Kode salah ditolak di halaman verifikasi.
        $this->post(route('password.verify.code'), [
            'email' => 'reset@example.com',
            'code'  => '000000',
        ])->assertSessionHasErrors('code');

        // Langkah 2: Verifikasi kode 6 digit -> diarahkan ke halaman update password baru.
        $this->post(route('password.verify.code'), [
            'email' => 'reset@example.com',
            'code'  => $capturedCode,
        ])->assertRedirect(route('password.reset', [
            'token' => $capturedCode,
            'email' => 'reset@example.com',
        ]));

        // Langkah 3: Simpan password baru -> berhasil dan masuk ke halaman login.
        $this->post(route('password.update'), [
            'token'                 => $capturedCode,
            'email'                 => 'reset@example.com',
            'password'              => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));

        // Penggunaan kedua dengan kode yang sama: DITOLAK (sekali pakai).
        $this->post(route('password.update'), [
            'token'                 => $capturedCode,
            'email'                 => 'reset@example.com',
            'password'              => 'anotherpass123',
            'password_confirmation' => 'anotherpass123',
        ])->assertSessionHasErrors('email');

        // Kode kedaluwarsa (> 60 menit): DITOLAK baik di verifikasi maupun di update password.
        DB::table('password_reset_tokens')->insert([
            'email'      => 'reset@example.com',
            'token'      => Hash::make('654321'),
            'created_at' => now()->subMinutes(65),
        ]);

        $this->post(route('password.verify.code'), [
            'email' => 'reset@example.com',
            'code'  => '654321',
        ])->assertSessionHasErrors('code');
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

        // Ubah nama & username (email tetap): tetap di halaman profil.
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name'     => 'Nama Baru',
                'username' => 'userbaru123',
                'email'    => $user->email,
            ])
            ->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('userbaru123', $user->username);

        // Ubah password
        $this->actingAs($user)
            ->put(route('profile.password'), [
                'current_password'      => 'oldpassword',
                'password'              => 'newsecret123',
                'password_confirmation' => 'newsecret123',
            ])
            ->assertRedirect(route('profile.edit'));

        $this->assertTrue(Hash::check('newsecret123', $user->fresh()->password));

        // Ubah email: reset verifikasi, kirim kode baru, logout, dan arahkan ke form verifikasi.
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name'     => 'Nama Baru',
                'username' => 'userbaru123',
                'email'    => 'emailbaru@example.com',
            ])
            ->assertRedirect(route('verification.form'));

        $user->refresh();
        $this->assertSame('emailbaru@example.com', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertGuest();
        Mail::assertSent(VerifyEmailMail::class, fn ($m) => $m->hasTo('emailbaru@example.com'));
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
