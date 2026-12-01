@extends('layouts.admin')

@section('title', 'Pesanan Parfum')

@section('content')
    <div class="page-head">
        <h1 class="page-title">Kelola Pesanan Parfum</h1>
        <p class="page-sub">Verifikasi bukti pembayaran, perbarui status pesanan, dan pantau penjualan parfum terverifikasi.</p>
    </div>

    <div class="menu-grid" style="margin-bottom: 24px;">
        <a href="{{ route('admin.orders.index', ['pembayaran' => 'waiting_verification']) }}" class="menu-card">
            <h2>Menunggu Verifikasi</h2>
            <p>Bukti bayar perlu diperiksa admin</p>
            <span class="stat {{ $summary['waiting'] > 0 ? 'stat--alert' : '' }}">{{ $summary['waiting'] }} pesanan</span>
        </a>
        <a href="{{ route('admin.orders.index', ['status' => 'diproses']) }}" class="menu-card">
            <h2>Sedang Diproses</h2>
            <p>Pesanan terverifikasi siap dikirim</p>
            <span class="stat">{{ $summary['processing'] }} pesanan</span>
        </a>
        <div class="menu-card">
            <h2>Pesanan Terverifikasi</h2>
            <p>Total transaksi berstatus Paid</p>
            <span class="stat">{{ $summary['paidCount'] }} pesanan</span>
        </div>
        <div class="menu-card">
            <h2>Total Penjualan</h2>
            <p>Hanya pesanan Paid terverifikasi</p>
            <span class="stat">Rp {{ number_format($summary['paidRevenue'], 0, ',', '.') }}</span>
        </div>
    </div>

    <div class="toolbar">
        <form action="{{ route('admin.orders.index') }}" method="GET" class="search" role="search">
            <label for="q" class="sr-only">Cari pesanan</label>
            <input id="q" type="search" name="q" value="{{ $q }}" placeholder="Cari no. pesanan, penerima, atau user...">

            <label for="pembayaran" class="sr-only">Status pembayaran</label>
            <select id="pembayaran" name="pembayaran" onchange="this.form.submit()" style="width: auto;">
                <option value="">Semua pembayaran</option>
                <option value="waiting_verification" @selected($paymentStatus === 'waiting_verification')>Menunggu Verifikasi</option>
                <option value="pending" @selected($paymentStatus === 'pending')>Menunggu Pembayaran</option>
                <option value="paid" @selected($paymentStatus === 'paid')>Paid (Terverifikasi)</option>
                <option value="rejected" @selected($paymentStatus === 'rejected')>Ditolak</option>
                <option value="expired" @selected($paymentStatus === 'expired')>Kedaluwarsa</option>
                <option value="cancelled" @selected($paymentStatus === 'cancelled')>Dibatalkan</option>
            </select>

            <label for="status" class="sr-only">Status pesanan</label>
            <select id="status" name="status" onchange="this.form.submit()" style="width: auto;">
                <option value="">Semua status pesanan</option>
                <option value="menunggu_pembayaran" @selected($orderStatus === 'menunggu_pembayaran')>Menunggu Pembayaran</option>
                <option value="menunggu_verifikasi" @selected($orderStatus === 'menunggu_verifikasi')>Menunggu Verifikasi</option>
                <option value="diproses" @selected($orderStatus === 'diproses')>Diproses</option>
                <option value="dikirim" @selected($orderStatus === 'dikirim')>Dikirim</option>
                <option value="selesai" @selected($orderStatus === 'selesai')>Selesai</option>
                <option value="dibatalkan" @selected($orderStatus === 'dibatalkan')>Dibatalkan</option>
            </select>

            <button type="submit" class="btn btn-ghost">Cari</button>
            @if ($q !== '' || $paymentStatus !== '' || $orderStatus !== '')
                <a href="{{ route('admin.orders.index') }}" class="btn btn-ghost">Reset</a>
            @endif
        </form>

        <a href="{{ route('admin.orders.report') }}" target="_blank" rel="noopener" class="btn btn-primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
            Cetak Laporan Penjualan
        </a>
    </div>

    <section class="panel">
        @if ($orders->isEmpty())
            <div class="empty">
                <strong>Belum ada pesanan parfum</strong>
                Pesanan dari customer akan tampil di sini setelah checkout.
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="col-no">No</th>
                            <th>Pesanan</th>
                            <th>Customer</th>
                            <th>Item</th>
                            <th>Total</th>
                            <th>Pembayaran</th>
                            <th>Status Pesanan</th>
                            <th class="col-act">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td class="col-no">{{ $orders->firstItem() + $loop->index }}</td>
                                <td data-label="Pesanan">
                                    <span class="strong">{{ $order->order_number }}</span><br>
                                    <small class="muted">{{ $order->created_at->locale('id')->translatedFormat('j M Y, H:i') }}</small>
                                </td>
                                <td data-label="Customer">
                                    <span class="strong">{{ $order->user->name ?? '(user dihapus)' }}</span><br>
                                    <small class="muted">Penerima: {{ $order->recipient_name }}</small>
                                </td>
                                <td data-label="Item">
                                    @foreach ($order->items->take(2) as $item)
                                        <div style="font-size: 13px;">{{ $item->perfume_name }} (&times;{{ $item->quantity }})</div>
                                    @endforeach
                                    @if ($order->items->count() > 2)
                                        <small class="muted">+{{ $order->items->count() - 2 }} item lainnya</small>
                                    @endif
                                </td>
                                <td data-label="Total" style="white-space: nowrap;">
                                    <strong>Rp {{ number_format($order->total_amount, 0, ',', '.') }}</strong>
                                </td>
                                <td data-label="Pembayaran">
                                    @if ($order->payment_status === 'waiting_verification')
                                        <span class="badge badge--warn">Menunggu Verifikasi</span>
                                    @elseif ($order->payment_status === 'paid')
                                        <span class="badge badge--ok">Paid</span>
                                    @elseif ($order->payment_status === 'rejected')
                                        <span class="badge badge--warn">Ditolak</span>
                                    @else
                                        <span class="badge badge--free">{{ $order->paymentStatusLabel() }}</span>
                                    @endif
                                </td>
                                <td data-label="Status Pesanan">
                                    @if ($order->order_status === 'selesai')
                                        <span class="badge badge--ok">Selesai</span>
                                    @elseif (in_array($order->order_status, ['diproses', 'dikirim'], true))
                                        <span class="badge badge--pro">{{ $order->orderStatusLabel() }}</span>
                                    @elseif ($order->order_status === 'dibatalkan')
                                        <span class="badge badge--warn">Dibatalkan</span>
                                    @else
                                        <span class="badge badge--free">{{ $order->orderStatusLabel() }}</span>
                                    @endif
                                </td>
                                <td class="col-act">
                                    <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-edit">Kelola</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $orders->links('admin.partials.pagination') }}
        @endif
    </section>
@endsection
