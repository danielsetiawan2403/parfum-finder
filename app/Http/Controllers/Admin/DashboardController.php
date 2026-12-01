<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Perfume;
use App\Models\User;

class DashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard', [
            'perfumeCount'   => Perfume::count(),
            'lowStockCount'  => Perfume::where('stock', '<=', 5)->count(),
            'userCount'      => User::where('role', '!=', 'admin')->count(),
            'premiumCount'   => PremiumMemberController::activeCount(),
            'pendingPremium' => PremiumMemberController::pendingVerificationCount(),
            'pendingOrders'  => OrderController::pendingVerificationCount(),
            'paidOrders'     => Order::verifiedPaid()->count(),
            'pendingChats'   => ChatController::pendingCount(),
            'failedEmails'   => EmailLogController::failedCount(),
        ]);
    }
}
