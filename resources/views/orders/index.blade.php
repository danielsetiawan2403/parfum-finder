@extends('layouts.app')

@section('title', 'Pesanan Saya - Parfum Finder')

@section('content')
    <section class="bg-black text-center px-3 py-4">
        <h1 class="fw-bold fs-3 m-0">📦 Riwayat Pesanan Saya</h1>
        <p class="pf-xs text-white-50 mt-1 mb-0">Pantau status pembayaran dan pengiriman pesanan parfummu.</p>
    </section>

    <section class="px-3 py-4">
        <div class="container" style="max-width: 56rem;">

            @if (session('success'))
                <div role="alert" class="alert alert-success small">{{ session('success') }}</div>
            @endif

            @if (session('warning'))
                <div role="alert" class="alert alert-warning small">{{ session('warning') }}</div>
            @endif

            @if ($orders->isEmpty())
                <div class="bg-pf-card rounded-3 p-5 text-center">
                    <p class="fs-6 fw-semibold mb-2">Belum ada pesanan parfum.</p>
                    <p class="pf-xs text-white-50 mb-4">Temukan parfum favoritmu dan lakukan pembelian dari halaman Detail Parfum.</p>
                    <a href="{{ route('perfumes.index') }}" class="btn btn-pf-red btn-sm rounded-pill px-4 fw-semibold">Explore Parfum</a>
                </div>
            @else
                <div class="d-flex flex-column gap-3">
                    @foreach ($orders as $order)
                        <div class="bg-pf-card rounded-3 p-3 p-md-4">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-2 border-bottom border-secondary">
                                <div>
                                    <strong class="small">{{ $order->order_number }}</strong>
                                    <span class="pf-xs text-white-50 ms-2">
                                        {{ $order->created_at->locale('id')->translatedFormat('j M Y, H:i') }}
                                    </span>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    @php
                                        $payBadge = match ($order->payment_status) {
                                            'paid'                 => 'text-bg-success',
                                            'waiting_verification' => 'text-bg-warning',
                                            'pending'              => 'text-bg-info',
                                            default                => 'text-bg-secondary',
                                        };
                                        $ordBadge = match ($order->order_status) {
                                            'selesai'    => 'text-bg-success',
                                            'dikirim'    => 'text-bg-primary',
                                            'diproses'   => 'text-bg-info',
                                            'dibatalkan' => 'text-bg-danger',
                                            default      => 'text-bg-secondary',
                                        };
                                    @endphp
                                    <span class="badge {{ $payBadge }} pf-xs">{{ $order->paymentStatusLabel() }}</span>
                                    <span class="badge {{ $ordBadge }} pf-xs">Pesanan: {{ $order->orderStatusLabel() }}</span>
                                </div>
                            </div>

                            <div class="pf-xs text-white-50 mb-2">
                                @foreach ($order->items as $item)
                                    <div>
                                        {{ $item->perfume_name }} &times; {{ $item->quantity }}
                                        (Rp {{ number_format($item->unit_price, 0, ',', '.') }})
                                    </div>
                                @endforeach
                            </div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top border-secondary">
                                <div>
                                    <span class="pf-xs text-white-50">Total:</span>
                                    <strong class="text-warning ms-1">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</strong>
                                    @if ($order->payment_status === 'pending' && $order->expires_at)
                                        <div class="pf-xs text-danger">
                                            Bayar sebelum {{ $order->expires_at->locale('id')->translatedFormat('j M Y, H:i') }}
                                        </div>
                                    @endif
                                </div>

                                <div class="d-flex gap-2">
                                    @if ($order->payment_status === 'pending')
                                        <a href="{{ route('orders.payment', $order) }}" class="btn btn-pf-red btn-sm rounded-pill pf-xs fw-semibold px-3">Bayar Sekarang</a>
                                    @endif
                                    <a href="{{ route('orders.show', $order) }}" class="btn btn-light btn-sm rounded-pill pf-xs fw-semibold px-3">Detail</a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($orders->hasPages())
                    <div class="d-flex justify-content-between align-items-center mt-4">
                        @if ($orders->onFirstPage())
                            <span class="btn btn-pf-slate btn-sm rounded-pill pf-xs disabled">&larr; Sebelumnya</span>
                        @else
                            <a href="{{ $orders->previousPageUrl() }}" class="btn btn-pf-slate btn-sm rounded-pill pf-xs">&larr; Sebelumnya</a>
                        @endif

                        <span class="pf-xs text-white-50">Halaman {{ $orders->currentPage() }} dari {{ $orders->lastPage() }}</span>

                        @if ($orders->hasMorePages())
                            <a href="{{ $orders->nextPageUrl() }}" class="btn btn-pf-slate btn-sm rounded-pill pf-xs">Berikutnya &rarr;</a>
                        @else
                            <span class="btn btn-pf-slate btn-sm rounded-pill pf-xs disabled">Berikutnya &rarr;</span>
                        @endif
                    </div>
                @endif
            @endif
        </div>
    </section>
@endsection
