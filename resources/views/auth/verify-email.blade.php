<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verifikasi Email - Parfum Finder</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/parfum.css') }}" rel="stylesheet">
</head>

<body class="auth-bg d-flex align-items-center justify-content-center p-3">

    <main class="glass p-4 w-100 my-3" style="max-width: 25rem;">
        <h1 class="fs-4 fw-bold text-center">Verifikasi Email</h1>
        <p class="text-center pf-xs text-white-50 mt-2 mb-0">
            Masukkan kode verifikasi 6 digit yang telah dikirim ke email kamu, atau klik tautan verifikasi di kotak masuk email.
        </p>

        @if (session('success'))
            <div role="alert" class="alert alert-success py-2 px-3 small mt-3 mb-0">{{ session('success') }}</div>
        @endif

        @if (session('warning'))
            <div role="alert" class="alert alert-warning py-2 px-3 small mt-3 mb-0">{{ session('warning') }}</div>
        @endif

        @if ($errors->any())
            <div role="alert" class="alert alert-danger py-2 px-3 small mt-3 mb-0">{{ $errors->first() }}</div>
        @endif

        {{-- Form Verifikasi Kode 6 Digit --}}
        <form action="{{ route('verification.code') }}" method="POST" class="mt-4 d-grid gap-3" novalidate>
            @csrf

            <div>
                <label for="email" class="form-label pf-xs text-white-50 mb-1">Alamat Email</label>
                <input id="email" name="email" type="email" value="{{ $email }}"
                       placeholder="Alamat email terdaftar" autocomplete="email" required
                       class="form-control py-2">
            </div>

            <div>
                <label for="code" class="form-label pf-xs text-white-50 mb-1">Kode Verifikasi (6 Digit)</label>
                <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}"
                       maxlength="6" value="{{ old('code') }}"
                       placeholder="Contoh: 123456" autocomplete="one-time-code" required autofocus
                       class="form-control py-2 text-center fw-bold fs-5" style="letter-spacing: .35rem;">
            </div>

            <button type="submit" class="btn btn-dark rounded-pill py-2 fw-bold">Verifikasi Email</button>
        </form>

        {{-- Kirim Ulang Kode Verifikasi --}}
        <form id="resend-form" action="{{ route('verification.send') }}" method="POST" class="mt-3 text-center">
            @csrf
            <input type="hidden" name="email" id="resend-email" value="{{ $email }}">
            <span class="pf-xs text-white-50">Belum menerima email?</span>
            <button type="submit" class="btn btn-link btn-sm text-white fw-semibold p-0 ms-1 pf-xs">Kirim Ulang Kode</button>
        </form>

        <p class="text-center mt-3 mb-0">
            <a href="{{ route('login') }}" class="btn btn-pf-slate btn-sm rounded-pill pf-xs fw-bold">&larr; Kembali ke Login</a>
        </p>
    </main>

    <script>
        (function () {
            var emailInput = document.getElementById('email');
            var resendEmail = document.getElementById('resend-email');
            if (!emailInput || !resendEmail) { return; }

            function syncEmail() {
                resendEmail.value = emailInput.value;
            }
            emailInput.addEventListener('input', syncEmail);
            syncEmail();
        })();
    </script>
</body>
</html>
