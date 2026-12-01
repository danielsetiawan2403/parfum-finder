@extends('layouts.admin')

@section('title', 'Detail Pesanan ' . $order->order_number)

@section('content')
    <div class="form-head">
        <a href="{{ route('admin.orders.index') }}" class="btn btn-ghost">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
            Kembali
        </a>
        <h1 class="page-title">Pesanan {{ $order->order_number }}</h1>
    </div>

    <div class="menu-grid" style="margin-bottom: 24px;">
        <div class="menu-card">
            <h2>Pembayaran</h2>
            <p>{{ $order->paymentStatusLabel() }}</p>
            <span class="stat {{ $order->payment_status === 'waiting_verification' ? 'stat--alert' : '' }}">
                Rp {{ number_format($order->total_amount, 0, ',', '.') }}
            </span>
        </div>
        <div class="menu-card">
            <h2>Status Pesanan</h2>
            <p>Pembaruan terakhir: {{ ($order->status_updated_at ?? $order->updated_at)->locale('id')->translatedFormat('j M Y, H:i') }}</p>
            <span class="stat">{{ $order->orderStatusLabel() }}</span>
        </div>
    </div>

    {{-- Informasi Pembeli & Alamat --}}
    <section class="panel" style="margin-bottom: 24px;">
        <div class="panel-body">
            <h2 style="margin: 0 0 14px; font-size: 18px;">Informasi Customer &amp; Pengiriman</h2>
            <div class="form-row">
                <div>
                    <p style="margin: 0 0 6px;"><strong>Customer:</strong> {{ $order->user->name ?? '(akun dihapus)' }} ({{ '@' . ($order->user->username ?? '-') }})</p>
                    <p style="margin: 0 0 6px;"><strong>Email:</strong> {{ $order->user->email ?? '-' }}</p>
                    <p style="margin: 0;"><strong>Tanggal Pesan:</strong> {{ $order->created_at->locale('id')->translatedFormat('j F Y, H:i') }}</p>
                </div>
                <div>
                    <p style="margin: 0 0 6px;"><strong>Penerima:</strong> {{ $order->recipient_name }} ({{ $order->recipient_phone }})</p>
                    <p style="margin: 0 0 6px;"><strong>Alamat:</strong> {{ $order->shipping_address }}</p>
                    @if ($order->shipping_notes)
                        <p style="margin: 0;"><strong>Catatan:</strong> {{ $order->shipping_notes }}</p>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- Rincian Item --}}
    <section class="panel" style="margin-bottom: 24px;">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th class="col-no">No</th>
                        <th>Parfum</th>
                        <th>Harga Saat Transaksi</th>
                        <th>Jumlah</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr>
                            <td class="col-no">{{ $loop->iteration }}</td>
                            <td data-label="Parfum" class="strong">{{ $item->perfume_name }}</td>
                            <td data-label="Harga Saat Transaksi">Rp {{ number_format($item->unit_price, 0, ',', '.') }}</td>
                            <td data-label="Jumlah">{{ $item->quantity }}</td>
                            <td data-label="Subtotal" class="strong">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- Verifikasi Pembayaran & Ubah Status --}}
    <section class="panel" style="margin-bottom: 24px;">
        <div class="panel-body">
            <h2 style="margin: 0 0 14px; font-size: 18px;">Bukti Pembayaran &amp; Tindakan Admin</h2>

            @if ($order->payment_proof)
                <div style="margin-bottom: 18px;">
                    <a href="{{ asset($order->payment_proof) }}" target="_blank" rel="noopener" class="btn btn-edit">Lihat Bukti Pembayaran (Tab Baru)</a>
                    <div style="margin-top: 10px;">
                        <img src="{{ asset($order->payment_proof) }}" alt="Bukti pembayaran {{ $order->order_number }}"
                             style="max-width: 280px; max-height: 280px; border-radius: 12px; border: 1px solid var(--line);">
                    </div>
                </div>
            @else
                <p class="muted" style="margin: 0 0 16px;">Customer belum mengunggah bukti pembayaran.</p>
            @endif

            @if ($order->verified_at)
                <p class="muted" style="margin: 0 0 14px; font-size: 13px;">
                    Diverifikasi oleh <strong>{{ $order->verifier->name ?? 'Sistem' }}</strong> pada {{ $order->verified_at->locale('id')->translatedFormat('j F Y, H:i') }}.
                    @if ($order->verification_note)
                        Catatan: {{ $order->verification_note }}
                    @endif
                </p>
            @endif

            @if ($order->payment_status === 'waiting_verification')
                <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                    <form action="{{ route('admin.orders.verify', $order) }}" method="POST"
                          data-confirm="Verifikasi pembayaran pesanan {{ $order->order_number }}? Status pembayaran akan menjadi Paid dan pesanan mulai Diproses."
                          data-confirm-title="Verifikasi pembayaran pesanan?"
                          data-confirm-ok="Verifikasi (Paid)">
                        @csrf
                        <button type="submit" class="btn btn-primary">Verifikasi Pembayaran (Paid)</button>
                    </form>

                    <form action="{{ route('admin.orders.reject', $order) }}" method="POST"
                          data-confirm="Tolak bukti pembayaran pesanan {{ $order->order_number }}? Pesanan akan dibatalkan dan stok parfum dikembalikan."
                          data-confirm-title="Tolak pembayaran?"
                          data-confirm-ok="Tolak"
                          data-reason>
                        @csrf
                        <input type="hidden" name="reason" value="">
                        <button type="submit" class="btn btn-danger">Tolak Pembayaran</button>
                    </form>
                </div>
            @elseif ($order->payment_status === 'paid' && $order->verified_at)
                <form action="{{ route('admin.orders.status', $order) }}" method="POST" class="form-grid" style="max-width: 480px;">
                    @csrf
                    @method('PATCH')

                    <div class="field">
                        <label for="order_status">Perbarui Status Pesanan</label>
                        <select id="order_status" name="order_status" required>
                            @foreach (\App\Models\Order::FULFILLMENT_STATUSES as $key => $label)
                                <option value="{{ $key }}" @selected($order->order_status === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field">
                        <label for="note">Catatan (opsional)</label>
                        <input id="note" type="text" name="note" maxlength="500" placeholder="Contoh: Paket sedang dikemas / sudah dikirim">
                    </div>

                    <div>
                        <button type="submit" class="btn btn-primary">Simpan Status Pesanan</button>
                    </div>
                </form>
            @endif
        </div>
    </section>

    {{-- Audit Log Perubahan Status --}}
    <section class="panel">
        <div class="panel-body">
            <h2 style="margin: 0 0 14px; font-size: 18px;">Riwayat Perubahan Status (Audit Log)</h2>

            @if ($order->statusLogs->isEmpty())
                <p class="muted" style="margin: 0;">Belum ada catatan perubahan status.</p>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Admin / Aktor</th>
                                <th>Perubahan</th>
                                <th>Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($order->statusLogs as $log)
                                <tr>
                                    <td style="white-space: nowrap;">{{ $log->created_at?->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                                    <td>{{ $log->admin?->name ?? 'Sistem / Customer' }}</td>
                                    <td>
                                        <span class="muted">{{ $log->field }}:</span>
                                        {{ $log->from_status ?: '-' }} &rarr; <strong>{{ $log->to_status }}</strong>
                                    </td>
                                    <td>{{ $log->note ?: '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endsection
