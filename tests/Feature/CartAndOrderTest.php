<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Order;
use App\Models\Perfume;
use App\Models\StockLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CartAndOrderTest extends TestCase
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

    private function createPerfume(array $overrides = []): Perfume
    {
        return Perfume::create(array_merge([
            'name'        => 'Versace Eros',
            'category'    => 'Pria',
            'price'       => 1500000,
            'stock'       => 5,
            'description' => 'Aroma segar dan manis.',
        ], $overrides));
    }

    public function test_mr07_adding_same_perfume_twice_increments_without_exceeding_stock_and_persists_after_relogin(): void
    {
        $user    = User::factory()->create(['password' => 'password123']);
        $perfume = $this->createPerfume(['stock' => 4]);

        // Tambah pertama: 2 botol
        $this->actingAs($user)
            ->post(route('cart.store', $perfume), ['quantity' => 2])
            ->assertRedirect();

        // Tambah kedua: 3 botol -> total diminta 5, tapi stok 4 -> dibatasi maksimal 4
        $this->actingAs($user)
            ->post(route('cart.store', $perfume), ['quantity' => 3])
            ->assertRedirect();

        $cart = Cart::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(1, $cart->items()->count());
        $this->assertSame(4, (int) $cart->items()->first()->quantity);

        // Logout dan login ulang -> isi keranjang tetap ada (disimpan di database).
        $this->actingAs($user)->post(route('logout'))->assertRedirect('/');

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'password123',
        ])->assertRedirect();

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Versace Eros')
            ->assertSee('6.000.000');
    }

    public function test_mr08_order_rejected_when_stock_insufficient_and_stock_never_negative(): void
    {
        $user    = User::factory()->create();
        $perfume = $this->createPerfume(['stock' => 2]);

        $this->actingAs($user)
            ->post(route('checkout.store'), [
                'mode'             => 'direct',
                'perfume_id'       => $perfume->id,
                'quantity'         => 5,
                'recipient_name'   => 'Daniel Setiawan',
                'recipient_phone'  => '081234567890',
                'shipping_address' => 'Jl. Karapitan No. 116, Bandung',
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertSame(0, Order::count());
        $this->assertSame(2, (int) $perfume->fresh()->stock);
    }

    public function test_mr08_mr09_mr10_checkout_copies_price_decrements_stock_once_empties_cart_and_reports_only_paid(): void
    {
        $customer = User::factory()->create();
        $admin    = User::factory()->admin()->create();
        $perfume  = $this->createPerfume(['price' => 1500000, 'stock' => 10]);

        // Tambah 2 botol ke keranjang
        $this->actingAs($customer)
            ->post(route('cart.store', $perfume), ['quantity' => 2])
            ->assertRedirect();

        // Checkout dari keranjang
        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'mode'             => 'cart',
                'recipient_name'   => 'Adrian Akbar',
                'recipient_phone'  => '081298765432',
                'shipping_address' => 'Jl. Asia Afrika No. 10, Bandung',
            ])
            ->assertRedirect();

        $order = Order::with('items')->firstOrFail();

        // Stok berkurang tepat sekali (10 -> 8) & keranjang dikosongkan.
        $this->assertSame(8, (int) $perfume->fresh()->stock);
        $this->assertSame(0, $customer->cart->items()->count());
        $this->assertSame(3000000, (int) $order->total_amount);
        $this->assertSame(1500000, (int) $order->items->first()->unit_price);

        // Admin mengubah harga parfum menjadi 2.500.000 -> harga pada pesanan TIDAK berubah!
        $this->actingAs($admin)
            ->put(route('admin.perfumes.update', $perfume), [
                'name'     => $perfume->name,
                'category' => $perfume->category,
                'price'    => 2500000,
                'stock'    => 12,
            ])
            ->assertRedirect(route('admin.perfumes.index'));

        $this->assertSame(1500000, (int) $order->fresh()->items->first()->unit_price);
        $this->assertSame(3000000, (int) $order->fresh()->total_amount);

        // Log perubahan stok oleh admin tercatat (MR-09).
        $this->assertTrue(
            StockLog::where('perfume_id', $perfume->id)
                ->where('user_id', $admin->id)
                ->where('stock_before', 8)
                ->where('stock_after', 12)
                ->exists()
        );

        // Sebelum diverifikasi admin, pesanan TIDAK dihitung di laporan.
        $this->assertSame(0, (int) Order::verifiedPaid()->sum('total_amount'));

        // Customer unggah bukti pembayaran -> waiting_verification
        $proof = UploadedFile::fake()->image('bukti-order.jpg', 400, 400);
        $this->actingAs($customer)
            ->post(route('orders.confirm', $order), ['payment_proof' => $proof])
            ->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->uploadedProofs[] = $order->payment_proof;

        $this->assertSame(Order::PAYMENT_WAITING, $order->payment_status);
        $this->assertSame(0, (int) Order::verifiedPaid()->sum('total_amount'));

        // Admin verifikasi pembayaran -> paid + diproses + tercatat audit log.
        $this->actingAs($admin)
            ->post(route('admin.orders.verify', $order))
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertSame(Order::STATUS_PROCESSING, $order->order_status);
        $this->assertSame($admin->id, $order->verified_by);
        $this->assertSame(3000000, (int) Order::verifiedPaid()->sum('total_amount'));

        // Admin ubah status -> dikirim -> selesai.
        $this->actingAs($admin)
            ->patch(route('admin.orders.status', $order), [
                'order_status' => Order::STATUS_SHIPPED,
                'note'         => 'Dikirim hari ini',
            ])
            ->assertRedirect();

        $this->assertSame(Order::STATUS_SHIPPED, $order->fresh()->order_status);
        $this->assertSame($admin->id, $order->fresh()->status_updated_by);

        // Customer memantau pesanan di riwayat & detail (MR-10).
        $this->actingAs($customer)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAs($customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Dikirim');

        // Laporan penjualan admin menampilkan pesanan terverifikasi.
        $this->actingAs($admin)
            ->get(route('admin.orders.report'))
            ->assertOk()
            ->assertSee($order->order_number);
    }

    public function test_mr08_expired_pending_order_restores_stock_exactly_once(): void
    {
        $customer = User::factory()->create();
        $perfume  = $this->createPerfume(['stock' => 6]);

        $this->actingAs($customer)
            ->post(route('checkout.store'), [
                'mode'             => 'direct',
                'perfume_id'       => $perfume->id,
                'quantity'         => 2,
                'recipient_name'   => 'Miraj Jamal',
                'recipient_phone'  => '081234560000',
                'shipping_address' => 'Jl. Merdeka No. 12, Bandung',
            ])
            ->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame(4, (int) $perfume->fresh()->stock);

        // Buat tagihan melewati batas waktu.
        $order->update(['expires_at' => now()->subMinutes(5)]);

        $this->artisan('app:expire-pending-invoices')->assertExitCode(0);
        // Jalankan dua kali untuk memastikan pengembalian stok idempoten (tidak dobel).
        $this->artisan('app:expire-pending-invoices')->assertExitCode(0);

        $order->refresh();
        $this->assertSame(Order::PAYMENT_EXPIRED, $order->payment_status);
        $this->assertSame(Order::STATUS_CANCELLED, $order->order_status);
        $this->assertSame(6, (int) $perfume->fresh()->stock);
    }

    public function test_guest_directed_to_login_before_buying_perfume(): void
    {
        $perfume = $this->createPerfume();

        $this->get(route('checkout.buy-now', $perfume))
            ->assertRedirect(route('login'));

        $this->post(route('cart.store', $perfume), ['quantity' => 1])
            ->assertRedirect(route('login'));
    }
}
