<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    public const TOKEN_EXPIRE_MINUTES = 60;

    /**
     * Langkah 1: Form input email untuk permintaan lupa password.
     */
    public function showForgotForm()
    {
        return view('auth.forgot-password');
    }

    /**
     * Langkah 1 -> 2: Buat kode verifikasi 6 digit (berlaku 60 menit, sekali pakai),
     * kirim ke email, lalu arahkan ke menu verifikasi email.
     */
    public function sendResetLink(Request $request, EmailService $emailService): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email'    => 'Format email tidak valid.',
        ]);

        $email = Str::lower(trim($data['email']));
        $throttleKey = 'password-reset:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withErrors(['email' => "Terlalu banyak permintaan reset password. Coba lagi dalam {$seconds} detik."])
                ->onlyInput('email');
        }

        RateLimiter::hit($throttleKey, 60);

        $user = User::where('email', $email)->first();

        if ($user && $user->isActive()) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                [
                    'token'      => Hash::make($code),
                    'created_at' => now(),
                ],
            );

            $emailService->sendPasswordResetEmail($user, $code);
        }

        $request->session()->put('pending_password_reset_email', $email);

        return redirect()->route('password.verify.form')
            ->with(
                'success',
                'Jika email tersebut terdaftar pada akun aktif, kode verifikasi 6 digit telah dikirim ke ' . $email . '.'
            );
    }

    /**
     * Langkah 2: Menu verifikasi email (input kode 6 digit) sebelum update password baru.
     */
    public function showVerifyCodeForm(Request $request)
    {
        $email = old('email', $request->session()->get('pending_password_reset_email', (string) $request->query('email', '')));

        return view('auth.verify-reset-code', compact('email'));
    }

    /**
     * Langkah 2 -> 3: Verifikasi kode 6 digit dari email -> jika cocok arahkan ke menu update password baru.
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
        $throttleKey = 'password-reset-verify:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withErrors(['code' => "Terlalu banyak percobaan verifikasi. Coba lagi dalam {$seconds} detik."])
                ->onlyInput('email');
        }

        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if (! $record || ! Hash::check($data['code'], $record->token)) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withErrors(['code' => 'Kode verifikasi salah atau sudah pernah digunakan.'])
                ->onlyInput('email');
        }

        $createdAt = $record->created_at ? Carbon::parse($record->created_at) : null;

        if (! $createdAt || $createdAt->copy()->addMinutes(self::TOKEN_EXPIRE_MINUTES)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            return back()
                ->withErrors(['code' => 'Kode verifikasi sudah kedaluwarsa. Klik Kirim Ulang Kode untuk mendapatkan kode baru.'])
                ->onlyInput('email');
        }

        $user = User::where('email', $email)->first();

        if (! $user || ! $user->isActive()) {
            return back()
                ->withErrors(['email' => 'Akun tidak ditemukan atau sedang tidak aktif.'])
                ->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);
        $request->session()->put('pending_password_reset_email', $email);

        return redirect()->route('password.reset', [
            'token' => $data['code'],
            'email' => $email,
        ])->with('success', 'Verifikasi email berhasil! Silakan masukkan password baru untuk akun kamu.');
    }

    /**
     * Kirim ulang kode verifikasi reset password dari halaman verifikasi (rate limited).
     */
    public function resendCode(Request $request, EmailService $emailService): RedirectResponse
    {
        $rawEmail = $request->input('email') ?: $request->session()->get('pending_password_reset_email');

        $data = validator(['email' => $rawEmail], [
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Masukkan alamat email terdaftar.',
            'email.email'    => 'Format email tidak valid.',
        ])->validate();

        $email = Str::lower(trim($data['email']));
        $request->session()->put('pending_password_reset_email', $email);

        $throttleKey = 'password-reset:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return redirect()->route('password.verify.form')
                ->with('warning', "Terlalu sering meminta kode baru. Coba lagi dalam {$seconds} detik.");
        }

        RateLimiter::hit($throttleKey, 60);

        $user = User::where('email', $email)->first();

        if ($user && $user->isActive()) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                [
                    'token'      => Hash::make($code),
                    'created_at' => now(),
                ],
            );

            $emailService->sendPasswordResetEmail($user, $code);
        }

        return redirect()->route('password.verify.form')
            ->with('success', 'Kode verifikasi reset password baru telah dikirim ke ' . $email . '.');
    }

    /**
     * Langkah 3: Menu update password baru.
     */
    public function showResetForm(Request $request, string $token)
    {
        $email = (string) $request->query('email', $request->session()->get('pending_password_reset_email', ''));

        return view('auth.reset-password', compact('token', 'email'));
    }

    /**
     * Langkah 3 -> Login: Simpan password baru (kode/token sekali pakai dan berbatas waktu 60 menit).
     */
    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token'    => ['required', 'string'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'token.required'     => 'Kode verifikasi reset tidak valid.',
            'email.required'     => 'Email wajib diisi.',
            'email.email'        => 'Format email tidak valid.',
            'password.required'  => 'Password baru wajib diisi.',
            'password.min'       => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $email = Str::lower(trim($data['email']));
        $throttleKey = 'password-reset-submit:' . $email . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withErrors(['email' => "Terlalu banyak percobaan reset. Coba lagi dalam {$seconds} detik."])
                ->onlyInput('email');
        }

        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if (! $record || ! Hash::check($data['token'], $record->token)) {
            RateLimiter::hit($throttleKey, 60);

            return back()
                ->withErrors(['email' => 'Kode atau tautan reset password tidak valid atau sudah pernah digunakan.'])
                ->onlyInput('email');
        }

        $createdAt = $record->created_at ? Carbon::parse($record->created_at) : null;

        if (! $createdAt || $createdAt->copy()->addMinutes(self::TOKEN_EXPIRE_MINUTES)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            return back()
                ->withErrors(['email' => 'Kode atau tautan reset password sudah kedaluwarsa. Silakan minta kode baru.'])
                ->onlyInput('email');
        }

        $user = User::where('email', $email)->first();

        if (! $user || ! $user->isActive()) {
            return back()
                ->withErrors(['email' => 'Akun tidak ditemukan atau sedang tidak aktif.'])
                ->onlyInput('email');
        }

        DB::transaction(function () use ($user, $data, $email) {
            $user->forceFill([
                'password'       => $data['password'],
                'remember_token' => Str::random(60),
            ])->save();

            // Hapus token agar tidak bisa dipakai dua kali.
            DB::table('password_reset_tokens')->where('email', $email)->delete();
        });

        RateLimiter::clear($throttleKey);
        $request->session()->forget('pending_password_reset_email');

        return redirect()->route('login')
            ->with('success', 'Password berhasil diperbarui! Silakan login dengan password barumu.');
    }
}
