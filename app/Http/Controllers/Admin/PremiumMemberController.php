<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PremiumMemberController extends Controller
{
    /**
     * Jumlah tagihan Premium yang menunggu verifikasi admin (MR-01).
     */
    public static function pendingVerificationCount(): int
    {
        return Subscription::where('status', Subscription::STATUS_WAITING)->count();
    }

    /**
     * Riwayat & verifikasi pembayaran langganan Premium.
     * Menampilkan yang menunggu verifikasi di paling atas agar segera ditindaklanjuti admin.
     */
    public function index(Request $request)
    {
        Subscription::expireOverdue();

        $q      = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $subscriptions = Subscription::query()
            ->with(['user', 'verifier'])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('invoice', 'like', "%{$q}%")
                      ->orWhereHas('user', fn ($u) => $u->withTrashed()
                          ->where('name', 'like', "%{$q}%")
                          ->orWhere('username', 'like', "%{$q}%")
                          ->orWhere('email', 'like', "%{$q}%"));
                });
            })
            ->when($status === 'menunggu', fn ($query) => $query->where('status', Subscription::STATUS_WAITING))
            ->when($status === 'aktif', fn ($query) => $query->verifiedPaid()->where('ends_at', '>', now()))
            ->when($status === 'berakhir', fn ($query) => $query->verifiedPaid()->where('ends_at', '<=', now()))
            ->when($status === 'ditolak', fn ($query) => $query->where('status', Subscription::STATUS_REJECTED))
            ->when($status === 'kedaluwarsa', fn ($query) => $query->where('status', Subscription::STATUS_EXPIRED))
            ->when($status === 'pending', fn ($query) => $query->where('status', Subscription::STATUS_PENDING))
            ->when($status === '', fn ($query) => $query->where('status', '!=', Subscription::STATUS_CANCELLED))
            ->orderByRaw("CASE WHEN status = 'waiting_verification' THEN 0 ELSE 1 END")
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $totalPendapatan = (int) Subscription::verifiedPaid()->sum('price');
        $totalAktif      = self::activeCount();
        $totalMenunggu   = self::pendingVerificationCount();

        return view('admin.premium.index', compact(
            'subscriptions', 'q', 'status', 'totalPendapatan', 'totalAktif', 'totalMenunggu'
        ));
    }

    /**
     * MR-01 & MR-04: Admin memverifikasi bukti pembayaran dan mengubah status menjadi paid.
     * Jika user masih memiliki langganan aktif, masa aktif baru diperpanjang dari tanggal berakhir sebelumnya.
     */
    public function verify(Request $request, Subscription $subscription): RedirectResponse
    {
        $note = trim((string) $request->input('note', '')) ?: null;

        $verified = DB::transaction(function () use ($request, $subscription, $note): ?Subscription {
            $locked = Subscription::whereKey($subscription->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== Subscription::STATUS_WAITING) {
                return null;
            }

            $now = now();

            // MR-04: Jika user masih punya langganan aktif, lanjutkan dari ends_at terakhir.
            $existingActive = Subscription::query()
                ->where('user_id', $locked->user_id)
                ->where('id', '!=', $locked->id)
                ->verifiedPaid()
                ->where('ends_at', '>', $now)
                ->latest('ends_at')
                ->first();

            $start = $existingActive ? $existingActive->ends_at->copy() : $now->copy();
            $end   = $start->copy()->addMonths((int) $locked->months);

            $locked->update([
                'status'            => Subscription::STATUS_PAID,
                'paid_at'           => $now,
                'starts_at'         => $start,
                'ends_at'           => $end,
                'verified_by'       => $request->user()->id,
                'verified_at'       => $now,
                'verification_note' => $note,
            ]);

            return $locked;
        });

        if (! $verified) {
            return back()->with('warning', 'Tagihan ini tidak sedang menunggu verifikasi.');
        }

        return back()->with(
            'success',
            "Pembayaran {$verified->invoice} berhasil diverifikasi (Paid). Premium aktif hingga "
            . $verified->ends_at->locale('id')->translatedFormat('j M Y') . '.'
        );
    }

    /**
     * MR-01: Admin menolak bukti pembayaran dengan alasan tercatat.
     */
    public function reject(Request $request, Subscription $subscription): RedirectResponse
    {
        if ($subscription->status !== Subscription::STATUS_WAITING) {
            return back()->with('warning', 'Tagihan ini tidak sedang menunggu verifikasi.');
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

        $subscription->update([
            'status'            => Subscription::STATUS_REJECTED,
            'verified_by'       => $request->user()->id,
            'verified_at'       => now(),
            'verification_note' => trim($validator->validated()['reason']),
        ]);

        return back()->with('success', "Pembayaran {$subscription->invoice} ditolak dan dicatat.");
    }

    /**
     * Laporan pendapatan langganan: HANYA menghitung transaksi paid yang sudah diverifikasi (MR-01).
     */
    public function report(Request $request)
    {
        $from = $this->parseDate($request->query('dari'));
        $to   = $this->parseDate($request->query('sampai'));

        if ($from && $to && $to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        $paid = Subscription::query()
            ->with(['user', 'verifier'])
            ->verifiedPaid()
            ->when($from, fn ($q) => $q->where('paid_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($q) => $q->where('paid_at', '<=', $to->copy()->endOfDay()))
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();

        $transactions = $paid->map(function (Subscription $s) {
            return (object) [
                'user_id'     => $s->user_id,
                'paid_at'     => $s->paid_at ?? $s->starts_at ?? $s->created_at,
                'invoice'     => $s->invoice,
                'name'        => $s->user?->name ?? '(akun tidak ditemukan)',
                'username'    => $s->user?->username,
                'deleted'     => (bool) $s->user?->trashed(),
                'label'       => $s->label,
                'months'      => (int) $s->months,
                'price'       => (int) $s->price,
                'starts_at'   => $s->starts_at,
                'ends_at'     => $s->ends_at,
                'active'      => $s->ends_at && $s->ends_at->isFuture(),
                'verifier'    => $s->verifier?->name ?? 'Sistem',
                'verified_at' => $s->verified_at,
            ];
        });

        $revenue = (int) $transactions->sum('price');
        $count   = $transactions->count();

        $summary = [
            'revenue'   => $revenue,
            'count'     => $count,
            'members'   => $transactions->pluck('user_id')->unique()->count(),
            'average'   => $count > 0 ? (int) round($revenue / $count) : 0,
            'activeNow' => self::activeCount(),
        ];

        $byPlan = $transactions
            ->groupBy('label')
            ->map(fn ($group, $label) => (object) [
                'label'   => $label,
                'months'  => $group->first()->months,
                'count'   => $group->count(),
                'revenue' => (int) $group->sum('price'),
            ])
            ->sortBy('months')
            ->values();

        $byMonth = $transactions
            ->groupBy(fn ($t) => $t->paid_at->format('Y-m'))
            ->map(fn ($group, $ym) => (object) [
                'label'   => Carbon::createFromFormat('Y-m-d', $ym . '-01')->locale('id')->translatedFormat('F Y'),
                'count'   => $group->count(),
                'revenue' => (int) $group->sum('price'),
            ])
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

        return view('admin.premium.report', [
            'transactions' => $transactions,
            'summary'      => $summary,
            'byPlan'       => $byPlan,
            'byMonth'      => $byMonth,
            'periodLabel'  => $periodLabel,
            'presets'      => $presets,
            'from'         => $from,
            'to'           => $to,
            'printedAt'    => $now,
            'printedBy'    => $request->user()->name,
        ]);
    }

    /**
     * Jumlah user dengan langganan aktif terverifikasi (dipakai juga di dashboard).
     */
    public static function activeCount(): int
    {
        return Subscription::verifiedPaid()
            ->where('ends_at', '>', now())
            ->whereIn('user_id', User::query()->select('id'))
            ->distinct('user_id')
            ->count('user_id');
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
