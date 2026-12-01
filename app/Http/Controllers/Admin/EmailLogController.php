<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Services\EmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailLogController extends Controller
{
    public static function failedCount(): int
    {
        return EmailLog::where('status', EmailLog::STATUS_FAILED)->count();
    }

    /**
     * MR-13: Daftar log pengiriman email dengan filter status & jenis, serta tombol kirim ulang.
     */
    public function index(Request $request)
    {
        $q      = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $type   = (string) $request->query('type', '');

        $logs = EmailLog::query()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('recipient_email', 'like', "%{$q}%")
                      ->orWhere('recipient_name', 'like', "%{$q}%")
                      ->orWhere('subject', 'like', "%{$q}%");
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $summary = [
            'total'   => EmailLog::count(),
            'sent'    => EmailLog::where('status', EmailLog::STATUS_SENT)->count(),
            'failed'  => EmailLog::where('status', EmailLog::STATUS_FAILED)->count(),
            'skipped' => EmailLog::where('status', EmailLog::STATUS_SKIPPED)->count(),
        ];

        return view('admin.email-logs.index', compact('logs', 'q', 'status', 'type', 'summary'));
    }

    /**
     * MR-13: Percobaan kirim ulang oleh admin untuk email yang gagal.
     */
    public function retry(EmailLog $emailLog, EmailService $emailService): RedirectResponse
    {
        if ($emailLog->status !== EmailLog::STATUS_FAILED) {
            return back()->with('warning', 'Hanya email berstatus gagal yang dapat dikirim ulang.');
        }

        $result = $emailService->retry($emailLog);

        if ($result->status === EmailLog::STATUS_SENT) {
            return back()->with('success', "Email ke {$result->recipient_email} berhasil dikirim ulang (percobaan ke-{$result->attempts}).");
        }

        return back()->with('error', "Pengiriman ulang ke {$result->recipient_email} masih gagal: {$result->error_message}");
    }
}
