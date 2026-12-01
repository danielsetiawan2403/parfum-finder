@extends('layouts.admin')

@section('title', 'Member Premium')

@section('content')
    <div class="page-head">
        <h1 class="page-title">Member Premium &amp; Verifikasi Pembayaran</h1>
        <p class="page-sub">Periksa bukti pembayaran tagihan Premium, verifikasi agar aktif, dan cetak laporan pendapatan terverifikasi.</p>
    </div>

    <div class="menu-grid" style="margin-bottom: 24px;">
        <a href="{{ route('admin.premium.index', ['status' => 'menunggu']) }}" class="menu-card">
            <h2>Menunggu Verifikasi</h2>
            <p>Bukti bayar perlu diperiksa admin</p>
            <span class="stat {{ $totalMenunggu > 0 ? 'stat--alert' : '' }}">{{ $totalMenunggu }} tagihan</span>
        </a>
        <div class="menu-card">
            <h2>Member Aktif</h2>
            <p>Langganan terverifikasi yang berjalan</p>
            <span class="stat">{{ $totalAktif }} user</span>
        </div>
        <div class="menu-card">
            <h2>Pendapatan Terverifikasi</h2>
            <p>Hanya tagihan berstatus paid &amp; terverifikasi</p>
            <span class="stat">Rp {{ number_format($totalPendapatan, 0, ',', '.') }}</span>
        </div>
    </div>

    <div class="toolbar">
        <form action="{{ route('admin.premium.index') }}" method="GET" class="search" role="search">
            <label for="q" class="sr-only">Cari member</label>
            <input id="q" type="search" name="q" value="{{ $q }}" placeholder="Cari nama, email, username, atau invoice...">

            <label for="status" class="sr-only">Status</label>
            <select id="status" name="status" onchange="this.form.submit()" style="width: auto;">
                <option value="">Semua status</option>
                <option value="menunggu" @selected($status === 'menunggu')>Menunggu Verifikasi</option>
                <option value="aktif" @selected($status === 'aktif')>Aktif (Paid)</option>
                <option value="berakhir" @selected($status === 'berakhir')>Berakhir (Paid)</option>
                <option value="ditolak" @selected($status === 'ditolak')>Ditolak</option>
                <option value="kedaluwarsa" @selected($status === 'kedaluwarsa')>Kedaluwarsa</option>
                <option value="pending" @selected($status === 'pending')>Menunggu Pembayaran</option>
            </select>

            <button type="submit" class="btn btn-ghost">Cari</button>
            @if ($q !== '' || $status !== '')
                <a href="{{ route('admin.premium.index') }}" class="btn btn-ghost">Reset</a>
            @endif
        </form>

        {{-- Laporan pendapatan: halaman siap cetak, dibuka di tab baru --}}
        <a href="{{ route('admin.premium.report') }}" target="_blank" rel="noopener" class="btn btn-primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
            Cetak Laporan
        </a>
    </div>

    <section class="panel">
        @if ($subscriptions->isEmpty())
            <div class="empty">
                <strong>Belum ada data tagihan Premium</strong>
                Data akan muncul setelah user melakukan checkout paket Premium.
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="col-no">No</th>
                            <th>User</th>
                            <th>Invoice &amp; Paket</th>
                            <th>Harga</th>
                            <th>Bukti Bayar</th>
                            <th>Masa Aktif</th>
                            <th>Status &amp; Verifikasi</th>
                            <th class="col-act">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subscriptions as $s)
                            @php $aktif = $s->status === 'paid' && $s->ends_at && $s->ends_at->isFuture(); @endphp
                            <tr>
                                <td class="col-no">{{ $subscriptions->firstItem() + $loop->index }}</td>
                                <td data-label="User">
                                    <span class="strong">{{ $s->user->name ?? '(user dihapus)' }}</span>
                                    @if ($s->user?->trashed())
                                        <span class="badge badge--free">akun dihapus</span>
                                    @endif
                                    <br>
                                    <small class="muted" style="overflow-wrap: anywhere;">{{ $s->user->email ?? '' }}</small>
                                </td>
                                <td data-label="Invoice &amp; Paket">
                                    <span class="strong">{{ $s->invoice }}</span><br>
                                    <small class="muted">{{ $s->label }}</small>
                                </td>
                                <td data-label="Harga" style="white-space: nowrap;">Rp {{ number_format($s->price, 0, ',', '.') }}</td>
                                <td data-label="Bukti Bayar">
                                    @if ($s->payment_proof)
                                        <a href="{{ asset($s->payment_proof) }}" target="_blank" rel="noopener" class="btn btn-edit" style="padding: 5px 10px;">Lihat Bukti</a>
                                    @else
                                        <span class="muted">-</span>
                                    @endif
                                </td>
                                <td data-label="Masa Aktif" style="white-space: nowrap;">
                                    @if ($s->starts_at && $s->ends_at)
                                        {{ $s->starts_at->locale('id')->translatedFormat('j M Y') }}<br>
                                        <small class="muted">s/d {{ $s->ends_at->locale('id')->translatedFormat('j M Y') }}</small>
                                    @elseif ($s->status === 'pending' && $s->expires_at)
                                        <small class="muted">Batas: {{ $s->expires_at->locale('id')->translatedFormat('j M Y, H:i') }}</small>
                                    @else
                                        <span class="muted">-</span>
                                    @endif
                                </td>
                                <td data-label="Status &amp; Verifikasi">
                                    @if ($s->status === 'waiting_verification')
                                        <span class="badge badge--warn">Menunggu Verifikasi</span>
                                    @elseif ($aktif)
                                        <span class="badge badge--ok">Aktif</span>
                                    @elseif ($s->status === 'paid')
                                        <span class="badge badge--free">Berakhir</span>
                                    @elseif ($s->status === 'rejected')
                                        <span class="badge badge--warn">Ditolak</span>
                                    @elseif ($s->status === 'expired')
                                        <span class="badge badge--free">Kedaluwarsa</span>
                                    @else
                                        <span class="badge badge--free">{{ $s->statusLabel() }}</span>
                                    @endif

                                    @if ($s->verified_at)
                                        <div class="muted" style="font-size: 11px; margin-top: 4px;">
                                            Oleh: {{ $s->verifier->name ?? 'Sistem' }}<br>
                                            {{ $s->verified_at->locale('id')->translatedFormat('j M Y, H:i') }}
                                        </div>
                                    @endif

                                    @if ($s->verification_note)
                                        <div class="muted" style="font-size: 11px; margin-top: 2px;">
                                            Catatan: {{ $s->verification_note }}
                                        </div>
                                    @endif
                                </td>
                                <td class="col-act">
                                    @if ($s->status === 'waiting_verification')
                                        <div class="cell-actions">
                                            <form action="{{ route('admin.premium.verify', $s) }}" method="POST"
                                                  data-confirm="Verifikasi pembayaran {{ $s->invoice }} atas nama {{ $s->user->name ?? 'user' }}? Status akan menjadi Paid dan Premium langsung aktif."
                                                  data-confirm-title="Verifikasi pembayaran?"
                                                  data-confirm-ok="Verifikasi (Paid)">
                                                @csrf
                                                <button type="submit" class="btn btn-edit">Verifikasi</button>
                                            </form>

                                            <form action="{{ route('admin.premium.reject', $s) }}" method="POST"
                                                  data-confirm="Tolak bukti pembayaran {{ $s->invoice }}?"
                                                  data-confirm-title="Tolak pembayaran?"
                                                  data-confirm-ok="Tolak"
                                                  data-reason>
                                                @csrf
                                                <input type="hidden" name="reason" value="">
                                                <button type="submit" class="btn btn-danger">Tolak</button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $subscriptions->links('admin.partials.pagination') }}
        @endif
    </section>
@endsection
