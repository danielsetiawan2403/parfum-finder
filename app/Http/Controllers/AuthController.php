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

        // Pembatasan percobaan login (rate limiting).
        $throttleKey = 'login:' . Str::lower(trim($credentials['username'])) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withErrors(['username' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik."])
                ->onlyInput('username');
        }

        $candidate = User::where('username', $credentials['username'])->first();

        // MR-12: Cek akun yang sedang dinonaktifkan sementara sebelum Auth::attempt.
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

        // MR-02: Akun customer yang emailnya belum diverifikasi diarahkan ke form verifikasi email dulu.
        if ($candidate && ! $candidate->isAdmin() && ! $candidate->hasVerifiedEmail()) {
            if (Hash::check($credentials['password'], $candidate->password)) {
                RateLimiter::clear($throttleKey);
                $request->session()->put('pending_verification_email', $candidate->email);

                return redirect()->route('verification.form')
                    ->with('warning', 'Email kamu belum terverifikasi. Masukkan kode verifikasi yang dikirim ke emailmu atau klik Kirim Ulang.');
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

    /**
     * Registrasi customer baru: TIDAK langsung login ke dashboard.
     * Kirim kode & tautan verifikasi email lalu arahkan ke form verifikasi email.
     */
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

        $user = User::create([
            'name'     => trim($data['name']),
            'username' => trim($data['username']),
            'email'    => Str::lower(trim($data['email'])),
            'password' => $data['password'],
        ]);

        // Kirim kode 6 digit & tautan verifikasi email.
        $emailService->sendVerificationEmail($user);

        $request->session()->put('pending_verification_email', $user->email);

        return redirect()->route('verification.form')
            ->with('success', 'Registrasi berhasil! Kode verifikasi telah dikirim ke ' . $user->email . '.');
    }

    /**
     * Form verifikasi email setelah registrasi.
     */
    public function showVerificationForm(Request $request)
    {
        $email = old('email', $request->session()->get('pending_verification_email', (string) $request->query('email', '')));

        return view('auth.verify-email', compact('email'));
    }

    /**
     * Memproses kode verifikasi 6 digit dari form verifikasi -> selesai langsung masuk ke halaman login.
     */
    public function verifyCode(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code'  => ['required', 'digits:6'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email'    => 'Format email tidak valid.',
            'code.required'  => 'Kode verifikasi wajib diisi.',
            'code.digits'    => 'Kode verifikasi harus berupa 6 digit angka.',
        ]);

        $email = Str::lower(trim($data['email']));
        $throttleKey = 'verify-code:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withErrors(['code' => "Terlalu banyak percobaan verifikasi. Coba lagi dalam {$seconds} detik."])
                ->onlyInput('email');
        }

        $user = User::where('email', $email)->first();

        if (! $user) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withErrors(['email' => 'Akun dengan email tersebut tidak ditemukan.'])
                ->onlyInput('email');
        }

        if ($user->hasVerifiedEmail()) {
            $request->session()->forget('pending_verification_email');

            return redirect()->route('login')
                ->with('success', 'Email kamu sudah terverifikasi. Silakan login.');
        }

        if (! $user->email_verification_code || ! Hash::check($data['code'], $user->email_verification_code)) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withErrors(['code' => 'Kode verifikasi salah. Periksa kembali email kamu.'])
                ->onlyInput('email');
        }

        if (! $user->email_verification_expires_at || $user->email_verification_expires_at->isPast()) {
            return back()
                ->withErrors(['code' => 'Kode verifikasi sudah kedaluwarsa. Klik Kirim Ulang untuk mendapatkan kode baru.'])
                ->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill([
            'email_verified_at'             => now(),
            'email_verification_code'       => null,
            'email_verification_expires_at' => null,
        ])->save();

        $request->session()->forget('pending_verification_email');

        return redirect()->route('login')
            ->with('success', 'Verifikasi email berhasil! Silakan login dengan akunmu.');
    }

    /**
     * Memproses tautan verifikasi email (signed URL berbatas waktu 60 menit) -> masuk ke halaman login.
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
            $user->forceFill([
                'email_verified_at'             => now(),
                'email_verification_code'       => null,
                'email_verification_expires_at' => null,
            ])->save();
        }

        $request->session()->forget('pending_verification_email');

        if (Auth::check()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')
            ->with('success', 'Verifikasi email berhasil! Silakan login dengan akunmu.');
    }

    /**
     * Kirim ulang kode & tautan verifikasi email dari halaman form verifikasi (rate limited).
     */
    public function resendVerification(Request $request, EmailService $emailService): RedirectResponse
    {
        $rawEmail = $request->input('email') ?: $request->session()->get('pending_verification_email');

        $data = validator(['email' => $rawEmail], [
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Masukkan alamat email yang ingin diverifikasi.',
            'email.email'    => 'Format email tidak valid.',
        ])->validate();

        $email = Str::lower(trim($data['email']));
        $request->session()->put('pending_verification_email', $email);

        $throttleKey = 'verify-resend:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return redirect()->route('verification.form')
                ->with('warning', "Terlalu sering meminta kode baru. Coba lagi dalam {$seconds} detik.");
        }

        RateLimiter::hit($throttleKey, 60);

        $user = User::where('email', $email)->first();

        if (! $user) {
            return redirect()->route('verification.form')
                ->with('warning', 'Akun dengan email tersebut tidak ditemukan.');
        }

        if ($user->hasVerifiedEmail()) {
            $request->session()->forget('pending_verification_email');

            return redirect()->route('login')
                ->with('success', 'Email kamu sudah terverifikasi. Silakan login.');
        }

        $log = $emailService->sendVerificationEmail($user);

        if ($log->status === 'failed') {
            return redirect()->route('verification.form')
                ->with('warning', 'Email verifikasi gagal dikirim. Silakan coba lagi beberapa saat lagi.');
        }

        return redirect()->route('verification.form')
            ->with('success', 'Kode verifikasi baru telah dikirim ke ' . $user->email . '.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
