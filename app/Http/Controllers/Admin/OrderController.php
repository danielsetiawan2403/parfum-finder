<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public static function pendingVerificationCount(): int
    {
        return Order::where('payment_status', Order::PAYMENT_WAITING)->count();
    }

    /**
     * MR-09: Daftar pesanan parfum + filter + ringkasan penjualan terverifikasi.
     */
    public function index(Request $request)
    {
        Order::expireOverdue();

        $q             = trim((string) $request->query('q', ''));
        $paymentStatus = (string) $request->query('pembayaran', '');
        $orderStatus   = (string) $request->query('status', '');

        $orders = Order::query()
            ->with(['user', 'items', 'verifier'])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('order_number', 'like', "%{$q}%")
                      ->orWhere('recipient_name', 'like', "%{$q}%")
                      ->orWhereHas('user', fn ($u) => $u->withTrashed()
                          ->where('name', 'like', "%{$q}%")
                          ->orWhere('username', 'like', "%{$q}%")
                          ->orWhere('email', 'like', "%{$q}%"));
                });
            })
            ->when($paymentStatus !== '', fn ($query) => $query->where('payment_status', $paymentStatus))
            ->when($orderStatus !== '', fn ($query) => $query->where('order_status', $orderStatus))
            ->orderByRaw("CASE WHEN payment_status = 'waiting_verification' THEN 0 ELSE 1 END")
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $summary = [
            'waiting'     => self::pendingVerificationCount(),
            'processing'  => Order::where('order_status', Order::STATUS_PROCESSING)->count(),
            'paidCount'   => Order::verifiedPaid()->count(),
            'paidRevenue' => (int) Order::verifiedPaid()->sum('total_amount'),
        ];

        return view('admin.orders.index', compact(
            'orders', 'q', 'paymentStatus', 'orderStatus', 'summary'
        ));
    }

    /**
     * MR-09: Detail pesanan, bukti pembayaran, aksi verifikasi/status, dan audit log.
     */
    public function show(Order $order)
    {
        $order->expireIfOverdue();
        $order->load(['user', 'items.perfume', 'verifier', 'statusUpdater', 'statusLogs.admin']);

        return view('admin.orders.show', compact('order'));
    }

    /**
     * MR-09 & MR-01: Admin memverifikasi bukti pembayaran pesanan -> paid & status diproses.
     */
    public function verifyPayment(Request $request, Order $order): RedirectResponse
    {
        $note = trim((string) $request->input('note', '')) ?: null;

        $verified = DB::transaction(function () use ($request, $order, $note): bool {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->payment_status !== Order::PAYMENT_WAITING) {
                return false;
            }

            $now = now();
            $fromPayment = $locked->payment_status;
            $fromOrder   = $locked->order_status;

            $locked->update([
                'payment_status'    => Order::PAYMENT_PAID,
                'order_status'      => Order::STATUS_PROCESSING,
                'paid_at'           => $now,
                'verified_by'       => $request->user()->id,
                'verified_at'       => $now,
                'verification_note' => $note,
                'status_updated_by' => $request->user()->id,
                'status_updated_at' => $now,
            ]);

            OrderStatusLog::create([
                'order_id'    => $locked->id,
                'admin_id'    => $request->user()->id,
                'field'       => 'payment_status',
                'from_status' => $fromPayment,
                'to_status'   => Order::PAYMENT_PAID,
                'note'        => $note ?: 'Pembayaran diverifikasi admin.',
                'created_at'  => $now,
            ]);

            OrderStatusLog::create([
                'order_id'    => $locked->id,
                'admin_id'    => $request->user()->id,
                'field'       => 'order_status',
                'from_status' => $fromOrder,
                'to_status'   => Order::STATUS_PROCESSING,
                'note'        => 'Pesanan mulai diproses setelah pembayaran diverifikasi.',
                'created_at'  => $now,
            ]);

            return true;
        });

        if (! $verified) {
            return back()->with('warning', 'Pesanan ini tidak sedang menunggu verifikasi pembayaran.');
        }

        return back()->with('success', "Pembayaran pesanan {$order->order_number} berhasil diverifikasi (Paid). Pesanan sekarang Diproses.");
    }

    /**
     * MR-09 & MR-01: Admin menolak bukti pembayaran pesanan -> rejected, dibatalkan, stok dikembalikan.
     */
    public function rejectPayment(Request $request, Order $order): RedirectResponse
    {
        if ($order->payment_status !== Order::PAYMENT_WAITING) {
            return back()->with('warning', 'Pesanan ini tidak sedang menunggu verifikasi pembayaran.');
        }

        $validator = Validator::make($request->all(), [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan penolakan wajib diisi.',
            'reason.min'      => 'Alasan penolakan minimal 5 karakter.',
            'reason.max'      => 'Alasan penolakan maksimal 500 karakter.',
        ]);

        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $reason = trim($validator->validated()['reason']);

        DB::transaction(function () use ($request, $order, $reason) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->payment_status !== Order::PAYMENT_WAITING) {
                return;
            }

            $now = now();
            $fromPayment = $locked->payment_status;
            $fromOrder   = $locked->order_status;

            $locked->update([
                'payment_status'    => Order::PAYMENT_REJECTED,
                'order_status'      => Order::STATUS_CANCELLED,
                'verified_by'       => $request->user()->id,
                'verified_at'       => $now,
                'verification_note' => $reason,
                'status_updated_by' => $request->user()->id,
                'status_updated_at' => $now,
            ]);

            OrderStatusLog::create([
                'order_id'    => $locked->id,
                'admin_id'    => $request->user()->id,
                'field'       => 'payment_status',
                'from_status' => $fromPayment,
                'to_status'   => Order::PAYMENT_REJECTED,
                'note'        => $reason,
                'created_at'  => $now,
            ]);

            OrderStatusLog::create([
                'order_id'    => $locked->id,
                'admin_id'    => $request->user()->id,
                'field'       => 'order_status',
                'from_status' => $fromOrder,
                'to_status'   => Order::STATUS_CANCELLED,
                'note'        => 'Pesanan dibatalkan karena bukti pembayaran ditolak.',
                'created_at'  => $now,
            ]);

            $locked->restoreStock(
                "Pengembalian stok pesanan {$locked->order_number} (pembayaran ditolak admin)",
                $request->user()->id,
            );
        });

        return back()->with('success', "Pembayaran pesanan {$order->order_number} ditolak dan stok telah dikembalikan.");
    }

    /**
     * MR-09: Admin mengubah status pemenuhan pesanan (diproses -> dikirim -> selesai) dengan pencatatan audit.
     */
    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        if ($order->payment_status !== Order::PAYMENT_PAID || $order->verified_at === null) {
            return back()->with('warning', 'Status pesanan hanya dapat diubah setelah pembayaran terverifikasi (Paid).');
        }

        $data = $request->validate([
            'order_status' => ['required', Rule::in(array_keys(Order::FULFILLMENT_STATUSES))],
            'note'         => ['nullable', 'string', 'max:500'],
        ], [
            'order_status.required' => 'Pilih status pesanan.',
            'order_status.in'       => 'Status pesanan tidak valid.',
        ]);

        $fromStatus = $order->order_status;
        $toStatus   = $data['order_status'];
        $note       = filled($data['note'] ?? null) ? trim($data['note']) : null;

        if ($fromStatus === $toStatus && ! $note) {
            return back()->with('warning', 'Status pesanan sudah berada pada status tersebut.');
        }

        DB::transaction(function () use ($request, $order, $fromStatus, $toStatus, $note) {
            $now = now();

            $order->update([
                'order_status'      => $toStatus,
                'status_updated_by' => $request->user()->id,
                'status_updated_at' => $now,
            ]);

            OrderStatusLog::create([
                'order_id'    => $order->id,
                'admin_id'    => $request->user()->id,
                'field'       => 'order_status',
                'from_status' => $fromStatus,
                'to_status'   => $toStatus,
                'note'        => $note,
                'created_at'  => $now,
            ]);
        });

        return back()->with('success', "Status pesanan {$order->order_number} diperbarui menjadi " . Order::FULFILLMENT_STATUSES[$toStatus] . '.');
    }

    /**
     * MR-08 & MR-09: Laporan penjualan parfum siap cetak — HANYA menghitung pesanan berstatus paid terverifikasi.
     */
    public function report(Request $request)
    {
        $from = $this->parseDate($request->query('dari'));
        $to   = $this->parseDate($request->query('sampai'));

        if ($from && $to && $to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        $paid = Order::query()
            ->with(['user', 'items', 'verifier'])
            ->verifiedPaid()
            ->when($from, fn ($q) => $q->where('paid_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($q) => $q->where('paid_at', '<=', $to->copy()->endOfDay()))
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();

        $revenue    = (int) $paid->sum('total_amount');
        $count      = $paid->count();
        $totalUnits = (int) $paid->sum(fn (Order $o) => $o->items->sum('quantity'));

        $summary = [
            'revenue'    => $revenue,
            'count'      => $count,
            'buyers'     => $paid->pluck('user_id')->unique()->count(),
            'totalUnits' => $totalUnits,
            'average'    => $count > 0 ? (int) round($revenue / $count) : 0,
        ];

        $byPerfume = $paid
            ->flatMap(fn (Order $o) => $o->items)
            ->groupBy('perfume_name')
            ->map(fn ($group, $name) => (object) [
                'name'     => $name,
                'quantity' => (int) $group->sum('quantity'),
                'revenue'  => (int) $group->sum('subtotal'),
            ])
            ->sortByDesc('revenue')
            ->values();

        $fmt = fn (Carbon $d) => $d->copy()->locale('id')->translatedFormat('j F Y');

        $periodLabel = match (true) {
            $from && $to => $fmt($from) . ' sampai ' . $fmt($to),
            (bool) $from => 'Mulai ' . $fmt($from),
            (bool) $to   => 'Sampai ' . $fmt($to),
            default      => 'Semua periode',
        };

        $now     = now();
        $lastMon = $now->copy()->subMonthNoOverflow();
        $presets = [
            'Semua periode' => [],
            'Bulan ini'     => [
                'dari'   => $now->copy()->startOfMonth()->toDateString(),
                'sampai' => $now->copy()->endOfMonth()->toDateString(),
            ],
            'Bulan lalu'    => [
                'dari'   => $lastMon->copy()->startOfMonth()->toDateString(),
                'sampai' => $lastMon->copy()->endOfMonth()->toDateString(),
            ],
            'Tahun ini'     => [
                'dari'   => $now->copy()->startOfYear()->toDateString(),
                'sampai' => $now->copy()->endOfYear()->toDateString(),
            ],
        ];

        return view('admin.orders.report', [
            'orders'      => $paid,
            'summary'     => $summary,
            'byPerfume'   => $byPerfume,
            'periodLabel' => $periodLabel,
            'presets'     => $presets,
            'from'        => $from,
            'to'          => $to,
            'printedAt'   => $now,
            'printedBy'   => $request->user()->name,
        ]);
    }

    private function parseDate(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date->startOfDay();
    }
}
