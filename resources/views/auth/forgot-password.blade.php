<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lupa Password - Parfum Finder</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/parfum.css') }}" rel="stylesheet">
</head>
<body class="auth-bg d-flex align-items-center justify-content-center p-3">

    <main class="glass p-4 w-100" style="max-width: 24rem;">
        <h1 class="fs-4 fw-bold text-center">Lupa Password</h1>
        <p class="text-center pf-xs text-white-50 mt-2 mb-0">
            Masukkan alamat email yang terdaftar. Kami akan mengirimkan kode verifikasi 6 digit (berlaku 60 menit) untuk memperbarui password kamu.
        </p>

        <form action="{{ route('password.email') }}" method="POST" class="mt-4 d-grid gap-3" novalidate>
            @csrf

            @if (session('success'))
                <div role="alert" class="alert alert-success py-2 px-3 small m-0">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div role="alert" class="alert alert-danger py-2 px-3 small m-0">{{ $errors->first() }}</div>
            @endif

            <div>
                <label for="email" class="visually-hidden">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}"
                       placeholder="Alamat email terdaftar" autocomplete="email" required autofocus
                       class="form-control py-2">
            </div>

            <button type="submit" class="btn btn-dark rounded-pill py-2 fw-bold">Kirim Kode Verifikasi</button>
        </form>

        <p class="text-center mt-4 mb-0">
            <a href="{{ route('login') }}" class="btn btn-pf-slate btn-sm rounded-pill pf-xs fw-bold">&larr; Kembali ke Login</a>
        </p>
    </main>
</body>
</html>
