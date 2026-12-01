@extends('layouts.app')

@section('title', 'Keranjang Belanja - Parfum Finder')

@section('content')
    <section class="bg-black text-center px-3 py-4">
        <h1 class="fw-bold fs-3 m-0">🛒 Keranjang Belanja</h1>
        <p class="pf-xs text-white-50 mt-1 mb-0">Atur jumlah parfum pilihanmu sebelum melanjutkan ke checkout.</p>
    </section>

    <section class="px-3 py-4">
        <div class="container" style="max-width: 56rem;">

            @if (session('success'))
                <div role="alert" class="alert alert-success small">{{ session('success') }}</div>
            @endif

            @if (session('warning'))
                <div role="alert" class="alert alert-warning small">{{ session('warning') }}</div>
            @endif

            @if ($items->isEmpty())
                <div class="bg-pf-card rounded-3 p-5 text-center">
                    <p class="fs-6 fw-semibold mb-2">Keranjang belanjamu masih kosong.</p>
                    <p class="pf-xs text-white-50 mb-4">Jelajahi katalog parfum dan tambahkan parfum favoritmu ke keranjang.</p>
                    <a href="{{ route('perfumes.index') }}" class="btn btn-pf-red btn-sm rounded-pill px-4 fw-semibold">Explore Parfum</a>
                </div>
            @else
                <div class="row g-3">
                    <div class="col-12 col-lg-8">
                        <div class="bg-pf-card rounded-3 p-3 d-flex flex-column gap-3">
                            @foreach ($items as $item)
                                @php
                                    $perfume = $item->perfume;
                                    $overStock = $item->quantity > $perfume->stock;
                                @endphp
                                <div class="d-flex flex-wrap flex-sm-nowrap align-items-center gap-3 pb-3 {{ $loop->last ? '' : 'border-bottom border-secondary' }}">
                                    <a href="{{ route('perfumes.show', $perfume) }}" class="rounded-2 overflow-hidden bg-white flex-shrink-0" style="width: 4.5rem; height: 4.5rem;">
                                        <img src="{{ asset($perfume->image) }}" alt="{{ $perfume->name }}"
                                             class="w-100 h-100 object-fit-cover" onerror="this.style.display='none'">
                                    </a>

                                    <div class="flex-grow-1 min-w-0">
                                        <a href="{{ route('perfumes.show', $perfume) }}" class="text-white text-decoration-none fw-bold small d-block text-truncate">
                                            {{ $perfume->name }}
                                        </a>
                                        <div class="pf-xs text-white-50">
                                            Rp {{ number_format($perfume->price, 0, ',', '.') }} &middot; Stok tersisa: {{ $perfume->stock }}
                                        </div>
                                        @if ($overStock)
                                            <div class="pf-error">Stok berubah! Kurangi jumlah maksimal {{ $perfume->stock }}.</div>
                                        @endif
                                        <div class="small fw-semibold text-warning mt-1">
                                            Subtotal: Rp {{ number_format($item->subtotal(), 0, ',', '.') }}
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center gap-2">
                                        <form action="{{ route('cart.update', $item) }}" method="POST" class="d-flex align-items-center gap-1 m-0">
                                            @csrf
                                            @method('PATCH')
                                            <label for="qty-{{ $item->id }}" class="visually-hidden">Jumlah {{ $perfume->name }}</label>
                                            <input id="qty-{{ $item->id }}" type="number" name="quantity"
                                                   value="{{ $item->quantity }}" min="1" max="{{ max(1, $perfume->stock) }}"
                                                   class="form-control form-control-sm text-center" style="width: 4.2rem;">
                                            <button type="submit" class="btn btn-light btn-sm pf-xs fw-semibold">Ubah</button>
                                        </form>

                                        <form action="{{ route('cart.destroy', $item) }}" method="POST" class="m-0">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm pf-xs">Hapus</button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="col-12 col-lg-4">
                        <div class="bg-pf-card rounded-3 p-3">
                            <h2 class="fs-6 fw-bold text-pf-red mb-3">Ringkasan Belanja</h2>

                            <div class="d-flex justify-content-between pf-xs text-white-50 mb-2">
                                <span>Total Item</span>
                                <span>{{ $items->sum('quantity') }} botol</span>
                            </div>

                            <div class="d-flex justify-content-between align-items-center border-top border-secondary pt-2 mb-3">
                                <span class="small fw-semibold">Total Harga</span>
                                <span class="fs-5 fw-bold text-warning">Rp {{ number_format($total, 0, ',', '.') }}</span>
                            </div>

                            <a href="{{ route('checkout.index') }}" class="btn btn-pf-red w-100 rounded-pill fw-bold">
                                Lanjut ke Checkout
                            </a>

                            <a href="{{ route('perfumes.index') }}" class="btn btn-pf-slate btn-sm w-100 rounded-pill pf-xs fw-semibold mt-2">
                                &larr; Tambah Parfum Lain
                            </a>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endsection
