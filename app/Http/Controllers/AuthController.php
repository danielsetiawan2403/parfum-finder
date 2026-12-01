<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        // Bagian 7 poin 1: Pembatasan percobaan login (rate limiting).
        $throttleKey = 'login:' . Str::lower(trim($credentials['username'])) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withErrors(['username' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik."])
                ->onlyInput('username');
        }

        // MR-12: Cek akun yang sedang dinonaktifkan sementara sebelum mencoba Auth::attempt.
        $candidate = User::where('username', $credentials['username'])->first();

        if ($candidate && ! $candidate->isActive()) {
            if (Hash::check($credentials['password'], $candidate->password)) {
                RateLimiter::clear($throttleKey);

                return back()
                    ->with('account_deactivated', $candidate->deactivation_reason ?: 'Akun kamu sedang dinonaktifkan sementara oleh admin.')
                    ->onlyInput('username');
            }

            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withErrors(['username' => 'Username atau password salah.'])
                ->onlyInput('username');
        }

        if (Auth::attempt($credentials)) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            // Admin langsung masuk ke panel admin.
            if (Auth::user()->role === 'admin') {
                return redirect()->route('admin.dashboard');
            }

            return redirect()->intended(route('perfumes.index'));
        }

        // Akun yang sudah dihapus admin tidak bisa login. Keterangannya hanya ditampilkan kalau
        // password-nya benar, supaya orang lain tidak bisa menebak username yang pernah dihapus.
        $deleted = User::onlyTrashed()->where('username', $credentials['username'])->first();

        if ($deleted && Hash::check($credentials['password'], $deleted->password)) {
            RateLimiter::clear($throttleKey);

            return back()
                ->with('account_deleted', $deleted->deletion_reason ?: 'Tidak ada alasan yang dicatat.')
                ->onlyInput('username');
        }

        RateLimiter::hit($throttleKey, 60);

        return back()
            ->withErrors(['username' => 'Username atau password salah.'])
            ->onlyInput('username');
    }

    public function showRegister()
    {
        return view('register');
    }

    public function register(Request $request, EmailService $emailService): RedirectResponse
    {
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'alpha_dash', 'min:3', 'max:30', 'unique:users,username'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required'       => 'Nama lengkap wajib diisi.',
            'username.required'   => 'Username wajib diisi.',
            'username.alpha_dash' => 'Username hanya boleh huruf, angka, strip, dan garis bawah.',
            'username.min'        => 'Username minimal 3 karakter.',
            'username.unique'     => 'Username sudah dipakai.',
            'email.required'      => 'Email wajib diisi.',
            'email.email'         => 'Format email tidak valid.',
            'email.unique'        => 'Email sudah terdaftar.',
            'password.required'   => 'Password wajib diisi.',
            'password.min'        => 'Password minimal 8 karakter.',
            'password.confirmed'  => 'Konfirmasi password tidak cocok.',
        ]);

        // Role tidak diambil dari form, jadi otomatis 'user' (default di database).
        $user = User::create([
            'name'     => trim($data['name']),
            'username' => trim($data['username']),
            'email'    => Str::lower(trim($data['email'])),
            'password' => $data['password'],
        ]);

        // MR-02: Kirim tautan verifikasi email setelah registrasi.
        $emailService->sendVerificationEmail($user);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('perfumes.index')
            ->with('success', 'Registrasi berhasil! Tautan verifikasi email telah dikirim ke ' . $user->email . '.');
    }

    /**
     * MR-02: Memproses tautan verifikasi email (signed URL berbatas waktu 60 menit).
     */
    public function verifyEmail(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);

        abort_unless(
            hash_equals($hash, sha1($user->getEmailForVerification())),
            403,
            'Tautan verifikasi tidak valid.'
        );

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        if ($request->user()) {
            return redirect()->route('perfumes.index')
                ->with('success', 'Alamat email kamu berhasil diverifikasi!');
        }

        return redirect()->route('login')
            ->with('success', 'Alamat email kamu berhasil diverifikasi! Silakan login.');
    }

    /**
     * MR-02: Kirim ulang tautan verifikasi email untuk user yang sedang login (rate limited).
     */
    public function resendVerification(Request $request, EmailService $emailService): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return back()->with('success', 'Email kamu sudah terverifikasi.');
        }

        $throttleKey = 'verify-resend:' . $user->id . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->with('warning', "Terlalu sering meminta verifikasi. Coba lagi dalam {$seconds} detik.");
        }

        RateLimiter::hit($throttleKey, 60);

        $log = $emailService->sendVerificationEmail($user);

        if ($log->status === 'failed') {
            return back()->with('warning', 'Email verifikasi gagal dikirim. Silakan coba lagi beberapa saat lagi.');
        }

        return back()->with('success', 'Tautan verifikasi baru telah dikirim ke ' . $user->email . '.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
