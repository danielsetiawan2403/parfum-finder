@extends('layouts.app')

@section('title', 'Checkout - Parfum Finder')

@section('content')
    <section class="bg-black text-center px-3 py-4">
        <h1 class="fw-bold fs-3 m-0">Checkout Pembelian Parfum</h1>
        <p class="pf-xs text-white-50 mt-1 mb-0">Lengkapi alamat pengiriman untuk membuat pesanan dan tagihan pembayaran.</p>
    </section>

    <section class="px-3 py-4">
        <div class="container" style="max-width: 56rem;">

            @if (session('warning'))
                <div role="alert" class="alert alert-warning small">{{ session('warning') }}</div>
            @endif

            <div class="row g-3">
                {{-- Form Alamat Pengiriman --}}
                <div class="col-12 col-lg-7">
                    <div class="bg-pf-card rounded-3 p-3 p-md-4">
                        <h2 class="fs-6 fw-bold text-pf-red mb-3">Alamat Pengiriman</h2>

                        <form action="{{ route('checkout.store') }}" method="POST" class="d-grid gap-3" novalidate>
                            @csrf
                            <input type="hidden" name="mode" value="{{ $mode }}">
                            @if ($mode === 'direct' && $directPerfume)
                                <input type="hidden" name="perfume_id" value="{{ $directPerfume->id }}">
                                <input type="hidden" name="quantity" value="{{ $directQty }}">
                            @endif

                            <div>
                                <label for="recipient_name" class="form-label pf-xs fw-semibold">Nama Penerima <span class="text-danger">*</span></label>
                                <input id="recipient_name" name="recipient_name" type="text"
                                       value="{{ old('recipient_name', auth()->user()->name) }}"
                                       placeholder="Nama lengkap penerima paket"
                                       class="form-control form-control-sm @error('recipient_name') is-invalid @enderror" required>
                                @error('recipient_name') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <div>
                                <label for="recipient_phone" class="form-label pf-xs fw-semibold">Nomor Telepon / WhatsApp <span class="text-danger">*</span></label>
                                <input id="recipient_phone" name="recipient_phone" type="text"
                                       value="{{ old('recipient_phone') }}"
                                       placeholder="Contoh: 081234567890"
                                       class="form-control form-control-sm @error('recipient_phone') is-invalid @enderror" required>
                                @error('recipient_phone') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <div>
                                <label for="shipping_address" class="form-label pf-xs fw-semibold">Alamat Lengkap Pengiriman <span class="text-danger">*</span></label>
                                <textarea id="shipping_address" name="shipping_address" rows="3" maxlength="1000"
                                          placeholder="Jalan, nomor rumah, RT/RW, kelurahan, kecamatan, kota, kode pos..."
                                          class="form-control form-control-sm @error('shipping_address') is-invalid @enderror" required>{{ old('shipping_address') }}</textarea>
                                @error('shipping_address') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <div>
                                <label for="shipping_notes" class="form-label pf-xs fw-semibold">Catatan Pengiriman (opsional)</label>
                                <textarea id="shipping_notes" name="shipping_notes" rows="2" maxlength="500"
                                          placeholder="Patokan rumah atau catatan khusus..."
                                          class="form-control form-control-sm @error('shipping_notes') is-invalid @enderror">{{ old('shipping_notes') }}</textarea>
                                @error('shipping_notes') <div class="pf-error">{{ $message }}</div> @enderror
                            </div>

                            <div class="alert alert-secondary py-2 px-3 pf-xs mb-0 text-dark">
                                <strong>Info:</strong> Pembayaran menggunakan QRIS Simulasi dengan verifikasi admin. Stok dicek ulang saat pesanan dibuat, dan tagihan berlaku selama 24 jam. Ongkos kirim &amp; kurir belum termasuk pada tahap ini.
                            </div>

                            <div class="d-flex flex-wrap gap-2 mt-1">
                                <button type="submit" class="btn btn-pf-red rounded-pill px-4 fw-bold flex-grow-1">
                                    Buat Pesanan &amp; Lanjut Bayar
                                </button>
                                <a href="{{ $mode === 'direct' && $directPerfume ? route('perfumes.show', $directPerfume) : route('cart.index') }}"
                                   class="btn btn-pf-slate rounded-pill px-3 pf-xs fw-semibold d-flex align-items-center">
                                    Batal
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- Ringkasan Item --}}
                <div class="col-12 col-lg-5">
                    <div class="bg-pf-card rounded-3 p-3 p-md-4">
                        <h2 class="fs-6 fw-bold text-pf-red mb-3">Ringkasan Pesanan</h2>

                        <div class="d-flex flex-column gap-2 mb-3">
                            @foreach ($checkoutItems as $line)
                                <div class="d-flex justify-content-between align-items-start gap-2 pb-2 {{ $loop->last ? '' : 'border-bottom border-secondary' }}">
                                    <div class="min-w-0">
                                        <div class="small fw-semibold text-truncate">{{ $line->perfume->name }}</div>
                                        <div class="pf-xs text-white-50">
                                            {{ $line->quantity }} &times; Rp {{ number_format($line->perfume->price, 0, ',', '.') }}
                                        </div>
                                    </div>
                                    <div class="small fw-semibold text-nowrap">
                                        Rp {{ number_format($line->subtotal, 0, ',', '.') }}
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="d-flex justify-content-between align-items-center border-top border-secondary pt-3">
                            <span class="small fw-bold">Total Tagihan</span>
                            <span class="fs-5 fw-bold text-warning">Rp {{ number_format($total, 0, ',', '.') }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
