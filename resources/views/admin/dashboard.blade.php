@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
    <div class="page-head">
        <h1 class="page-title">Dashboard Admin</h1>
        <p class="page-sub">Ringkasan Sistem Parfum Finder</p>
    </div>

    <div class="menu-grid">
        <a href="{{ route('admin.perfumes.index') }}" class="menu-card">
            <h2>Data Parfum</h2>
            <p>Manajemen katalog, harga, dan stok parfum</p>
            <span class="stat {{ $lowStockCount > 0 ? 'stat--alert' : '' }}">
                {{ $perfumeCount }} parfum{{ $lowStockCount > 0 ? " ({$lowStockCount} stok menipis)" : '' }}
            </span>
        </a>

        <a href="{{ route('admin.orders.index') }}" class="menu-card">
            <h2>Pesanan Parfum</h2>
            <p>Verifikasi pembayaran dan proses pengiriman pesanan</p>
            @if ($pendingOrders > 0)
                <span class="stat stat--alert">{{ $pendingOrders }} menunggu verifikasi</span>
            @else
                <span class="stat">{{ $paidOrders }} pesanan terverifikasi</span>
            @endif
        </a>

        <a href="{{ route('admin.users.index') }}" class="menu-card">
            <h2>Data User</h2>
            <p>Kelola akun customer, nonaktifkan, atau pulihkan</p>
            <span class="stat">{{ $userCount }} user aktif</span>
        </a>

        <a href="{{ route('admin.premium.index') }}" class="menu-card">
            <h2>Member Premium</h2>
            <p>Verifikasi pembayaran, riwayat langganan, dan laporan</p>
            @if ($pendingPremium > 0)
                <span class="stat stat--alert">{{ $pendingPremium }} menunggu verifikasi</span>
            @else
                <span class="stat">{{ $premiumCount }} member aktif</span>
            @endif
        </a>

        <a href="{{ route('admin.chats.index') }}" class="menu-card">
            <h2>Chat Konsultasi</h2>
            <p>Menu untuk chat konsultasi dengan customer</p>
            @if ($pendingChats > 0)
                <span class="stat stat--alert">{{ $pendingChats }} perlu dibalas</span>
            @else
                <span class="stat">Semua sudah dibalas</span>
            @endif
        </a>

        <a href="{{ route('admin.email-logs.index') }}" class="menu-card">
            <h2>Log Email</h2>
            <p>Pantau dan kirim ulang email yang gagal terkirim</p>
            @if ($failedEmails > 0)
                <span class="stat stat--alert">{{ $failedEmails }} email gagal</span>
            @else
                <span class="stat">Tidak ada email gagal</span>
            @endif
        </a>
    </div>

    <section class="info">
        <h2>Informasi</h2>
        <p>Gunakan menu di samping untuk mengelola data parfum &amp; stok, memverifikasi pembayaran Premium dan pesanan parfum, memoderasi ulasan, memantau log email, serta membalas chat konsultasi.</p>
    </section>
@endsection
