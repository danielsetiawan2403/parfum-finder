@extends('layouts.app')

@section('title', 'Profil Saya - Parfum Finder')

@section('content')
    <section class="bg-black text-center px-3 py-4">
        <h1 class="fw-bold fs-3 m-0">Profil & Keamanan Akun</h1>
        <p class="pf-xs text-white-50 mt-1 mb-0">Kelola data akun dan perbarui password kamu.</p>
    </section>

    <section class="px-3 py-4">
        <div class="container" style="max-width: 48rem;">
            @if (session('success'))
                <div role="alert" class="alert alert-success small">{{ session('success') }}</div>
            @endif

            @if (session('warning'))
                <div role="alert" class="alert alert-warning small">{{ session('warning') }}</div>
            @endif

            {{-- Status verifikasi email (MR-02) --}}
            <div class="bg-pf-card rounded-3 p-3 p-md-4 mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h2 class="fs-6 fw-bold text-pf-red mb-1">Status Verifikasi Email</h2>
                        @if ($user->hasVerifiedEmail())
                            <p class="pf-xs text-white-50 mb-0">
                                <span class="badge text-bg-success me-1">Terverifikasi</span>
                                Email <strong>{{ $user->email }}</strong> diverifikasi pada {{ $user->email_verified_at->locale('id')->translatedFormat('j M Y, H:i') }}.
                            </p>
                        @else
                            <p class="pf-xs text-white-50 mb-0">
                                <span class="badge text-bg-warning me-1">Belum terverifikasi</span>
                                Email <strong>{{ $user->email }}</strong> belum diverifikasi. Pemberitahuan resmi dari admin tidak akan dikirim sebelum email terverifikasi.
                            </p>
                        @endif
                    </div>

                    @if (! $user->hasVerifiedEmail())
                        <form action="{{ route('verification.send') }}" method="POST" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-pf-red btn-sm rounded-pill pf-xs fw-semibold">Kirim Ulang Verifikasi</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="row g-3">
                {{-- Form Ubah Profil (MR-11) --}}
                <div class="col-12 col-md-6">
                    <div class="bg-pf-card rounded-3 p-3 p-md-4 h-100">
                        <h2 class="fs-6 fw-bold text-pf-red mb-3">Data Profil</h2>

                        <form action="{{ route('profile.update') }}" method="POST" class="d-grid gap-3" novalidate>
                            @csrf
                            @method('PUT')

                            <div>
                                <label for="name" class="form-label pf-xs fw-semibold">Nama Lengkap</label>
                                <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}"
                                       class="form-control form-control-sm" required>
                                @error('name') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <div>
                                <label for="username" class="form-label pf-xs fw-semibold">Username</label>
                                <input id="username" name="username" type="text" value="{{ old('username', $user->username) }}"
                                       class="form-control form-control-sm" required>
                                @error('username') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <div>
                                <label for="email" class="form-label pf-xs fw-semibold">Email</label>
                                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}"
                                       class="form-control form-control-sm" required>
                                <div class="text-white-50 mt-1" style="font-size: .68rem;">Jika email diubah, kamu perlu memverifikasi alamat email baru.</div>
                                @error('email') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <button type="submit" class="btn btn-pf-red btn-sm rounded-pill fw-semibold">Simpan Profil</button>
                        </form>
                    </div>
                </div>

                {{-- Form Ubah Password (MR-11) --}}
                <div class="col-12 col-md-6">
                    <div class="bg-pf-card rounded-3 p-3 p-md-4 h-100">
                        <h2 class="fs-6 fw-bold text-pf-red mb-3">Ubah Password</h2>

                        <form action="{{ route('profile.password') }}" method="POST" class="d-grid gap-3" novalidate>
                            @csrf
                            @method('PUT')

                            <div>
                                <label for="current_password" class="form-label pf-xs fw-semibold">Password Saat Ini</label>
                                <input id="current_password" name="current_password" type="password"
                                       autocomplete="current-password" class="form-control form-control-sm" required>
                                @error('current_password') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <div>
                                <label for="password" class="form-label pf-xs fw-semibold">Password Baru</label>
                                <input id="password" name="password" type="password"
                                       autocomplete="new-password" placeholder="Minimal 8 karakter"
                                       class="form-control form-control-sm" required>
                                @error('password') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <div>
                                <label for="password_confirmation" class="form-label pf-xs fw-semibold">Konfirmasi Password Baru</label>
                                <input id="password_confirmation" name="password_confirmation" type="password"
                                       autocomplete="new-password" class="form-control form-control-sm" required>
                            </div>

                            <button type="submit" class="btn btn-dark btn-sm rounded-pill fw-semibold">Perbarui Password</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end mt-3">
                <a href="{{ route('perfumes.index') }}" class="btn btn-pf-slate btn-sm rounded-pill pf-xs fw-semibold px-3">&larr; Kembali ke Dashboard</a>
            </div>
        </div>
    </section>
@endsection
