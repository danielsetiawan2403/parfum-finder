<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PerfumeController;
use App\Http\Controllers\PremiumController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

// Beranda (landing page)
Route::get('/', [PerfumeController::class, 'home'])->name('home');

// Parfum: dashboard (khusus user login) dan detail
Route::get('/parfum', [PerfumeController::class, 'index'])->name('perfumes.index');
Route::get('/parfum/{perfume}', [PerfumeController::class, 'show'])->name('perfumes.show');

// Login, registrasi, lupa password, reset password (guest)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);

    // MR-02: Form verifikasi email setelah registrasi (kode 6 digit & kirim ulang)
    Route::get('/verifikasi-email', [AuthController::class, 'showVerificationForm'])->name('verification.form');
    Route::post('/verifikasi-email', [AuthController::class, 'verifyCode'])->name('verification.code');
    Route::post('/verifikasi-email/kirim-ulang', [AuthController::class, 'resendVerification'])->name('verification.send');

    // MR-02: Lupa password -> verifikasi email (kode 6 digit) -> update password baru
    Route::get('/lupa-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/lupa-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');
    Route::get('/lupa-password/verifikasi', [PasswordResetController::class, 'showVerifyCodeForm'])->name('password.verify.form');
    Route::post('/lupa-password/verifikasi', [PasswordResetController::class, 'verifyCode'])->name('password.verify.code');
    Route::post('/lupa-password/kirim-ulang', [PasswordResetController::class, 'resendCode'])->name('password.resend');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

// MR-02: Tautan verifikasi email (signed URL) -> selesai langsung diarahkan ke halaman login
Route::get('/email/verifikasi/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware('signed')
    ->name('verification.verify');

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Fitur pengguna login: profil, keranjang, pembelian, pesanan, premium, ulasan, chat
Route::middleware('auth')->group(function () {
    // MR-11: Ubah profil dan password sendiri
    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profil/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // MR-07: Keranjang belanja (modul baru)
    Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
    Route::post('/keranjang/tambah/{perfume}', [CartController::class, 'store'])->name('cart.store');
    Route::patch('/keranjang/{cartItem}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/keranjang/{cartItem}', [CartController::class, 'destroy'])->name('cart.destroy');

    // MR-08: Pembelian parfum & checkout (modul baru)
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::get('/checkout/beli-sekarang/{perfume}', [CheckoutController::class, 'buyNow'])->name('checkout.buy-now');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

    // MR-08 & MR-10: Riwayat pesanan customer & pembayaran pesanan
    Route::get('/pesanan', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/pesanan/{order}/pembayaran', [OrderController::class, 'payment'])->name('orders.payment');
    Route::post('/pesanan/{order}/pembayaran/konfirmasi', [OrderController::class, 'confirmPayment'])->name('orders.confirm');
    Route::post('/pesanan/{order}/batal', [OrderController::class, 'cancel'])->name('orders.cancel');

    // MR-01 & MR-04: Langganan Premium (verifikasi admin, perpanjangan, kedaluwarsa tagihan)
    Route::get('/premium', [PremiumController::class, 'index'])->name('premium');
    Route::post('/premium/checkout', [PremiumController::class, 'checkout'])->name('premium.checkout');
    Route::get('/premium/pembayaran/{subscription}', [PremiumController::class, 'payment'])->name('premium.payment');
    Route::post('/premium/pembayaran/{subscription}/konfirmasi', [PremiumController::class, 'confirm'])->name('premium.confirm');
    Route::post('/premium/pembayaran/{subscription}/batal', [PremiumController::class, 'cancel'])->name('premium.cancel');

    // MR-03: Pengelolaan ulasan oleh penulis (1 ulasan per member per parfum, ubah & hapus)
    Route::post('/parfum/{perfume}/ulasan', [ReviewController::class, 'store'])->name('reviews.store');
    Route::put('/parfum/{perfume}/ulasan/{review}', [ReviewController::class, 'update'])->name('reviews.update');
    Route::delete('/parfum/{perfume}/ulasan/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');

    // Chat konsultasi
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/pesan', [ChatController::class, 'poll'])->name('chat.poll');
    Route::post('/chat', [ChatController::class, 'store'])->name('chat.store');
});

// Panel admin (wajib login dan role = admin)
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    // Data Parfum & Stok: daftar, tambah, ubah, hapus
    Route::resource('parfum', Admin\PerfumeController::class)
        ->parameters(['parfum' => 'perfume'])
        ->except('show')
        ->names('perfumes');

    // MR-09: Kelola pesanan parfum, verifikasi pembayaran, status pesanan, dan laporan penjualan
    Route::get('pesanan', [Admin\OrderController::class, 'index'])->name('orders.index');
    Route::get('pesanan/laporan', [Admin\OrderController::class, 'report'])->name('orders.report');
    Route::get('pesanan/{order}', [Admin\OrderController::class, 'show'])->name('orders.show');
    Route::post('pesanan/{order}/verifikasi', [Admin\OrderController::class, 'verifyPayment'])->name('orders.verify');
    Route::post('pesanan/{order}/tolak', [Admin\OrderController::class, 'rejectPayment'])->name('orders.reject');
    Route::patch('pesanan/{order}/status', [Admin\OrderController::class, 'updateStatus'])->name('orders.status');

    // MR-12: Data User (customer): daftar, nonaktifkan, aktifkan, pulihkan soft-delete, hapus
    Route::get('user', [Admin\UserController::class, 'index'])->name('users.index');
    Route::post('user/{user}/nonaktifkan', [Admin\UserController::class, 'deactivate'])->name('users.deactivate');
    Route::post('user/{user}/aktifkan', [Admin\UserController::class, 'activate'])->name('users.activate');
    Route::post('user/{id}/pulihkan', [Admin\UserController::class, 'restore'])->name('users.restore');
    Route::delete('user/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');

    // MR-01: Member Premium: verifikasi pembayaran, riwayat langganan, dan laporan pendapatan
    Route::get('premium', [Admin\PremiumMemberController::class, 'index'])->name('premium.index');
    Route::get('premium/laporan', [Admin\PremiumMemberController::class, 'report'])->name('premium.report');
    Route::post('premium/{subscription}/verifikasi', [Admin\PremiumMemberController::class, 'verify'])->name('premium.verify');
    Route::post('premium/{subscription}/tolak', [Admin\PremiumMemberController::class, 'reject'])->name('premium.reject');

    // Data Ulasan: pantau semua ulasan dan hapus yang melanggar
    Route::get('ulasan', [Admin\ReviewController::class, 'index'])->name('reviews.index');
    Route::delete('ulasan/{review}', [Admin\ReviewController::class, 'destroy'])->name('reviews.destroy');

    // Chat konsultasi: daftar user, room chat per user, dan balas
    Route::get('chat', [Admin\ChatController::class, 'index'])->name('chats.index');
    Route::get('chat/{user}', [Admin\ChatController::class, 'show'])->name('chats.show');
    Route::get('chat/{user}/pesan', [Admin\ChatController::class, 'poll'])->name('chats.poll');
    Route::post('chat/{user}', [Admin\ChatController::class, 'reply'])->name('chats.reply');

    // MR-13: Log Email & percobaan kirim ulang
    Route::get('email-log', [Admin\EmailLogController::class, 'index'])->name('email-logs.index');
    Route::post('email-log/{emailLog}/kirim-ulang', [Admin\EmailLogController::class, 'retry'])->name('email-logs.retry');
});
