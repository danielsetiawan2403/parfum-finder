<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Update Password Baru - Parfum Finder</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/parfum.css') }}" rel="stylesheet">
</head>
<body class="auth-bg d-flex align-items-center justify-content-center p-3">

    <main class="glass p-4 w-100" style="max-width: 25rem;">
        <h1 class="fs-4 fw-bold text-center">Update Password Baru</h1>
        <p class="text-center pf-xs text-white-50 mt-2 mb-0">
            Buat password baru untuk akun kamu. Setelah disimpan, kamu akan diarahkan kembali ke halaman login.
        </p>

        <form action="{{ route('password.update') }}" method="POST" class="mt-4 d-grid gap-3" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            @if (session('success'))
                <div role="alert" class="alert alert-success py-2 px-3 small m-0">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div role="alert" class="alert alert-danger py-2 px-3 small m-0">{{ $errors->first() }}</div>
            @endif

            <div>
                <label for="email" class="form-label pf-xs text-white-50 mb-1">Alamat Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}"
                       placeholder="Alamat email" autocomplete="email" required
                       class="form-control py-2">
            </div>

            <div>
                <label for="password" class="form-label pf-xs text-white-50 mb-1">Password Baru</label>
                <div class="input-group">
                    <input id="password" name="password" type="password"
                           placeholder="Minimal 8 karakter" autocomplete="new-password" required autofocus
                           class="form-control py-2">
                    <button type="button" class="btn btn-light border" data-toggle-password="password"
                            aria-label="Tampilkan password" aria-pressed="false">
                        <svg data-eye="show" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg data-eye="hide" class="d-none" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </div>

            <div>
                <label for="password_confirmation" class="form-label pf-xs text-white-50 mb-1">Konfirmasi Password Baru</label>
                <div class="input-group">
                    <input id="password_confirmation" name="password_confirmation" type="password"
                           placeholder="Ulangi password baru" autocomplete="new-password" required
                           class="form-control py-2">
                    <button type="button" class="btn btn-light border" data-toggle-password="password_confirmation"
                            aria-label="Tampilkan password" aria-pressed="false">
                        <svg data-eye="show" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg data-eye="hide" class="d-none" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-dark rounded-pill py-2 fw-bold">Update Password Baru</button>
        </form>

        <p class="text-center mt-4 mb-0">
            <a href="{{ route('login') }}" class="btn btn-pf-slate btn-sm rounded-pill pf-xs fw-bold">&larr; Kembali ke Login</a>
        </p>
    </main>

    <script>
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = document.getElementById(btn.getAttribute('data-toggle-password'));
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.setAttribute('aria-pressed', show);
                btn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
                btn.querySelector('[data-eye="show"]').classList.toggle('d-none', show);
                btn.querySelector('[data-eye="hide"]').classList.toggle('d-none', !show);
            });
        });
    </script>
</body>
</html>
