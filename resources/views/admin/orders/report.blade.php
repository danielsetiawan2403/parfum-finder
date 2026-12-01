<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Penjualan Parfum - {{ $periodLabel }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0; font-family: "Segoe UI", Arial, Helvetica, sans-serif;
            font-size: 13px; line-height: 1.45; color: #0b1220; background: #e5e7eb;
        }
        .toolbar {
            position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; align-items: center;
            padding: 10px 16px; background: #fff; border-bottom: 1px solid #cbd5e1;
        }
        .toolbar > * { margin: 4px 14px 4px 0; }
        .tb-back { color: #334155; text-decoration: none; font-weight: 600; }
        .period { display: flex; flex-wrap: wrap; align-items: center; }
        .period label { margin-right: 10px; font-size: 12px; color: #475569; }
        .period input[type="date"] { margin-left: 4px; padding: 6px 8px; font: inherit; border: 1px solid #cbd5e1; border-radius: 8px; }
        .btn { display: inline-block; padding: 8px 14px; font: inherit; font-weight: 600; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #334155; cursor: pointer; text-decoration: none; }
        .btn-print { background: #2563eb; border-color: #2563eb; color: #fff; }
        .presets { font-size: 12px; color: #64748b; }
        .presets a { display: inline-block; margin-left: 6px; padding: 3px 10px; border: 1px solid #cbd5e1; border-radius: 999px; color: #334155; text-decoration: none; background: #fff; }
        .presets a.is-active { background: #0b1220; border-color: #0b1220; color: #fff; }
        .tb-print { margin-left: auto; }
        .sheet { max-width: 860px; margin: 18px auto 40px; padding: 30px 34px 34px; background: #fff; box-shadow: 0 6px 24px rgba(15, 23, 42, .12); }
        .doc-head { width: 100%; border-collapse: collapse; border-bottom: 3px solid #0b1220; margin-bottom: 18px; }
        .doc-head td { vertical-align: bottom; padding: 0 0 12px; }
        .brand { margin: 0 0 2px; font-size: 11px; font-weight: 700; letter-spacing: .14em; color: #475569; }
        .doc-head h1 { margin: 0; font-size: 22px; line-height: 1.2; }
        .meta { text-align: right; font-size: 12px; color: #334155; white-space: nowrap; }
        .sim-banner { margin: 0 0 16px; padding: 8px 12px; border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; border-radius: 6px; font-size: 11.5px; }
        h2 { margin: 22px 0 8px; font-size: 14px; }
        .stats { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px; }
        .stats td { width: 20%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; vertical-align: top; }
        .stats td.main { width: 28%; background: #f1f5f9; border-color: #94a3b8; }
        .stats .k { display: block; font-size: 11px; color: #64748b; }
        .stats .v { display: block; margin-top: 2px; font-size: 15px; font-weight: 700; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { padding: 7px 8px; background: #f1f5f9; border: 1px solid #cbd5e1; font-size: 11px; font-weight: 700; text-align: left; }
        table.data td { padding: 6px 8px; border: 1px solid #e2e8f0; vertical-align: top; }
        table.data .r { text-align: right; white-space: nowrap; }
        table.data .c { text-align: center; }
        table.data .mono { font-family: Consolas, monospace; font-size: 11px; white-space: nowrap; }
        table.data tfoot td { background: #f1f5f9; border-color: #cbd5e1; font-weight: 700; }
        .empty { padding: 18px; border: 1px dashed #cbd5e1; border-radius: 8px; text-align: center; color: #64748b; }
        .sign { width: 100%; margin-top: 26px; border-collapse: collapse; }
        .note { font-size: 11px; color: #64748b; padding-right: 24px !important; }
        .sign-box { width: 190px; text-align: center; font-size: 12px; }
        .sign-space { height: 62px; }
        .sign-line { border-top: 1px solid #0b1220; padding-top: 3px; font-weight: 700; }
        @page { size: A4; margin: 14mm 12mm; }
        @media print {
            body { background: #fff; font-size: 11px; }
            .no-print { display: none !important; }
            .sheet { max-width: none; margin: 0; padding: 0; box-shadow: none; }
            .sim-banner, .stats td.main, table.data th, table.data tfoot td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <a href="{{ route('admin.orders.index') }}" class="tb-back">&larr; Kembali</a>

        <form action="{{ route('admin.orders.report') }}" method="GET" class="period">
            <label>Dari <input type="date" name="dari" value="{{ $from?->toDateString() }}"></label>
            <label>Sampai <input type="date" name="sampai" value="{{ $to?->toDateString() }}"></label>
            <button type="submit" class="btn">Terapkan</button>
        </form>

        <div class="presets">
            Pintasan:
            @foreach ($presets as $label => $params)
                @php
                    $active = ($from?->toDateString() === ($params['dari'] ?? null))
                           && ($to?->toDateString() === ($params['sampai'] ?? null));
                @endphp
                <a href="{{ route('admin.orders.report', $params) }}" @class(['is-active' => $active])>{{ $label }}</a>
            @endforeach
        </div>

        <button type="button" class="btn btn-print tb-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <main class="sheet">
        <table class="doc-head">
            <tr>
                <td>
                    <p class="brand">PARFUM FINDER</p>
                    <h1>Laporan Penjualan Parfum</h1>
                </td>
                <td class="meta">
                    <div>Periode: <b>{{ $periodLabel }}</b></div>
                    <div>Dicetak: {{ $printedAt->copy()->locale('id')->translatedFormat('j F Y, H:i') }} {{ $printedAt->format('T') }}</div>
                    <div>Dicetak oleh: {{ $printedBy }}</div>
                </td>
            </tr>
        </table>

        <div class="sim-banner">
            <strong>Keterangan Metode Pembayaran:</strong> Penjualan ini menggunakan <strong>QRIS Simulasi dengan verifikasi manual admin</strong>, sehingga angka pendapatan belum mencerminkan uang sungguhan.
        </div>

        <table class="stats">
            <tr>
                <td class="main">
                    <span class="k">Total Penjualan Terverifikasi</span>
                    <span class="v">Rp {{ number_format($summary['revenue'], 0, ',', '.') }}</span>
                </td>
                <td>
                    <span class="k">Pesanan Paid</span>
                    <span class="v">{{ number_format($summary['count'], 0, ',', '.') }}</span>
                </td>
                <td>
                    <span class="k">Unit Terjual</span>
                    <span class="v">{{ number_format($summary['totalUnits'], 0, ',', '.') }}</span>
                </td>
                <td>
                    <span class="k">Pembeli Unik</span>
                    <span class="v">{{ number_format($summary['buyers'], 0, ',', '.') }}</span>
                </td>
                <td>
                    <span class="k">Rata-rata / Pesanan</span>
                    <span class="v">Rp {{ number_format($summary['average'], 0, ',', '.') }}</span>
                </td>
            </tr>
        </table>

        @if ($orders->isEmpty())
            <h2>Rincian Pesanan</h2>
            <div class="empty">Tidak ada pesanan berstatus Paid terverifikasi pada periode ini.</div>
        @else
            <h2>Penjualan per Parfum</h2>
            <table class="data">
                <thead>
                    <tr>
                        <th>Nama Parfum</th>
                        <th class="r">Jumlah Terjual</th>
                        <th class="r">Total Penjualan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($byPerfume as $item)
                        <tr>
                            <td>{{ $item->name }}</td>
                            <td class="r">{{ number_format($item->quantity, 0, ',', '.') }}</td>
                            <td class="r">Rp {{ number_format($item->revenue, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <h2>Rincian Pesanan Terverifikasi</h2>
            <table class="data">
                <thead>
                    <tr>
                        <th class="c">No</th>
                        <th>Tgl. Verifikasi</th>
                        <th>No. Pesanan</th>
                        <th>Customer</th>
                        <th>Status</th>
                        <th>Verifikator</th>
                        <th class="r">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td class="c">{{ $loop->iteration }}</td>
                            <td>{{ ($order->paid_at ?? $order->verified_at)?->locale('id')->translatedFormat('j M Y, H:i') }}</td>
                            <td class="mono">{{ $order->order_number }}</td>
                            <td>{{ $order->user->name ?? '(akun dihapus)' }}</td>
                            <td>{{ $order->orderStatusLabel() }}</td>
                            <td>{{ $order->verifier->name ?? 'Sistem' }}</td>
                            <td class="r">Rp {{ number_format($order->total_amount, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6" class="r">Total Penjualan Terverifikasi ({{ number_format($summary['count'], 0, ',', '.') }} pesanan)</td>
                        <td class="r">Rp {{ number_format($summary['revenue'], 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>
        @endif

        <table class="sign">
            <tr>
                <td class="note">
                    Catatan: laporan hanya menghitung pesanan berstatus paid yang telah diverifikasi admin.
                    Harga pada item pesanan disalin saat transaksi sehingga tidak terpengaruh perubahan harga katalog.
                </td>
                <td class="sign-box">
                    Mengetahui,<br>Admin Parfum Finder
                    <div class="sign-space"></div>
                    <div class="sign-line">{{ $printedBy }}</div>
                </td>
            </tr>
        </table>
    </main>
</body>
</html>
