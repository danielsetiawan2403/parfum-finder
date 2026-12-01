<?php

namespace App\Http\Controllers;

use App\Services\EmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /**
     * MR-11: Halaman ubah profil dan password pengguna.
     */
    public function edit(Request $request)
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * MR-11: Simpan perubahan nama, username, dan email.
     * Jika email diubah (oleh non-admin), kirim kode verifikasi baru dan arahkan ke form verifikasi.
     */
    public function update(Request $request, EmailService $emailService): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'username' => [
                'required', 'string', 'alpha_dash', 'min:3', 'max:30',
                Rule::unique('users', 'username')->ignore($user->id),
            ],
            'email'    => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
        ], [
            'name.required'       => 'Nama lengkap wajib diisi.',
            'username.required'   => 'Username wajib diisi.',
            'username.alpha_dash' => 'Username hanya boleh huruf, angka, strip, dan garis bawah.',
            'username.min'        => 'Username minimal 3 karakter.',
            'username.unique'     => 'Username sudah dipakai.',
            'email.required'      => 'Email wajib diisi.',
            'email.email'         => 'Format email tidak valid.',
            'email.unique'        => 'Email sudah terdaftar.',
        ]);

        $newEmail = Str::lower(trim($data['email']));
        $emailChanged = $newEmail !== Str::lower($user->email);

        $user->name = trim($data['name']);
        $user->username = trim($data['username']);
        $user->email = $newEmail;

        if ($emailChanged && ! $user->isAdmin()) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged && ! $user->isAdmin()) {
            $emailService->sendVerificationEmail($user);

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put('pending_verification_email', $user->email);

            return redirect()->route('verification.form')
                ->with('success', 'Email berhasil diubah. Masukkan kode verifikasi yang dikirim ke ' . $user->email . ' lalu login kembali.');
        }

        return redirect()->route('profile.edit')
            ->with('success', 'Profil berhasil diperbarui.');
    }

    /**
     * MR-11: Ubah password sendiri dengan verifikasi password lama.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required'         => 'Password saat ini wajib diisi.',
            'current_password.current_password' => 'Password saat ini tidak sesuai.',
            'password.required'                 => 'Password baru wajib diisi.',
            'password.min'                      => 'Password baru minimal 8 karakter.',
            'password.confirmed'                => 'Konfirmasi password baru tidak cocok.',
        ]);

        $request->user()->forceFill([
            'password' => $data['password'],
        ])->save();

        return redirect()->route('profile.edit')
            ->with('success', 'Password berhasil diperbarui.');
    }
}
