<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    /**
     * MR-14: Catat waktu terakhir user aktif di aplikasi (maksimal 1x/menit agar hemat query).
     * Dipakai saat admin membalas chat untuk mengetahui apakah user sedang membuka aplikasi atau tidak.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isAdmin()) {
            if (! $user->last_seen_at || $user->last_seen_at->lt(now()->subMinute())) {
                $now = now();
                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['last_seen_at' => $now]);
                $user->last_seen_at = $now;
            }
        }

        return $next($request);
    }
}
