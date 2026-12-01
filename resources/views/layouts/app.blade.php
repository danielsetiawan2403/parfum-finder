<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Parfum Finder')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    {{-- Bootstrap lewat CDN: tidak perlu npm run dev --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/parfum.css') }}" rel="stylesheet">
</head>

<body class="d-flex flex-column min-vh-100">

    @include('partials.navbar')

    {{-- MR-02: Banner pengingat verifikasi email untuk customer yang belum memverifikasi email --}}
    @auth
        @if (! auth()->user()->isAdmin() && ! auth()->user()->hasVerifiedEmail() && ! request()->routeIs('premium', 'premium.*'))
            <div class="bg-warning-subtle text-dark border-bottom border-warning py-2 px-3">
                <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2 pf-xs" style="max-width: 64rem;">
                    <span>
                        <strong>Email belum terverifikasi:</strong>
                        Verifikasi alamat <strong>{{ auth()->user()->email }}</strong> agar kamu bisa menerima pemberitahuan resmi dari Parfum Finder.
                    </span>
                    <form action="{{ route('verification.send') }}" method="POST" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-dark btn-sm rounded-pill pf-xs fw-semibold py-0 px-3">Kirim Ulang Verifikasi</button>
                    </form>
                </div>
            </div>
        @endif
    @endauth

    <main class="flex-grow-1">
        @yield('content')
    </main>

    <footer class="bg-pf-red text-center py-2 pf-xs fw-medium">
        &copy; {{ date('Y') }} Parfum Finder
    </footer>

    {{-- JavaScript Bootstrap: dibutuhkan tombol hamburger di navbar --}}
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    @stack('scripts')
</body>
</html>
