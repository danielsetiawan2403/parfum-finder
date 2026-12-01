<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Review;
use App\Models\User;
use App\Services\EmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    /**
     * Daftar customer + pencarian + filter status akun (aktif, nonaktif, terhapus, semua).
     * MR-12: Admin dapat melihat akun yang dinonaktifkan maupun yang terhapus (soft delete) untuk dipulihkan.
     */
    public function index(Request $request)
    {
        $q      = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'aktif');

        if (! in_array($status, ['aktif', 'nonaktif', 'terhapus', 'semua'], true)) {
            $status = 'aktif';
        }

        $query = match ($status) {
            'terhapus' => User::onlyTrashed(),
            'semua'    => User::withTrashed(),
            default    => User::query(),
        };

        $users = $query
            ->where('role', '!=', 'admin')
            ->when($status === 'aktif', fn ($builder) => $builder->where('is_active', true))
            ->when($status === 'nonaktif', fn ($builder) => $builder->where('is_active', false))
            ->when($q !== '', function ($builder) use ($q) {
                $builder->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")
                      ->orWhere('username', 'like', "%{$q}%")
                      ->orWhere('email', 'like', "%{$q}%");
                });
            })
            ->with(['subscriptions' => fn ($s) => $s
                ->verifiedPaid()
                ->where('ends_at', '>', now())
                ->orderByDesc('ends_at')])
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        $counts = [
            'aktif'    => User::where('role', '!=', 'admin')->where('is_active', true)->count(),
            'nonaktif' => User::where('role', '!=', 'admin')->where('is_active', false)->count(),
            'terhapus' => User::onlyTrashed()->where('role', '!=', 'admin')->count(),
        ];

        return view('admin.users.index', compact('users', 'q', 'status', 'counts'));
    }

    /**
     * MR-12: Nonaktifkan akun customer sementara (bisa diaktifkan kembali kapan saja).
     */
    public function deactivate(Request $request, User $user): RedirectResponse
    {
        abort_if(
            $user->role === 'admin' || $user->is($request->user()),
            403,
            'Akun admin tidak bisa dinonaktifkan dari halaman ini.'
        );

        $validator = Validator::make($request->all(), [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan penonaktifan wajib diisi.',
            'reason.min'      => 'Alasan penonaktifan minimal 5 karakter.',
            'reason.max'      => 'Alasan penonaktifan maksimal 500 karakter.',
        ]);

        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $user->is_active = false;
        $user->deactivated_at = now();
        $user->deactivation_reason = trim($validator->validated()['reason']);
        $user->save();

        return back()->with('success', "Akun \"{$user->name}\" berhasil dinonaktifkan sementara.");
    }

    /**
     * MR-12: Aktifkan kembali akun customer yang sebelumnya dinonaktifkan sementara.
     */
    public function activate(Request $request, User $user): RedirectResponse
    {
        abort_if($user->role === 'admin', 403);

        $user->is_active = true;
        $user->deactivated_at = null;
        $user->deactivation_reason = null;
        $user->save();

        return back()->with('success', "Akun \"{$user->name}\" berhasil diaktifkan kembali.");
    }

    /**
     * MR-12: Pulihkan akun yang terhapus (soft delete).
     */
    public function restore(int $id): RedirectResponse
    {
        $user = User::onlyTrashed()
            ->where('role', '!=', 'admin')
            ->findOrFail($id);

        $user->restore();
        $user->deletion_reason = null;
        $user->is_active = true;
        $user->deactivated_at = null;
        $user->deactivation_reason = null;
        $user->save();

        return redirect()->route('admin.users.index', ['status' => 'aktif'])
            ->with('success', "Akun \"{$user->name}\" berhasil dipulihkan dan dapat login kembali.");
    }

    /**
     * Hapus akun customer (soft delete): wajib alasan, email dikirim lewat EmailService
     * hanya jika email user sudah terverifikasi (MR-02) dan dicatat di Log Email (MR-13).
     */
    public function destroy(Request $request, User $user, EmailService $emailService): RedirectResponse
    {
        abort_if(
            $user->role === 'admin' || $user->is($request->user()),
            403,
            'Akun admin tidak bisa dihapus dari halaman ini.'
        );

        $validator = Validator::make($request->all(), [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan penghapusan wajib diisi.',
            'reason.min'      => 'Alasan penghapusan minimal 5 karakter.',
            'reason.max'      => 'Alasan penghapusan maksimal 500 karakter.',
        ]);

        if ($validator->fails()) {
            return back()->with('error', $validator->errors()->first());
        }

        $reason = trim($validator->validated()['reason']);
        $name   = $user->name;
        $email  = $user->email;

        // Ulasan dan riwayat chat dihapus. Akunnya sendiri hanya ditandai terhapus (soft delete),
        // jadi riwayat pembayaran & pesanan tetap utuh dan total pendapatan tidak berubah.
        DB::transaction(function () use ($user, $reason) {
            Review::where('user_id', $user->id)->delete();
            $user->chatMessages()->delete();

            $user->deletion_reason = $reason;
            $user->save();
            $user->delete();
        });

        // MR-02 & MR-13: Kirim pemberitahuan via layanan terpusat (otomatis cek verifikasi & catat log).
        $log = $emailService->sendAccountDeletedEmail($user, $reason);

        if ($log->status === EmailLog::STATUS_SKIPPED) {
            return redirect()->route('admin.users.index')->with(
                'warning',
                "Akun \"{$name}\" sudah dihapus. Email pemberitahuan tidak dikirim karena alamat {$email} belum terverifikasi (dicatat di Log Email)."
            );
        }

        if ($log->status === EmailLog::STATUS_FAILED) {
            return redirect()->route('admin.users.index')->with(
                'warning',
                "Akun \"{$name}\" sudah dihapus, tetapi email ke {$email} gagal dikirim. Kegagalan dicatat di menu Log Email dan dapat dikirim ulang."
            );
        }

        $mailer = config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            return redirect()->route('admin.users.index')->with(
                'warning',
                "Akun \"{$name}\" sudah dihapus. Email tercatat di Log Email (MAIL_MAILER masih \"{$mailer}\")."
            );
        }

        return redirect()->route('admin.users.index')->with(
            'success',
            "Akun \"{$name}\" dihapus dan email alasan penghapusan dikirim ke {$email}."
        );
    }
}
