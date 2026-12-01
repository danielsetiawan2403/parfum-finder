@extends('layouts.app')

@section('title', 'Pembayaran Pesanan ' . $order->order_number . ' - Parfum Finder')

@section('content')
    <section class="px-3 py-5">
        <div class="container" style="max-width: 28rem;">

            @if (session('success'))
                <div role="alert" class="alert alert-success small">{{ session('success') }}</div>
            @endif

            <div class="bg-white text-dark rounded-4 shadow overflow-hidden">
                <div class="bg-light text-center border-bottom py-3 px-3">
                    <h1 class="fs-6 fw-bold m-0">Pembayaran Pesanan Parfum</h1>
                    <div class="text-secondary" style="font-size: .75rem;">{{ $order->order_number }}</div>
                </div>

                <div class="p-4">
                    <div class="text-center">
                        <div class="small text-secondary">Total Tagihan:</div>
                        <div class="fs-2 fw-bold text-danger">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</div>
                    </div>

                    <div class="bg-light border rounded-3 py-2 px-3 small my-3">
                        @foreach ($order->items as $item)
                            <div class="d-flex justify-content-between gap-2">
                                <span class="text-truncate">{{ $item->perfume_name }} (&times;{{ $item->quantity }})</span>
                                <strong class="text-nowrap">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</strong>
                            </div>
                        @endforeach
                        <div class="d-flex justify-content-between mt-2 pt-2 border-top">
                            <span>Metode:</span><strong>QRIS Simulasi</strong>
                        </div>
                        @if ($order->expires_at)
                            <div class="d-flex justify-content-between mt-1">
                                <span>Bayar sebelum:</span>
                                <strong class="text-danger">{{ $order->expires_at->locale('id')->translatedFormat('j M Y, H:i') }}</strong>
                            </div>
                        @endif
                    </div>

                    <div class="border rounded-3 p-3 text-center">
                        <div id="qrcode" class="d-flex justify-content-center mb-2"></div>
                        <div class="fw-bold small">QRIS (Simulasi)</div>
                        <div class="text-secondary" style="font-size: .7rem;">
                            Scan QR di atas, lalu unggah bukti pembayaran. Pesanan akan diproses setelah admin memverifikasi pembayaran.
                        </div>
                    </div>

                    <form action="{{ route('orders.confirm', $order) }}" method="POST" enctype="multipart/form-data" class="mt-3" novalidate>
                        @csrf

                        <div class="mb-3">
                            <label for="payment_proof" class="form-label small fw-semibold mb-1">Bukti Pembayaran <span class="text-danger">*</span></label>
                            <input type="file" id="payment_proof" name="payment_proof"
                                   accept="image/jpeg,image/png,image/webp" required
                                   class="form-control form-control-sm @error('payment_proof') is-invalid @enderror">
                            <div class="form-text" style="font-size: .7rem;">Format JPG, PNG, atau WEBP, maksimal 2 MB.</div>
                            @error('payment_proof')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>

                        <button type="submit" class="btn btn-success w-100 fw-bold text-uppercase">Kirim Bukti &amp; Konfirmasi Bayar</button>
                    </form>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <a href="{{ route('orders.show', $order) }}" class="btn btn-link btn-sm text-secondary text-decoration-none p-0">&larr; Detail Pesanan</a>

                        <form action="{{ route('orders.cancel', $order) }}" method="POST" class="m-0"
                              onsubmit="return confirm('Batalkan pesanan {{ $order->order_number }}? Stok parfum akan dikembalikan.');">
                            @csrf
                            <button type="submit" class="btn btn-link btn-sm text-danger text-decoration-none p-0">Batalkan Pesanan</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        (function () {
            var target = document.getElementById('qrcode');
            if (target && window.QRCode) {
                new QRCode(target, {
                    text: @json('PARFUMFINDER-ORDER|' . $order->order_number . '|' . $order->total_amount),
                    width: 160,
                    height: 160,
                    correctLevel: QRCode.CorrectLevel.M
                });
            }
        })();
    </script>
@endpush
