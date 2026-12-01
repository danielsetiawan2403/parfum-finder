<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Perfume;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    /**
     * MR-07: Halaman keranjang belanja customer.
     */
    public function index(Request $request)
    {
        if ($request->user()->isAdmin()) {
            return redirect()->route('admin.dashboard')
                ->with('warning', 'Keranjang belanja hanya tersedia untuk akun customer.');
        }

        $cart = $request->user()
            ->cart()
            ->with(['items' => fn ($q) => $q->with('perfume')->orderBy('id')])
            ->first();

        $items = $cart ? $cart->items->filter(fn (CartItem $item) => $item->perfume !== null)->values() : collect();
        $total = (int) $items->sum(fn (CartItem $item) => $item->subtotal());

        return view('cart.index', compact('cart', 'items', 'total'));
    }

    /**
     * MR-07: Tambah parfum ke keranjang.
     * Jika parfum sudah ada di keranjang, jumlahnya bertambah tanpa melebihi stok tersedia.
     */
    public function store(Request $request, Perfume $perfume): RedirectResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('perfumes.show', $perfume)
                ->with('warning', 'Admin tidak dapat membeli parfum melalui keranjang.');
        }

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
        ], [
            'quantity.required' => 'Jumlah wajib diisi.',
            'quantity.integer'  => 'Jumlah harus berupa angka bulat.',
            'quantity.min'      => 'Jumlah minimal 1.',
        ]);

        if ($perfume->price <= 0) {
            return back()->with('warning', 'Parfum ini belum memiliki harga sehingga belum dapat dibeli.');
        }

        if ($perfume->stock <= 0) {
            return back()->with('warning', "Stok {$perfume->name} sedang habis.");
        }

        $cart = Cart::firstOrCreate(['user_id' => $user->id]);

        $item = $cart->items()->where('perfume_id', $perfume->id)->first();
        $existingQty = $item ? (int) $item->quantity : 0;
        $requestedTotal = $existingQty + (int) $data['quantity'];

        if ($existingQty >= $perfume->stock) {
            return back()->with(
                'warning',
                "Jumlah \"{$perfume->name}\" di keranjang sudah mencapai batas stok tersedia ({$perfume->stock})."
            );
        }

        $capped = $requestedTotal > $perfume->stock;
        $finalQty = min($requestedTotal, $perfume->stock);

        if ($item) {
            $item->update(['quantity' => $finalQty]);
        } else {
            $cart->items()->create([
                'perfume_id' => $perfume->id,
                'quantity'   => $finalQty,
            ]);
        }

        $cart->touch();

        if ($capped) {
            return back()->with(
                'warning',
                "\"{$perfume->name}\" ditambahkan ke keranjang, tetapi jumlah disesuaikan ke batas stok tersedia ({$perfume->stock})."
            );
        }

        return back()->with(
            'success',
            "\"{$perfume->name}\" berhasil ditambahkan ke keranjang (total di keranjang: {$finalQty})."
        );
    }

    /**
     * MR-07: Ubah jumlah item di keranjang (tidak boleh melebihi stok).
     */
    public function update(Request $request, CartItem $cartItem): RedirectResponse
    {
        $user = $request->user();
        abort_unless($cartItem->cart && $cartItem->cart->user_id === $user->id, 404);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
        ], [
            'quantity.required' => 'Jumlah wajib diisi.',
            'quantity.integer'  => 'Jumlah harus berupa angka bulat.',
            'quantity.min'      => 'Jumlah minimal 1.',
        ]);

        $perfume = $cartItem->perfume;

        if (! $perfume || $perfume->stock <= 0) {
            return redirect()->route('cart.index')
                ->with('warning', 'Stok parfum ini sudah habis. Hapus item dari keranjang.');
        }

        if ((int) $data['quantity'] > $perfume->stock) {
            return redirect()->route('cart.index')
                ->with('warning', "Stok \"{$perfume->name}\" tersisa {$perfume->stock}. Jumlah tidak boleh melebihi stok.");
        }

        $cartItem->update(['quantity' => (int) $data['quantity']]);
        $cartItem->cart->touch();

        return redirect()->route('cart.index')
            ->with('success', "Jumlah \"{$perfume->name}\" diperbarui menjadi {$data['quantity']}.");
    }

    /**
     * MR-07: Hapus item dari keranjang.
     */
    public function destroy(Request $request, CartItem $cartItem): RedirectResponse
    {
        $user = $request->user();
        abort_unless($cartItem->cart && $cartItem->cart->user_id === $user->id, 404);

        $name = $cartItem->perfume?->name ?? 'Item';
        $cart = $cartItem->cart;
        $cartItem->delete();
        $cart->touch();

        return redirect()->route('cart.index')
            ->with('success', "\"{$name}\" dihapus dari keranjang.");
    }
}
