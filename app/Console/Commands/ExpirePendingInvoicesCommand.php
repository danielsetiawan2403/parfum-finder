<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Subscription;
use Illuminate\Console\Command;

class ExpirePendingInvoicesCommand extends Command
{
    protected $signature = 'app:expire-pending-invoices';

    protected $description = 'MR-04 & MR-08: Menandai tagihan Premium dan pesanan pending yang lewat batas waktu sebagai kedaluwarsa (serta mengembalikan stok pesanan).';

    public function handle(): int
    {
        $expiredSubs   = Subscription::expireOverdue();
        $expiredOrders = Order::expireOverdue();

        $this->info("Kedaluwarsa diproses: {$expiredSubs} tagihan Premium, {$expiredOrders} pesanan parfum.");

        return self::SUCCESS;
    }
}
