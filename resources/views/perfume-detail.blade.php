{{-- Memakai layout utama aplikasi --}}
@extends('layouts.app')

{{-- Judul tab browser --}}
@section('title', $perfume->name . ' - Parfum Finder')

@section('content')
    {{-- Judul halaman: nama parfum --}}
    <section class="bg-black text-center px-3 py-4">
        <h1 class="fw-bold fs-3 m-0">{{ $perfume->name }}</h1>
    </section>

    <section class="px-3 py-4">
        <div class="container" style="max-width: 56rem;">

            {{-- Pesan sukses --}}
            @if (session('success'))
                <div role="alert" class="alert alert-success small d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>{{ session('success') }}</span>
                    @auth
                        @if (! auth()->user()->isAdmin() && str_contains((string) session('success'), 'keranjang'))
                            <a href="{{ route('cart.index') }}" class="btn btn-dark btn-sm rounded-pill pf-xs fw-semibold">Lihat Keranjang</a>
                        @endif
                    @endauth
                </div>
            @endif

            {{-- Pesan peringatan --}}
            @if (session('warning'))
                <div role="alert" class="alert alert-warning small">{{ session('warning') }}</div>
            @endif

            {{-- Baris 1: gambar, aroma, informasi --}}
            <div class="row g-3">
                {{-- Kolom gambar parfum --}}
                <div class="col-12 col-md-3">
                    <div class="pf-img-h rounded-3" style="height: 13rem;">
                        <img src="{{ asset($perfume->image) }}" alt="{{ $perfume->name }}"
                             onerror="this.style.display='none'">
                    </div>
                </div>

                {{-- Kolom aroma (top, middle, base notes) --}}
                <div class="col-12 col-md-6">
                    <div class="bg-pf-card rounded-3 p-3 h-100">
                        <h2 class="fs-6 fw-bold text-pf-red">Aroma</h2>
                        @if ($perfume->top_notes)
                            <p class="pf-xs mb-2"><span class="fw-semibold">Top Notes:</span> {{ $perfume->top_notes }}</p>
                        @endif
                        @if ($perfume->middle_notes)
                            <p class="pf-xs mb-2"><span class="fw-semibold">Middle Notes:</span> {{ $perfume->middle_notes }}</p>
                        @endif
                        @if ($perfume->base_notes)
                            <p class="pf-xs mb-0"><span class="fw-semibold">Bottom Notes:</span> {{ $perfume->base_notes }}</p>
                        @endif
                    </div>
                </div>

                {{-- Kolom informasi: kategori, harga, dan stok --}}
                <div class="col-12 col-md-3">
                    <div class="bg-pf-card rounded-3 p-3 h-100">
                        <h2 class="fs-6 fw-bold text-pf-red">Informasi</h2>
                        <p class="pf-xs mb-1"><span class="fw-semibold">Kategori:</span> {{ $perfume->category }}</p>
                        <p class="pf-xs mb-1">
                            <span class="fw-semibold">Harga:</span>
                            @if ($perfume->price > 0)
                                Rp {{ number_format($perfume->price, 0, ',', '.') }}
                            @else
                                -
                            @endif
                        </p>
                        <p class="pf-xs mb-0">
                            <span class="fw-semibold">Stok:</span>
                            @if ($perfume->stock > 0)
                                <span class="text-success fw-semibold">{{ $perfume->stock }} tersedia</span>
                            @else
                                <span class="text-danger fw-semibold">Habis</span>
                            @endif
                        </p>
                    </div>
                </div>
            </div>

            {{-- Section baru (MR-07 & MR-08): Beli Parfum --}}
            <div class="bg-pf-card rounded-3 p-3 p-md-4 mt-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h2 class="fs-6 fw-bold text-pf-red m-0">🛍️ Beli Parfum</h2>
                    @if ($perfume->price > 0)
                        <span class="fw-bold text-warning">Rp {{ number_format($perfume->price, 0, ',', '.') }}</span>
                    @endif
                </div>

                @guest
                    <p class="pf-xs text-white-50 mb-3">
                        Ingin membeli <strong>{{ $perfume->name }}</strong>? Silakan login terlebih dahulu untuk menambahkan ke keranjang atau membeli langsung.
                    </p>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('checkout.buy-now', $perfume) }}" class="btn btn-pf-red btn-sm rounded-pill px-4 fw-semibold">
                            Login untuk Membeli
                        </a>
                    </div>
                @else
                    @if (auth()->user()->isAdmin())
                        <p class="pf-xs text-white-50 mb-2">
                            Pembelian parfum dilakukan melalui akun customer. Kamu dapat memperbarui harga dan stok parfum ini dari panel admin.
                        </p>
                        <a href="{{ route('admin.perfumes.edit', $perfume) }}" class="btn btn-light btn-sm rounded-pill pf-xs fw-semibold">
                            Kelola Harga &amp; Stok
                        </a>
                    @elseif (! $perfume->isPurchasable())
                        <p class="pf-xs text-white-50 mb-0">
                            Maaf, parfum ini sedang tidak tersedia untuk dibeli (stok habis atau harga belum ditetapkan).
                        </p>
                    @else
                        <div class="d-flex flex-wrap align-items-end gap-3">
                            {{-- Form Tambah ke Keranjang --}}
                            <form id="cart-add-form" action="{{ route('cart.store', $perfume) }}" method="POST" class="d-flex flex-wrap align-items-end gap-2 m-0">
                                @csrf
                                <div>
                                    <label for="buy-quantity" class="form-label pf-xs text-white-50 mb-1">Jumlah (maks. {{ $perfume->stock }})</label>
                                    <input id="buy-quantity" name="quantity" type="number"
                                           value="{{ old('quantity', 1) }}" min="1" max="{{ $perfume->stock }}"
                                           class="form-control form-control-sm text-center" style="width: 5.5rem;" required>
                                </div>

                                <button type="submit" class="btn btn-light btn-sm rounded-pill px-3 fw-semibold">
                                    🛒 Tambah ke Keranjang
                                </button>
                            </form>

                            {{-- Form Beli Sekarang (checkout langsung tanpa mengubah isi keranjang) --}}
                            <form id="buy-now-form" action="{{ route('checkout.buy-now', $perfume) }}" method="GET" class="m-0">
                                <input type="hidden" name="quantity" id="buy-now-quantity" value="{{ old('quantity', 1) }}">
                                <button type="submit" class="btn btn-pf-red btn-sm rounded-pill px-4 fw-semibold">
                                    Beli Sekarang
                                </button>
                            </form>
                        </div>

                        @if ($cartQuantity > 0)
                            <p class="pf-xs text-white-50 mt-2 mb-0">
                                Sudah ada <strong>{{ $cartQuantity }}</strong> botol parfum ini di keranjangmu.
                                <a href="{{ route('cart.index') }}" class="text-white">Lihat Keranjang</a>
                            </p>
                        @endif
                    @endif
                @endguest
            </div>

            {{-- Baris 2: deskripsi, lalu ulasan --}}
            <div class="row g-3 mt-0">
                {{-- Kolom deskripsi --}}
                <div class="col-12 col-md-6">
                    <div class="bg-pf-card rounded-3 p-3 h-100">
                        <h2 class="fs-6 fw-bold text-pf-red">Deskripsi</h2>
                        <p class="pf-xs mb-0" style="line-height: 1.6;">{{ $perfume->description ?: 'Deskripsi belum tersedia.' }}</p>
                    </div>
                </div>

                {{-- Kolom ulasan --}}
                <div class="col-12 col-md-6">
                    @if ($canViewReviews)
                        <div class="d-flex flex-column gap-3">

                            {{-- MR-03: Form tulis / edit / hapus ulasan penulis (maksimal 1 ulasan per member per parfum) --}}
                            @if ($canWriteReview)
                                @if ($userReview)
                                    <div class="bg-pf-card rounded-3 p-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <h2 class="fs-6 fw-bold text-pf-red m-0">Ulasan Kamu</h2>
                                            <form action="{{ route('reviews.destroy', [$perfume, $userReview]) }}" method="POST" class="m-0"
                                                  onsubmit="return confirm('Hapus ulasanmu untuk parfum ini?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill pf-xs py-0 px-2">Hapus</button>
                                            </form>
                                        </div>

                                        <form action="{{ route('reviews.update', [$perfume, $userReview]) }}" method="POST" novalidate>
                                            @csrf
                                            @method('PUT')

                                            <div class="mb-2">
                                                <div class="pf-stars" role="radiogroup" aria-label="Ubah rating bintang">
                                                    @for ($i = 5; $i >= 1; $i--)
                                                        <input type="radio" name="rating" id="edit-star-{{ $i }}" value="{{ $i }}"
                                                               @checked((int) old('rating', $userReview->rating) === $i)>
                                                        <label for="edit-star-{{ $i }}" title="{{ $i }} bintang">
                                                            <span class="visually-hidden">{{ $i }} bintang</span>★
                                                        </label>
                                                    @endfor
                                                </div>
                                                @error('rating')
                                                    <div class="pf-error">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <label for="edit-review-body" class="visually-hidden">Ubah ulasan</label>
                                            <textarea id="edit-review-body" name="body" rows="3" maxlength="1000"
                                                      placeholder="Perbarui pengalaman kamu..."
                                                      class="form-control pf-xs mb-2">{{ old('body', $userReview->body) }}</textarea>
                                            @error('body')
                                                <div class="pf-error mb-2">{{ $message }}</div>
                                            @enderror

                                            <button type="submit" class="btn btn-pf-red btn-sm rounded-pill px-3 pf-xs fw-semibold">Simpan Perubahan</button>
                                        </form>
                                    </div>
                                @else
                                    <div class="bg-pf-card rounded-3 p-3">
                                        <h2 class="fs-6 fw-bold text-pf-red">Tulis Ulasan</h2>
                                        <p class="text-white-50 mb-2" style="font-size: .68rem;">Satu ulasan per member untuk setiap parfum.</p>

                                        <form action="{{ route('reviews.store', $perfume) }}" method="POST" novalidate>
                                            @csrf

                                            <div class="mb-2">
                                                <div class="pf-stars" role="radiogroup" aria-label="Rating bintang">
                                                    @for ($i = 5; $i >= 1; $i--)
                                                        <input type="radio" name="rating" id="star-{{ $i }}" value="{{ $i }}"
                                                               @checked((int) old('rating') === $i)>
                                                        <label for="star-{{ $i }}" title="{{ $i }} bintang">
                                                            <span class="visually-hidden">{{ $i }} bintang</span>★
                                                        </label>
                                                    @endfor
                                                </div>
                                                @error('rating')
                                                    <div class="pf-error">{{ $message }}</div>
                                                @enderror
                                            </div>

                                            <label for="review-body" class="visually-hidden">Ulasan</label>
                                            <textarea id="review-body" name="body" rows="3" maxlength="1000"
                                                      placeholder="Tulis pengalaman kamu..."
                                                      class="form-control pf-xs mb-2">{{ old('body') }}</textarea>
                                            @error('body')
                                                <div class="pf-error mb-2">{{ $message }}</div>
                                            @enderror

                                            <button type="submit" class="btn btn-pf-red btn-sm rounded-pill px-3 pf-xs fw-semibold">Kirim</button>
                                        </form>
                                    </div>
                                @endif
                            @endif

                            {{-- Daftar ulasan --}}
                            <div class="bg-pf-card rounded-3 p-3">
                                <h2 class="fs-6 fw-bold text-pf-red">Ulasan Premium</h2>

                                @if ($reviews->isNotEmpty())
                                    <p class="text-white-50 mb-2" style="font-size: .7rem;">
                                        <span class="text-warning">★</span> {{ number_format($average, 1) }} dari 5
                                        &middot; {{ $reviews->count() }} ulasan
                                    </p>
                                @endif

                                <div class="pf-review-list">
                                    @forelse ($reviews as $review)
                                        <div class="pb-2 mb-2 {{ $loop->last ? '' : 'border-bottom border-secondary' }}">
                                            <div class="small fw-bold">
                                                {{ $review->user?->username ?? $review->user?->name }}
                                                @if ($review->user_id === auth()->id())
                                                    <span class="badge text-bg-secondary fw-normal">Kamu</span>
                                                @endif
                                            </div>
                                            <div class="text-white-50" style="font-size: .65rem;">
                                                {{ $review->created_at->locale('id')->translatedFormat('j M Y H:i') }}
                                                @if ($review->updated_at && $review->updated_at->gt($review->created_at))
                                                    &middot; (diedit)
                                                @endif
                                            </div>
                                            <div class="my-1" style="line-height: 1;" role="img" aria-label="Rating {{ $review->rating }} dari 5">
                                                @for ($i = 1; $i <= 5; $i++)
                                                    <span class="{{ $i <= $review->rating ? 'text-warning' : 'text-secondary' }}">★</span>
                                                @endfor
                                            </div>
                                            <div class="pf-xs">{!! nl2br(e($review->body)) !!}</div>
                                        </div>
                                    @empty
                                        <p class="pf-xs text-white-50 m-0">
                                            Belum ada ulasan untuk parfum ini.
                                            @if ($canWriteReview) Jadilah yang pertama! @endif
                                        </p>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="bg-pf-card rounded-3 p-3 h-100">
                            <h2 class="pf-xs fw-bold">🔒 Ulasan hanya untuk Premium</h2>
                            @guest
                                <a href="{{ route('login') }}" class="btn btn-pf btn-sm rounded-pill pf-xs fw-semibold mt-2">Login</a>
                            @else
                                <a href="{{ route('premium') }}" class="btn btn-pf btn-sm rounded-pill pf-xs fw-semibold mt-2">Upgrade Premium</a>
                            @endguest
                        </div>
                    @endif
                </div>
            </div>

            <div class="d-flex justify-content-end mt-3">
                <a href="{{ auth()->check() ? route('perfumes.index') : url('/') }}" class="btn btn-pf-red btn-sm rounded-pill pf-xs fw-semibold px-3">&larr; Kembali</a>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        (function () {
            var qtyInput = document.getElementById('buy-quantity');
            var buyNowQty = document.getElementById('buy-now-quantity');
            if (!qtyInput || !buyNowQty) { return; }

            function syncQty() {
                var val = parseInt(qtyInput.value, 10);
                var max = parseInt(qtyInput.max, 10) || 1;
                if (isNaN(val) || val < 1) { val = 1; }
                if (val > max) { val = max; }
                buyNowQty.value = val;
            }

            qtyInput.addEventListener('input', syncQty);
            qtyInput.addEventListener('change', syncQty);
            syncQty();
        })();
    </script>
@endpush
