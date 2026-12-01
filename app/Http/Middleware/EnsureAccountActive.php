<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    /**
     * MR-12: Jika akun user dinonaktifkan sementara atau dihapus saat masih login,
     * segera keluarkan sesi dan arahkan ke halaman login dengan keterangan.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($user->trashed() || ! $user->isActive()) {
            $isDeleted = $user->trashed();
            $reason = $isDeleted
                ? ($user->deletion_reason ?: 'Tidak ada alasan yang dicatat.')
                : ($user->deactivation_reason ?: 'Akun kamu sedang dinonaktifkan sementara oleh admin.');

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $isDeleted ? 'Akun ini telah dihapus.' : 'Akun ini sedang dinonaktifkan.',
                ], 403);
            }

            return redirect()->route('login')->with(
                $isDeleted ? 'account_deleted' : 'account_deactivated',
                $reason,
            );
        }

        return $next($request);
    }
}
