<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderStatusLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    private const PROOF_DIR = 'images/bukti-pembayaran';

    /**
     * MR-10: Daftar riwayat pesanan milik customer (paginated).
     */
    public function index(Request $request)
    {
        if ($request->user()->isAdmin()) {
            return redirect()->route('admin.orders.index');
        }

        Order::expireOverdue();

        $orders = $request->user()
            ->orders()
            ->with('items')
            ->latest('id')
            ->paginate(10);

        return view('orders.index', compact('orders'));
    }

    /**
     * MR-10: Halaman detail satu pesanan customer beserta status & rincian item.
     */
    public function show(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        $order->expireIfOverdue();
        $order->load(['items.perfume', 'verifier', 'statusLogs.admin']);

        return view('orders.show', compact('order'));
    }

    /**
     * MR-08: Halaman pembayaran QRIS simulasi untuk tagihan pesanan parfum.
     */
    public function payment(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        if ($order->expireIfOverdue() || $order->payment_status === Order::PAYMENT_EXPIRED) {
            return redirect()->route('orders.show', $order)
                ->with('warning', 'Tagihan pesanan ini sudah kedaluwarsa karena melewati batas waktu pembayaran.');
        }

        if ($order->payment_status !== Order::PAYMENT_PENDING) {
            return redirect()->route('orders.show', $order);
        }

        $order->load('items');

        return view('orders.payment', compact('order'));
    }

    /**
     * MR-08 & MR-01: Customer unggah bukti pembayaran pesanan -> status menjadi waiting_verification.
     */
    public function confirmPayment(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        if ($order->expireIfOverdue() || $order->payment_status === Order::PAYMENT_EXPIRED) {
            return redirect()->route('orders.show', $order)
                ->with('warning', 'Tagihan pesanan ini sudah kedaluwarsa.');
        }

        if ($order->payment_status !== Order::PAYMENT_PENDING) {
            return redirect()->route('orders.show', $order);
        }

        $request->validate([
            'payment_proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'payment_proof.required' => 'Unggah bukti pembayaran terlebih dahulu.',
            'payment_proof.image'    => 'Bukti pembayaran harus berupa file gambar.',
            'payment_proof.mimes'    => 'Format bukti pembayaran harus JPG, PNG, atau WEBP.',
            'payment_proof.max'      => 'Ukuran bukti pembayaran maksimal 2 MB.',
        ]);

        $proofPath = $this->storeProof($request->file('payment_proof'), $order->order_number);

        DB::transaction(function () use ($order, $proofPath) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->payment_status !== Order::PAYMENT_PENDING) {
                return;
            }

            $locked->update([
                'payment_status' => Order::PAYMENT_WAITING,
                'order_status'   => Order::STATUS_WAITING_VERIFICATION,
                'payment_proof'  => $proofPath,
            ]);

            OrderStatusLog::create([
                'order_id'    => $locked->id,
                'admin_id'    => null,
                'field'       => 'payment_status',
                'from_status' => Order::PAYMENT_PENDING,
                'to_status'   => Order::PAYMENT_WAITING,
                'note'        => 'Customer mengunggah bukti pembayaran.',
                'created_at'  => now(),
            ]);
        });

        return redirect()->route('orders.show', $order)
            ->with('success', 'Bukti pembayaran terkirim! Pesanan menunggu verifikasi admin.');
    }

    /**
     * Customer membatalkan pesanan yang masih pending (stok dikembalikan).
     */
    public function cancel(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        if ($order->payment_status !== Order::PAYMENT_PENDING) {
            return redirect()->route('orders.show', $order)
                ->with('warning', 'Hanya pesanan yang belum dibayar yang dapat dibatalkan.');
        }

        DB::transaction(function () use ($order, $request) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->payment_status !== Order::PAYMENT_PENDING) {
                return;
            }

            $locked->update([
                'payment_status' => Order::PAYMENT_CANCELLED,
                'order_status'   => Order::STATUS_CANCELLED,
            ]);

            OrderStatusLog::create([
                'order_id'    => $locked->id,
                'admin_id'    => null,
                'field'       => 'order_status',
                'from_status' => Order::STATUS_PENDING_PAYMENT,
                'to_status'   => Order::STATUS_CANCELLED,
                'note'        => 'Pesanan dibatalkan oleh customer sebelum pembayaran.',
                'created_at'  => now(),
            ]);

            $locked->restoreStock("Pembatalan pesanan {$locked->order_number} oleh customer", $request->user()->id);
        });

        return redirect()->route('orders.show', $order)
            ->with('success', 'Pesanan berhasil dibatalkan dan stok parfum telah dikembalikan.');
    }

    private function storeProof(UploadedFile $file, string $orderNumber): string
    {
        File::ensureDirectoryExists(public_path(self::PROOF_DIR));

        $filename = 'order-' . Str::slug($orderNumber) . '-' . Str::lower(Str::random(6)) . '.' . $file->extension();
        $file->move(public_path(self::PROOF_DIR), $filename);

        return self::PROOF_DIR . '/' . $filename;
    }
}
