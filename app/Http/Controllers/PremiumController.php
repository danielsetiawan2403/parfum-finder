<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PremiumController extends Controller
{
    private const PROOF_DIR = 'images/bukti-pembayaran';

    /**
     * Halaman Premium:
     * - Jika sudah Premium: tampilkan status aktif + opsi perpanjangan (MR-04).
     * - Jika belum Premium: tampilkan pilihan paket + status tagihan menunggu verifikasi bila ada (MR-01).
     */
    public function index(Request $request)
    {
        Subscription::expireOverdue();

        $user = $request->user();
        $user->clearPremiumCache();

        $waitingSubscription = $user->subscriptions()
            ->where('status', Subscription::STATUS_WAITING)
            ->latest('id')
            ->first();

        $pendingSubscription = $user->subscriptions()
            ->where('status', Subscription::STATUS_PENDING)
            ->latest('id')
            ->first();

        $latestRejected = $user->subscriptions()
            ->where('status', Subscription::STATUS_REJECTED)
            ->latest('id')
            ->first();

        if ($user->isPremium()) {
            return view('premium.status', [
                'subscription'        => $user->activeSubscription(),
                'plans'               => Subscription::PLANS,
                'expiringSoon'        => $user->isPremiumExpiringSoon(),
                'waitingSubscription' => $waitingSubscription,
                'pendingSubscription' => $pendingSubscription,
                'latestRejected'      => $latestRejected,
            ]);
        }

        return view('premium.index', [
            'plans'               => Subscription::PLANS,
            'waitingSubscription' => $waitingSubscription,
            'pendingSubscription' => $pendingSubscription,
            'latestRejected'      => $latestRejected,
        ]);
    }

    /**
     * Klik "Upgrade Sekarang" atau "Perpanjang Langganan":
     * Buat tagihan pending dengan batas waktu pembayaran (MR-04).
     */
    public function checkout(Request $request): RedirectResponse
    {
        Subscription::expireOverdue();

        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('premium')
                ->with('warning', 'Akun admin sudah memiliki akses Premium tanpa batas waktu.');
        }

        // Cegah menumpuk beberapa tagihan menunggu verifikasi sekaligus.
        $hasWaiting = $user->subscriptions()
            ->where('status', Subscription::STATUS_WAITING)
            ->exists();

        if ($hasWaiting) {
            return redirect()->route('premium')
                ->with('warning', 'Kamu masih memiliki tagihan Premium yang menunggu verifikasi admin.');
        }

        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(Subscription::PLANS))],
        ], [
            'plan.required' => 'Pilih salah satu paket terlebih dahulu.',
            'plan.in'       => 'Paket yang dipilih tidak valid.',
        ]);

        $plan = Subscription::PLANS[$data['plan']];

        // Tagihan lama yang masih pending dibatalkan agar tidak menumpuk.
        $user->subscriptions()
            ->where('status', Subscription::STATUS_PENDING)
            ->update(['status' => Subscription::STATUS_CANCELLED]);

        $subscription = $user->subscriptions()->create([
            'invoice'    => 'INV-' . strtoupper(Str::random(8)),
            'plan'       => $data['plan'],
            'label'      => 'Premium ' . $plan['label'],
            'months'     => $plan['months'],
            'price'      => $plan['price'],
            'status'     => Subscription::STATUS_PENDING,
            'expires_at' => now()->addHours(Subscription::PAYMENT_WINDOW_HOURS),
        ]);

        return redirect()->route('premium.payment', $subscription);
    }

    /**
     * Halaman pembayaran QRIS simulasi + unggah bukti pembayaran.
     */
    public function payment(Request $request, Subscription $subscription)
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);

        if ($subscription->expireIfOverdue() || $subscription->status === Subscription::STATUS_EXPIRED) {
            return redirect()->route('premium')
                ->with('warning', 'Tagihan ' . $subscription->invoice . ' sudah kedaluwarsa karena melewati batas waktu pembayaran.');
        }

        if ($subscription->status !== Subscription::STATUS_PENDING) {
            return redirect()->route('premium');
        }

        return view('premium.payment', compact('subscription'));
    }

    /**
     * MR-01: Klik "Konfirmasi Sudah Bayar" dengan unggah bukti pembayaran.
     * Status berubah menjadi waiting_verification (BUKAN paid). Premium baru aktif setelah diverifikasi admin.
     */
    public function confirm(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);

        if ($subscription->expireIfOverdue() || $subscription->status === Subscription::STATUS_EXPIRED) {
            return redirect()->route('premium')
                ->with('warning', 'Tagihan ' . $subscription->invoice . ' sudah kedaluwarsa. Silakan buat tagihan baru.');
        }

        if ($subscription->status !== Subscription::STATUS_PENDING) {
            return redirect()->route('premium');
        }

        $request->validate([
            'payment_proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'payment_proof.required' => 'Unggah bukti pembayaran terlebih dahulu.',
            'payment_proof.image'    => 'Bukti pembayaran harus berupa file gambar.',
            'payment_proof.mimes'    => 'Format bukti pembayaran harus JPG, PNG, atau WEBP.',
            'payment_proof.max'      => 'Ukuran bukti pembayaran maksimal 2 MB.',
        ]);

        $proofPath = $this->storeProof($request->file('payment_proof'), $subscription->invoice);

        $subscription->update([
            'status'        => Subscription::STATUS_WAITING,
            'payment_proof' => $proofPath,
        ]);

        return redirect()->route('premium')
            ->with('success', 'Konfirmasi pembayaran diterima! Tagihan ' . $subscription->invoice . ' berstatus Menunggu Verifikasi Admin. Akses Premium akan aktif setelah diverifikasi.');
    }

    /**
     * Klik "Ganti Paket atau Batalkan".
     */
    public function cancel(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 404);

        if ($subscription->status === Subscription::STATUS_PENDING) {
            $subscription->update(['status' => Subscription::STATUS_CANCELLED]);
        }

        return redirect()->route('premium');
    }

    private function storeProof(UploadedFile $file, string $invoice): string
    {
        File::ensureDirectoryExists(public_path(self::PROOF_DIR));

        $filename = 'premium-' . Str::slug($invoice) . '-' . Str::lower(Str::random(6)) . '.' . $file->extension();
        $file->move(public_path(self::PROOF_DIR), $filename);

        return self::PROOF_DIR . '/' . $filename;
    }
}
