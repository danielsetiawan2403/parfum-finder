<?php

namespace Tests\Feature;

use App\Mail\PremiumExpiryReminderMail;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PremiumVerificationTest extends TestCase
{
    use RefreshDatabase;

    private array $uploadedProofs = [];

    protected function tearDown(): void
    {
        foreach ($this->uploadedProofs as $path) {
            $full = public_path($path);
            if ($path && File::isFile($full)) {
                File::delete($full);
            }
        }
        parent::tearDown();
    }

    public function test_mr01_premium_not_active_before_admin_verification_and_only_verified_paid_in_report(): void
    {
        $user  = User::factory()->create();
        $admin = User::factory()->admin()->create();

        // Checkout paket 1 bulan -> pending
        $this->actingAs($user)
            ->post(route('premium.checkout'), ['plan' => '1-bulan'])
            ->assertRedirect();

        $subscription = Subscription::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(Subscription::STATUS_PENDING, $subscription->status);
        $this->assertNotNull($subscription->expires_at);

        // User unggah bukti & konfirmasi bayar -> waiting_verification (BUKAN paid)
        $proof = UploadedFile::fake()->image('bukti-qris.jpg', 400, 400);

        $this->actingAs($user)
            ->post(route('premium.confirm', $subscription), ['payment_proof' => $proof])
            ->assertRedirect(route('premium'));

        $subscription->refresh();
        $this->uploadedProofs[] = $subscription->payment_proof;

        $this->assertSame(Subscription::STATUS_WAITING, $subscription->status);
        $this->assertNotNull($subscription->payment_proof);
        $this->assertNull($subscription->verified_at);

        // Kriteria penerimaan MR-01: Premium BELUM aktif sebelum admin memverifikasi.
        $user->clearPremiumCache();
        $this->assertFalse($user->isPremium());

        // Laporan pendapatan TIDAK menghitung tagihan yang belum diverifikasi.
        $this->assertSame(0, (int) Subscription::verifiedPaid()->sum('price'));
        $this->actingAs($admin)
            ->get(route('admin.premium.report'))
            ->assertOk()
            ->assertDontSee($subscription->invoice);

        // Admin memverifikasi pembayaran -> paid + tercatat verified_by & verified_at.
        $this->actingAs($admin)
            ->post(route('admin.premium.verify', $subscription))
            ->assertRedirect();

        $subscription->refresh();
        $this->assertSame(Subscription::STATUS_PAID, $subscription->status);
        $this->assertSame($admin->id, $subscription->verified_by);
        $this->assertNotNull($subscription->verified_at);
        $this->assertNotNull($subscription->starts_at);
        $this->assertNotNull($subscription->ends_at);

        $user->clearPremiumCache();
        $this->assertTrue($user->isPremium());

        // Laporan sekarang menghitung transaksi terverifikasi tersebut.
        $this->assertSame(29000, (int) Subscription::verifiedPaid()->sum('price'));
        $this->actingAs($admin)
            ->get(route('admin.premium.report'))
            ->assertOk()
            ->assertSee($subscription->invoice);
    }

    public function test_mr01_admin_can_reject_payment_proof(): void
    {
        $user  = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $subscription = $user->subscriptions()->create([
            'invoice'    => 'INV-REJECT01',
            'plan'       => '1-bulan',
            'label'      => 'Premium 1 Bulan',
            'months'     => 1,
            'price'      => 29000,
            'status'     => Subscription::STATUS_WAITING,
            'expires_at' => now()->addHours(24),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.premium.reject', $subscription), [
                'reason' => 'Bukti transfer tidak terbaca dengan jelas.',
            ])
            ->assertRedirect();

        $subscription->refresh();
        $this->assertSame(Subscription::STATUS_REJECTED, $subscription->status);
        $this->assertSame($admin->id, $subscription->verified_by);
        $this->assertSame('Bukti transfer tidak terbaca dengan jelas.', $subscription->verification_note);
        $this->assertFalse($user->fresh()->isPremium());
        $this->assertSame(0, Subscription::verifiedPaid()->count());
    }

    public function test_mr04_active_premium_member_can_renew_and_extends_from_existing_ends_at(): void
    {
        $user  = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $existingEndsAt = now()->addDays(10)->startOfSecond();

        $user->subscriptions()->create([
            'invoice'     => 'INV-ACTIVE01',
            'plan'        => '1-bulan',
            'label'       => 'Premium 1 Bulan',
            'months'      => 1,
            'price'       => 29000,
            'status'      => Subscription::STATUS_PAID,
            'paid_at'     => now()->subDays(20),
            'starts_at'   => now()->subDays(20),
            'ends_at'     => $existingEndsAt,
            'verified_by' => $admin->id,
            'verified_at' => now()->subDays(20),
        ]);

        // Member yang masih aktif bisa checkout perpanjangan (MR-04).
        $this->actingAs($user)
            ->post(route('premium.checkout'), ['plan' => '1-bulan'])
            ->assertRedirect();

        $renewal = Subscription::where('user_id', $user->id)
            ->where('invoice', '!=', 'INV-ACTIVE01')
            ->firstOrFail();

        $proof = UploadedFile::fake()->image('bukti-perpanjang.png', 300, 300);

        $this->actingAs($user)
            ->post(route('premium.confirm', $renewal), ['payment_proof' => $proof])
            ->assertRedirect(route('premium'));

        $renewal->refresh();
        $this->uploadedProofs[] = $renewal->payment_proof;

        $this->actingAs($admin)
            ->post(route('admin.premium.verify', $renewal))
            ->assertRedirect();

        $renewal->refresh();
        $this->assertSame(Subscription::STATUS_PAID, $renewal->status);
        $this->assertTrue($renewal->starts_at->equalTo($existingEndsAt));
        $this->assertTrue($renewal->ends_at->equalTo($existingEndsAt->copy()->addMonth()));
    }

    public function test_mr04_overdue_pending_subscription_expires_automatically(): void
    {
        $user = User::factory()->create();

        $overdue = $user->subscriptions()->create([
            'invoice'    => 'INV-EXPIRED1',
            'plan'       => '1-bulan',
            'label'      => 'Premium 1 Bulan',
            'months'     => 1,
            'price'      => 29000,
            'status'     => Subscription::STATUS_PENDING,
            'expires_at' => now()->subHour(),
        ]);

        $this->artisan('app:expire-pending-invoices')->assertExitCode(0);

        $this->assertSame(Subscription::STATUS_EXPIRED, $overdue->fresh()->status);
    }

    public function test_mr04_expiry_reminder_sent_only_to_verified_users(): void
    {
        Mail::fake();

        $admin      = User::factory()->admin()->create();
        $verified   = User::factory()->create();
        $unverified = User::factory()->unverified()->create();

        $subVerified = $verified->subscriptions()->create([
            'invoice'     => 'INV-REMIND01',
            'plan'        => '1-bulan',
            'label'       => 'Premium 1 Bulan',
            'months'      => 1,
            'price'       => 29000,
            'status'      => Subscription::STATUS_PAID,
            'paid_at'     => now()->subDays(25),
            'starts_at'   => now()->subDays(25),
            'ends_at'     => now()->addDays(3),
            'verified_by' => $admin->id,
            'verified_at' => now()->subDays(25),
        ]);

        $subUnverified = $unverified->subscriptions()->create([
            'invoice'     => 'INV-REMIND02',
            'plan'        => '1-bulan',
            'label'       => 'Premium 1 Bulan',
            'months'      => 1,
            'price'       => 29000,
            'status'      => Subscription::STATUS_PAID,
            'paid_at'     => now()->subDays(25),
            'starts_at'   => now()->subDays(25),
            'ends_at'     => now()->addDays(3),
            'verified_by' => $admin->id,
            'verified_at' => now()->subDays(25),
        ]);

        $this->artisan('app:send-premium-reminders --days=7')->assertExitCode(0);

        Mail::assertSent(PremiumExpiryReminderMail::class, fn ($m) => $m->hasTo($verified->email));
        Mail::assertNotSent(PremiumExpiryReminderMail::class, fn ($m) => $m->hasTo($unverified->email));

        $this->assertNotNull($subVerified->fresh()->expiry_reminded_at);
        $this->assertNull($subUnverified->fresh()->expiry_reminded_at);
    }
}
