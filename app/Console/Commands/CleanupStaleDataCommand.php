<?php

namespace App\Console\Commands;

use App\Models\Cart;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanupStaleDataCommand extends Command
{
    protected $signature = 'app:cleanup-stale-data {--cart-days=30 : Hapus keranjang tidak aktif lebih dari N hari}';

    protected $description = 'Bagian 5.1: Membersihkan keranjang yang ditinggalkan dan token reset password yang sudah kedaluwarsa.';

    public function handle(): int
    {
        $cartDays = max(1, (int) $this->option('cart-days'));

        $deletedCarts = Cart::query()
            ->where('updated_at', '<', now()->subDays($cartDays))
            ->delete();

        $deletedTokens = DB::table('password_reset_tokens')
            ->where('created_at', '<', now()->subMinutes(60))
            ->delete();

        $this->info("Pembersihan selesai: {$deletedCarts} keranjang usang, {$deletedTokens} token reset kedaluwarsa dihapus.");

        return self::SUCCESS;
    }
}
