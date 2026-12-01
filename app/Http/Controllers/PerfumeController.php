<?php

namespace App\Http\Controllers;

use App\Models\Perfume;
use Illuminate\Http\Request;

class PerfumeController extends Controller
{
    // Beranda (landing page): tampilkan 3 parfum terbaru.
    public function home()
    {
        $perfumes = Perfume::orderByDesc('id')->take(3)->get();

        return view('landing', compact('perfumes'));
    }

    // Halaman Explore (dashboard user): semua parfum + pencarian + filter kategori.
    public function index(Request $request)
    {
        // Hanya untuk user yang sudah login. Tamu diarahkan ke form login,
        // dan setelah login otomatis kembali ke halaman ini.
        if (! $request->user()) {
            return redirect()->guest(route('login'))
                ->with('warning', 'Silakan login terlebih dahulu untuk melihat parfum lainnya.');
        }

        $q        = trim((string) $request->query('q', ''));
        $kategori = $request->query('kategori');

        $perfumes = Perfume::query()
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")
                      ->orWhere('top_notes', 'like', "%{$q}%")
                      ->orWhere('middle_notes', 'like', "%{$q}%")
                      ->orWhere('base_notes', 'like', "%{$q}%");
                });
            })
            ->when($kategori, fn ($query) => $query->where('category', $kategori))
            ->orderByDesc('id')
            ->get();

        $categories = Perfume::query()
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('dashboard', compact('perfumes', 'categories', 'q', 'kategori'));
    }

    // Halaman detail satu parfum (termasuk section Beli Parfum & pengelolaan ulasan penulis).
    public function show(Request $request, Perfume $perfume)
    {
        $user = $request->user();

        $isAdmin   = $user?->isAdmin() ?? false;
        $isPremium = $user?->isPremium() ?? false;

        // Boleh melihat daftar ulasan: admin atau premium
        $canViewReviews = $isAdmin || $isPremium;

        // Boleh menulis/mengelola ulasan sendiri: premium, bukan admin
        $canWriteReview = $isPremium && ! $isAdmin;

        $reviews    = collect();
        $average    = null;
        $userReview = null;

        if ($canViewReviews) {
            $reviews = $perfume->reviews()->with('user')->latest()->get();
            $average = $reviews->avg('rating');

            if ($canWriteReview && $user) {
                $userReview = $reviews->firstWhere('user_id', $user->id);
            }
        }

        // MR-07: Jumlah parfum ini yang sudah ada di keranjang customer.
        $cartQuantity = 0;
        if ($user && ! $isAdmin) {
            $cart = $user->cart()->first();
            if ($cart) {
                $cartQuantity = (int) ($cart->items()->where('perfume_id', $perfume->id)->value('quantity') ?? 0);
            }
        }

        return view('perfume-detail', compact(
            'perfume',
            'canViewReviews',
            'canWriteReview',
            'reviews',
            'average',
            'userReview',
            'cartQuantity',
        ));
    }
}
