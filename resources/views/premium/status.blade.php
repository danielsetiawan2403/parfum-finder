@extends('layouts.app')

@section('title', 'Premium Membership - Parfum Finder')

@section('content')
    <section class="px-3 py-5">
        <div class="container" style="max-width: 40rem;">

            @if (session('success'))
                <div role="alert" class="alert alert-success small">{{ session('success') }}</div>
            @endif

            @if (session('warning'))
                <div role="alert" class="alert alert-warning small">{{ session('warning') }}</div>
            @endif

            {{-- MR-04: Pengingat jika masa aktif segera berakhir --}}
            @if ($expiringSoon && $subscription)
                <div role="alert" class="alert alert-warning small">
                    <strong>Masa aktif Premium segera berakhir!</strong>
                    Langgananmu berakhir pada <strong>{{ $subscription->ends_at->locale('id')->translatedFormat('j F Y') }}</strong>.
                    Perpanjang sekarang di bawah ini — sisa hari aktifmu tetap ditambahkan.
                </div>
            @endif

            <div class="bg-white text-dark rounded-4 shadow p-4 mb-4">
                <h1 class="fs-3 fw-bold text-center">👑 Premium Membership</h1>
                <p class="text-center text-secondary small">Nikmati semua fitur eksklusif kamu.</p>

                <div class="text-center rounded-3 p-3 border" style="background: #fff3f3; border-color: #f5c2c7 !important;">
                    <div class="fw-bold text-danger">Status: Aktif</div>

                    @if ($subscription)
                        <div class="small">Berlaku hingga:</div>
                        <div class="fw-bold">{{ $subscription->ends_at->locale('id')->translatedFormat('j F Y') }}</div>
                        <div class="text-secondary mt-1" style="font-size: .72rem;">{{ $subscription->label }} &middot; {{ $subscription->invoice }}</div>
                    @else
                        <div class="small">Akses tanpa batas waktu (akun admin).</div>
                    @endif
                </div>

                @if ($subscription)
                    <div class="d-grid mt-3">
                        <a href="{{ route('chat.index') }}" class="btn btn-pf-red rounded-pill fw-semibold">💬 Buka Chat Konsultasi</a>
                    </div>
                @endif
            </div>

            {{-- MR-04: Jalur perpanjangan bagi member Premium yang masih aktif --}}
            @if ($subscription)
                <div class="bg-white text-dark rounded-4 shadow p-4">
                    <h2 class="fs-5 fw-bold text-center mb-1">Perpanjang Langganan</h2>
                    <p class="text-center text-secondary small mb-3">
                        Masa aktif baru otomatis dilanjutkan setelah tanggal berakhir saat ini ({{ $subscription->ends_at->locale('id')->translatedFormat('j M Y') }}).
                    </p>

                    @if ($waitingSubscription)
                        <div class="alert alert-warning small mb-0">
                            <strong>⏳ Perpanjangan Menunggu Verifikasi:</strong>
                            Tagihan <code>{{ $waitingSubscription->invoice }}</code> ({{ $waitingSubscription->label }}) sedang diperiksa admin.
                        </div>
                    @else
                        @if ($pendingSubscription)
                            <div class="alert alert-info small d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span>Tagihan perpanjangan <strong>{{ $pendingSubscription->invoice }}</strong> belum dibayar.</span>
                                <a href="{{ route('premium.payment', $pendingSubscription) }}" class="btn btn-dark btn-sm rounded-pill pf-xs fw-semibold">Bayar Sekarang</a>
                            </div>
                        @endif

                        @if ($latestRejected)
                            <div class="alert alert-danger small">
                                Tagihan terakhir ({{ $latestRejected->invoice }}) ditolak admin{{ $latestRejected->verification_note ? ': ' . $latestRejected->verification_note : '.' }}
                            </div>
                        @endif

                        <form action="{{ route('premium.checkout') }}" method="POST" novalidate>
                            @csrf
                            @error('plan')
                                <div role="alert" class="alert alert-danger py-2 small">{{ $message }}</div>
                            @enderror

                            <div class="row g-3">
                                @foreach ($plans as $key => $plan)
                                    <div class="col-12 col-md-4">
                                        <label for="renew-plan-{{ $key }}" class="pf-plan d-block h-100 text-center border rounded-3 p-3">
                                            <input type="radio" name="plan" id="renew-plan-{{ $key }}" value="{{ $key }}"
                                                   class="form-check-input d-block mx-auto mb-2" @checked(old('plan') === $key) required>
                                            <span class="d-block fw-bold">{{ $plan['label'] }}</span>
                                            <span class="d-block fw-bold text-danger small">Rp {{ number_format($plan['price'], 0, ',', '.') }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>

                            <button type="submit" class="btn btn-dark w-100 fw-bold text-uppercase py-2 mt-3">Perpanjang Sekarang</button>
                        </form>
                    @endif
                </div>
            @endif

            <p class="text-center mt-3 mb-0">
                <a href="{{ route('perfumes.index') }}" class="text-white-50 small text-decoration-none">&larr; Kembali ke Dashboard</a>
            </p>
        </div>
    </section>
@endsection
