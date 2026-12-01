<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Perfume;
use App\Models\StockLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CheckoutController extends Controller
{
    /**
     * MR-08: Halaman checkout dari Keranjang.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard')
                ->with('warning', 'Checkout hanya tersedia untuk akun customer.');
        }

        $cart = $user->cart()->with('items.perfume')->first();
        $items = $cart ? $cart->items->filter(fn ($item) => $item->perfume !== null)->values() : collect();

        if ($items->isEmpty()) {
            return redirect()->route('cart.index')
                ->with('warning', 'Keranjang belanjamu masih kosong.');
        }

        $checkoutItems = $items->map(fn ($item) => (object) [
            'perfume'  => $item->perfume,
            'quantity' => (int) $item->quantity,
            'subtotal' => (int) $item->perfume->price * (int) $item->quantity,
        ]);

        $total = (int) $checkoutItems->sum('subtotal');

        return view('checkout.index', [
            'mode'          => 'cart',
            'checkoutItems' => $checkoutItems,
            'total'         => $total,
            'directPerfume' => null,
            'directQty'     => null,
        ]);
    }

    /**
     * MR-08: Halaman checkout langsung lewat tombol "Beli Sekarang" di halaman Detail Parfum.
     */
    public function buyNow(Request $request, Perfume $perfume)
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('perfumes.show', $perfume)
                ->with('warning', 'Checkout hanya tersedia untuk akun customer.');
        }

        $quantity = max(1, (int) $request->query('quantity', $request->input('quantity', 1)));

        if ($perfume->price <= 0) {
            return redirect()->route('perfumes.show', $perfume)
                ->with('warning', 'Parfum ini belum memiliki harga sehingga belum dapat dibeli.');
        }

        if ($perfume->stock < $quantity) {
            return redirect()->route('perfumes.show', $perfume)
                ->with('warning', "Stok \"{$perfume->name}\" tidak mencukupi (tersisa {$perfume->stock}).");
        }

        $checkoutItems = collect([
            (object) [
                'perfume'  => $perfume,
                'quantity' => $quantity,
                'subtotal' => (int) $perfume->price * $quantity,
            ],
        ]);

        return view('checkout.index', [
            'mode'          => 'direct',
            'checkoutItems' => $checkoutItems,
            'total'         => (int) $perfume->price * $quantity,
            'directPerfume' => $perfume,
            'directQty'     => $quantity,
        ]);
    }

    /**
     * MR-08: Proses simpan pesanan, cek stok ulang dengan lockForUpdate(), kurangi stok tepat sekali,
     * salin harga saat transaksi, buat tagihan berbatas waktu, dan kosongkan keranjang jika dari keranjang.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard')
                ->with('warning', 'Checkout hanya tersedia untuk akun customer.');
        }

        $data = $request->validate([
            'mode'             => ['required', 'in:cart,direct'],
            'perfume_id'       => ['required_if:mode,direct', 'nullable', 'integer', 'exists:perfumes,id'],
            'quantity'         => ['required_if:mode,direct', 'nullable', 'integer', 'min:1'],
            'recipient_name'   => ['required', 'string', 'max:255'],
            'recipient_phone'  => ['required', 'string', 'min:8', 'max:30'],
            'shipping_address' => ['required', 'string', 'min:10', 'max:1000'],
            'shipping_notes'   => ['nullable', 'string', 'max:500'],
        ], [
            'recipient_name.required'   => 'Nama penerima wajib diisi.',
            'recipient_phone.required'  => 'Nomor telepon penerima wajib diisi.',
            'recipient_phone.min'       => 'Nomor telepon minimal 8 karakter.',
            'shipping_address.required' => 'Alamat pengiriman lengkap wajib diisi.',
            'shipping_address.min'      => 'Alamat pengiriman minimal 10 karakter.',
        ]);

        try {
            $order = DB::transaction(function () use ($user, $data): Order {
                $requested = [];
                $cart = null;

                if ($data['mode'] === 'direct') {
                    $requested[(int) $data['perfume_id']] = (int) $data['quantity'];
                } else {
                    $cart = $user->cart()->with('items')->lockForUpdate()->first();

                    if (! $cart || $cart->items->isEmpty()) {
                        throw new RuntimeException('Keranjang belanjamu kosong.');
                    }

                    foreach ($cart->items as $item) {
                        $requested[(int) $item->perfume_id] = (int) $item->quantity;
                    }
                }

                // Kunci baris parfum secara terurut untuk mencegah race condition & deadlock (Bagian 5.4).
                $perfumeIds = array_keys($requested);
                sort($perfumeIds);

                $perfumes = Perfume::query()
                    ->whereIn('id', $perfumeIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                $lineItems = [];
                $totalAmount = 0;

                foreach ($requested as $perfumeId => $qty) {
                    $perfume = $perfumes->get($perfumeId);

                    if (! $perfume) {
                        throw new RuntimeException('Salah satu parfum sudah tidak tersedia di katalog.');
                    }

                    if ($perfume->price <= 0) {
                        throw new RuntimeException("Parfum \"{$perfume->name}\" belum memiliki harga valid.");
                    }

                    if ($qty < 1 || $perfume->stock < $qty) {
                        throw new RuntimeException(
                            "Stok \"{$perfume->name}\" tidak mencukupi (diminta {$qty}, tersisa {$perfume->stock})."
                        );
                    }

                    $unitPrice = (int) $perfume->price;
                    $subtotal = $unitPrice * $qty;
                    $totalAmount += $subtotal;

                    $lineItems[] = [
                        'perfume'    => $perfume,
                        'quantity'   => $qty,
                        'unit_price' => $unitPrice,
                        'subtotal'   => $subtotal,
                    ];
                }

                $orderNumber = 'ORD-' . strtoupper(Str::random(8));

                $order = Order::create([
                    'user_id'          => $user->id,
                    'order_number'     => $orderNumber,
                    'recipient_name'   => trim($data['recipient_name']),
                    'recipient_phone'  => trim($data['recipient_phone']),
                    'shipping_address' => trim($data['shipping_address']),
                    'shipping_notes'   => filled($data['shipping_notes'] ?? null) ? trim($data['shipping_notes']) : null,
                    'total_amount'     => $totalAmount,
                    'payment_status'   => Order::PAYMENT_PENDING,
                    'order_status'     => Order::STATUS_PENDING_PAYMENT,
                    'expires_at'       => now()->addHours(Order::PAYMENT_WINDOW_HOURS),
                ]);

                foreach ($lineItems as $line) {
                    /** @var Perfume $perfume */
                    $perfume = $line['perfume'];
                    $qty = $line['quantity'];

                    // Salin nama dan harga saat transaksi (Aturan bisnis #2).
                    OrderItem::create([
                        'order_id'     => $order->id,
                        'perfume_id'   => $perfume->id,
                        'perfume_name' => $perfume->name,
                        'unit_price'   => $line['unit_price'],
                        'quantity'     => $qty,
                        'subtotal'     => $line['subtotal'],
                    ]);

                    // Kurangi stok tepat sekali per pesanan dan catat log stok.
                    $before = (int) $perfume->stock;
                    $after = $before - $qty;

                    $perfume->update(['stock' => $after]);

                    StockLog::create([
                        'perfume_id'   => $perfume->id,
                        'user_id'      => $user->id,
                        'change'       => -$qty,
                        'stock_before' => $before,
                        'stock_after'  => $after,
                        'reason'       => "Pesanan {$order->order_number}",
                        'created_at'   => now(),
                    ]);
                }

                OrderStatusLog::create([
                    'order_id'    => $order->id,
                    'admin_id'    => null,
                    'field'       => 'order_status',
                    'from_status' => null,
                    'to_status'   => Order::STATUS_PENDING_PAYMENT,
                    'note'        => 'Pesanan dibuat oleh customer.',
                    'created_at'  => now(),
                ]);

                // Aturan bisnis #5: Keranjang dikosongkan setelah checkout berhasil.
                if ($cart) {
                    $cart->items()->delete();
                    $cart->touch();
                }

                return $order;
            });
        } catch (RuntimeException $e) {
            return back()->withInput()->with('warning', $e->getMessage());
        }

        return redirect()->route('orders.payment', $order)
            ->with('success', "Pesanan {$order->order_number} berhasil dibuat! Silakan selesaikan pembayaran sebelum batas waktu.");
    }
}
