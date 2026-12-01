@extends('layouts.app')

@section('title', 'Detail Pesanan ' . $order->order_number . ' - Parfum Finder')

@section('content')
    <section class="bg-black text-center px-3 py-4">
        <h1 class="fw-bold fs-3 m-0">Pesanan {{ $order->order_number }}</h1>
        <p class="pf-xs text-white-50 mt-1 mb-0">
            Dibuat pada {{ $order->created_at->locale('id')->translatedFormat('j F Y, H:i') }}
        </p>
    </section>

    <section class="px-3 py-4">
        <div class="container" style="max-width: 56rem;">

            @if (session('success'))
                <div role="alert" class="alert alert-success small">{{ session('success') }}</div>
            @endif

            @if (session('warning'))
                <div role="alert" class="alert alert-warning small">{{ session('warning') }}</div>
            @endif

            {{-- Status & Aksi --}}
            <div class="bg-pf-card rounded-3 p-3 p-md-4 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="pf-xs text-white-50">Status Pembayaran</div>
                        <div class="fw-bold small">{{ $order->paymentStatusLabel() }}</div>
                        @if ($order->verification_note)
                            <div class="pf-xs text-warning mt-1">Catatan admin: {{ $order->verification_note }}</div>
                        @endif
                    </div>

                    <div>
                        <div class="pf-xs text-white-50">Status Pesanan</div>
                        <div class="fw-bold small">{{ $order->orderStatusLabel() }}</div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        @if ($order->payment_status === 'pending')
                            <a href="{{ route('orders.payment', $order) }}" class="btn btn-pf-red btn-sm rounded-pill pf-xs fw-semibold px-3">Bayar Sekarang</a>
                            <form action="{{ route('orders.cancel', $order) }}" method="POST" class="m-0"
                                  onsubmit="return confirm('Batalkan pesanan ini? Stok akan dikembalikan.');">
                                @csrf
                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill pf-xs fw-semibold px-3">Batalkan</button>
                            </form>
                        @endif
                        @if ($order->payment_proof)
                            <a href="{{ asset($order->payment_proof) }}" target="_blank" rel="noopener" class="btn btn-light btn-sm rounded-pill pf-xs fw-semibold px-3">Lihat Bukti Bayar</a>
                        @endif
                    </div>
                </div>
            </div>

            <div class="row g-3">
                {{-- Rincian Item --}}
                <div class="col-12 col-md-7">
                    <div class="bg-pf-card rounded-3 p-3 p-md-4 h-100">
                        <h2 class="fs-6 fw-bold text-pf-red mb-3">Item Pesanan</h2>

                        @foreach ($order->items as $item)
                            <div class="d-flex justify-content-between align-items-start gap-2 pb-2 mb-2 {{ $loop->last ? '' : 'border-bottom border-secondary' }}">
                                <div>
                                    <div class="small fw-semibold">{{ $item->perfume_name }}</div>
                                    <div class="pf-xs text-white-50">
                                        {{ $item->quantity }} &times; Rp {{ number_format($item->unit_price, 0, ',', '.') }}
                                        <span class="ms-1">(harga saat transaksi)</span>
                                    </div>
                                </div>
                                <div class="small fw-bold text-nowrap">
                                    Rp {{ number_format($item->subtotal, 0, ',', '.') }}
                                </div>
                            </div>
                        @endforeach

                        <div class="d-flex justify-content-between align-items-center border-top border-secondary pt-3 mt-2">
                            <span class="small fw-bold">Total Pembayaran</span>
                            <span class="fs-5 fw-bold text-warning">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</span>
                        </div>
                    </div>
                </div>

                {{-- Alamat & Riwayat Status --}}
                <div class="col-12 col-md-5 d-flex flex-column gap-3">
                    <div class="bg-pf-card rounded-3 p-3 p-md-4">
                        <h2 class="fs-6 fw-bold text-pf-red mb-2">Alamat Pengiriman</h2>
                        <p class="small fw-semibold mb-1">{{ $order->recipient_name }}</p>
                        <p class="pf-xs text-white-50 mb-1">{{ $order->recipient_phone }}</p>
                        <p class="pf-xs mb-0" style="white-space: pre-line;">{{ $order->shipping_address }}</p>
                        @if ($order->shipping_notes)
                            <p class="pf-xs text-white-50 mt-2 mb-0">Catatan: {{ $order->shipping_notes }}</p>
                        @endif
                    </div>

                    @if ($order->statusLogs->isNotEmpty())
                        <div class="bg-pf-card rounded-3 p-3 p-md-4">
                            <h2 class="fs-6 fw-bold text-pf-red mb-2">Riwayat Status</h2>
                            <div class="d-flex flex-column gap-2">
                                @foreach ($order->statusLogs as $log)
                                    <div class="pf-xs pb-2 {{ $loop->last ? '' : 'border-bottom border-secondary' }}">
                                        <div class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $log->to_status)) }}</div>
                                        @if ($log->note)
                                            <div class="text-white-50">{{ $log->note }}</div>
                                        @endif
                                        <div class="text-white-50" style="font-size: .65rem;">
                                            {{ $log->created_at?->locale('id')->translatedFormat('j M Y, H:i') }}
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="d-flex justify-content-end mt-3">
                <a href="{{ route('orders.index') }}" class="btn btn-pf-slate btn-sm rounded-pill pf-xs fw-semibold px-3">&larr; Kembali ke Riwayat Pesanan</a>
            </div>
        </div>
    </section>
@endsection
