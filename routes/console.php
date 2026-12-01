<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// MR-06: Cadangan database harian terjadwal (menyimpan 7 cadangan terbaru).
Schedule::command('app:backup-database --keep=7')->dailyAt('02:00');

// MR-04 & MR-08: Kedaluwarsakan tagihan Premium dan pesanan pending tiap 15 menit (serta kembalikan stok).
Schedule::command('app:expire-pending-invoices')->everyFifteenMinutes();

// MR-04: Kirim pengingat masa aktif Premium yang segera habis (H-7) setiap pagi.
Schedule::command('app:send-premium-reminders --days=7')->dailyAt('08:00');

// Bagian 5.1: Bersihkan keranjang yang ditinggalkan (>30 hari) & token reset kedaluwarsa setiap hari.
Schedule::command('app:cleanup-stale-data --cart-days=30')->dailyAt('03:00');
