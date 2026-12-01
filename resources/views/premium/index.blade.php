@extends('layouts.app')

@section('title', 'Premium Membership - Parfum Finder')

@section('content')
    <section class="px-3 py-5">
        <div class="container" style="max-width: 43rem;">

            @if (session('success'))
                <div role="alert" class="alert alert-success small">{{ session('success') }}</div>
            @endif

            @if (session('warning'))
                <div role="alert" class="alert alert-warning small">{{ session('warning') }}</div>
            @endif

            {{-- MR-01: Tagihan sedang menunggu verifikasi admin --}}
            @if ($waitingSubscription)
                <div class="bg-white text-dark rounded-4 shadow p-4 mb-4 border border-warning">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h2 class="fs-5 fw-bold m-0">⏳ Menunggu Verifikasi Admin</h2>
                        <span class="badge text-bg-warning">Menunggu Verifikasi</span>
                    </div>
                    <p class="small text-secondary mb-2">
                        Bukti pembayaran untuk <strong>{{ $waitingSubscription->label }}</strong>
                        (<code>{{ $waitingSubscription->invoice }}</code> — Rp {{ number_format($waitingSubscription->price, 0, ',', '.') }})
                        sudah kami terima. Akses Premium akan aktif segera setelah admin memverifikasi pembayaranmu.
                    </p>
                    @if ($waitingSubscription->payment_proof)
                        <div class="mt-2">
                            <a href="{{ asset($waitingSubscription->payment_proof) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm pf-xs">
                                Lihat Bukti Pembayaran
                            </a>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Tagihan pending yang belum dibayar --}}
            @if ($pendingSubscription && ! $waitingSubscription)
                <div class="alert alert-info small d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        Kamu punya tagihan belum dibayar: <strong>{{ $pendingSubscription->invoice }}</strong>
                        ({{ $pendingSubscription->label }} — Rp {{ number_format($pendingSubscription->price, 0, ',', '.') }}).
                        @if ($pendingSubscription->expires_at)
                            <div class="text-secondary" style="font-size: .72rem;">
                                Bayar sebelum {{ $pendingSubscription->expires_at->locale('id')->translatedFormat('j M Y, H:i') }}.
                            </div>
                        @endif
                    </div>
                    <a href="{{ route('premium.payment', $pendingSubscription) }}" class="btn btn-dark btn-sm rounded-pill pf-xs fw-semibold">Lanjutkan Pembayaran</a>
                </div>
            @endif

            {{-- Pemberitahuan jika tagihan sebelumnya ditolak --}}
            @if ($latestRejected && ! $waitingSubscription)
                <div class="alert alert-danger small">
                    <strong>Pembayaran terakhir ({{ $latestRejected->invoice }}) ditolak admin.</strong>
                    @if ($latestRejected->verification_note)
                        <div class="mt-1">Catatan: {{ $latestRejected->verification_note }}</div>
                    @endif
                    <div class="mt-1">Silakan pilih paket kembali dan unggah bukti pembayaran yang valid.</div>
                </div>
            @endif

            <div class="bg-white text-dark rounded-4 shadow p-4 p-md-5">
                <h1 class="fs-3 fw-bold text-center">👑 Premium Membership</h1>
                <p class="text-center text-secondary small">Buka akses penuh ke konsultasi ahli, ulasan premium, dan rekomendasi parfum terbaik.</p>

                <div class="d-flex flex-wrap justify-content-center gap-2 my-3">
                    <span class="badge rounded-pill text-bg-light border fw-normal py-2 px-3">✓ Konsultasi Ahli</span>
                    <span class="badge rounded-pill text-bg-light border fw-normal py-2 px-3">✓ Ulasan &amp; Rating Premium</span>
                    <span class="badge rounded-pill text-bg-light border fw-normal py-2 px-3">✓ Rekomendasi Eksklusif</span>
                </div>

                @if ($waitingSubscription)
                    <p class="text-center small text-secondary mb-0 mt-3">
                        Pembuatan tagihan baru dinonaktifkan sementara menunggu verifikasi tagihan <strong>{{ $waitingSubscription->invoice }}</strong>.
                    </p>
                @else
                    <form action="{{ route('premium.checkout') }}" method="POST" novalidate>
                        @csrf

                        @error('plan')
                            <div role="alert" class="alert alert-danger py-2 small">{{ $message }}</div>
                        @enderror

                        <div class="row g-3">
                            @foreach ($plans as $key => $plan)
                                <div class="col-12 col-md-4">
                                    <label for="plan-{{ $key }}" class="pf-plan d-block h-100 text-center border rounded-3 p-3">
                                        <input type="radio" name="plan" id="plan-{{ $key }}" value="{{ $key }}"
                                               class="form-check-input d-block mx-auto mb-2" @checked(old('plan') === $key) required>
                                        <span class="d-block fw-bold">{{ $plan['label'] }}</span>
                                        <span class="d-block fw-bold text-danger small">Rp {{ number_format($plan['price'], 0, ',', '.') }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>

                        <button type="submit" class="btn btn-pf-red w-100 fw-bold text-uppercase py-2 mt-4">Upgrade Sekarang</button>
                    </form>
                @endif
            </div>

            <p class="text-center mt-3 mb-0">
                <a href="{{ route('perfumes.index') }}" class="text-white-50 small text-decoration-none">&larr; Kembali ke Dashboard</a>
            </p>
        </div>
    </section>
@endsection
