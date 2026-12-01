<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Perfume;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_customer_and_admin_pages_render_without_errors(): void
    {
        $admin    = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $perfume  = Perfume::create([
            'name'        => 'MFK Grand Soir',
            'category'    => 'Unisex',
            'price'       => 4500000,
            'stock'       => 10,
            'description' => 'Wewangian amber hangat.',
        ]);

        // Guest pages
        $this->get('/')->assertOk();
        $this->get(route('perfumes.show', $perfume))->assertOk()->assertSee('Beli Parfum');
        $this->get(route('login'))->assertOk()->assertSee('Lupa password?');
        $this->get(route('register'))->assertOk();
        $this->get(route('verification.form'))->assertOk()->assertSee('Verifikasi Email');
        $this->get(route('password.request'))->assertOk();
        $this->get(route('password.verify.form'))->assertOk()->assertSee('Verifikasi Email');
        $this->get(route('password.reset', ['token' => '123456', 'email' => $customer->email]))->assertOk()->assertSee('Update Password Baru');

        // Customer pages
        $this->actingAs($customer)->get(route('perfumes.index'))->assertOk();
        $this->actingAs($customer)->get(route('perfumes.show', $perfume))
            ->assertOk()
            ->assertSee('Tambah ke Keranjang')
            ->assertSee('Beli Sekarang');
        $this->actingAs($customer)->get(route('cart.index'))->assertOk();
        $this->actingAs($customer)->get(route('orders.index'))->assertOk();
        $this->actingAs($customer)->get(route('premium'))->assertOk();
        $this->actingAs($customer)->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee('Status Verifikasi Email');
        $this->actingAs($customer)->get(route('checkout.buy-now', [$perfume, 'quantity' => 1]))->assertOk();

        // Create pending subscription & order to render payment + detail views
        $sub = $customer->subscriptions()->create([
            'invoice'    => 'INV-SMOKE01',
            'plan'       => '1-bulan',
            'label'      => 'Premium 1 Bulan',
            'months'     => 1,
            'price'      => 29000,
            'status'     => Subscription::STATUS_PENDING,
            'expires_at' => now()->addHours(24),
        ]);
        $this->actingAs($customer)->get(route('premium.payment', $sub))->assertOk();

        $order = Order::create([
            'user_id'          => $customer->id,
            'order_number'     => 'ORD-SMOKE01',
            'recipient_name'   => $customer->name,
            'recipient_phone'  => '081234567890',
            'shipping_address' => 'Jl. Sudirman No. 1, Bandung',
            'total_amount'     => 4500000,
            'payment_status'   => Order::PAYMENT_PENDING,
            'order_status'     => Order::STATUS_PENDING_PAYMENT,
            'expires_at'       => now()->addHours(24),
        ]);
        OrderItem::create([
            'order_id'     => $order->id,
            'perfume_id'   => $perfume->id,
            'perfume_name' => $perfume->name,
            'unit_price'   => $perfume->price,
            'quantity'     => 1,
            'subtotal'     => $perfume->price,
        ]);

        $this->actingAs($customer)->get(route('orders.payment', $order))->assertOk();
        $this->actingAs($customer)->get(route('orders.show', $order))->assertOk();

        // Admin pages
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.perfumes.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.perfumes.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.perfumes.edit', $perfume))->assertOk();
        $this->actingAs($admin)->get(route('admin.orders.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.orders.show', $order))->assertOk();
        $this->actingAs($admin)->get(route('admin.orders.report'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.premium.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.premium.report'))->assertOk();
        $this->actingAs($admin)->get(route('admin.reviews.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.chats.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.email-logs.index'))->assertOk();
    }
}
