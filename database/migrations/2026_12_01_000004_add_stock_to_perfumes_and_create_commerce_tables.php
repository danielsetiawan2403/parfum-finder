<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MR-08 & MR-09: Tambah kolom stok pada tabel perfumes.
        Schema::table('perfumes', function (Blueprint $table) {
            $table->unsignedInteger('stock')->default(15)->after('price');
        });

        // MR-07: Keranjang belanja persisten per customer.
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index('updated_at');
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('perfume_id')->constrained('perfumes')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();

            $table->unique(['cart_id', 'perfume_id']);
        });

        // MR-08, MR-09, MR-10: Pesanan pembelian parfum dan rincian item pesanan.
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('order_number')->unique();
            $table->string('recipient_name');
            $table->string('recipient_phone', 30);
            $table->text('shipping_address');
            $table->text('shipping_notes')->nullable();
            $table->unsignedBigInteger('total_amount');
            // pending, waiting_verification, paid, rejected, expired, cancelled
            $table->string('payment_status', 30)->default('pending');
            // menunggu_pembayaran, menunggu_verifikasi, diproses, dikirim, selesai, dibatalkan
            $table->string('order_status', 30)->default('menunggu_pembayaran');
            $table->string('payment_proof')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('verification_note')->nullable();
            $table->foreignId('status_updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('status_updated_at')->nullable();
            $table->timestamp('stock_restored_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('payment_status');
            $table->index('order_status');
            $table->index('expires_at');
            $table->index('paid_at');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            // nullOnDelete: jika parfum dihapus dari katalog, riwayat pesanan & laporan tetap utuh.
            $table->foreignId('perfume_id')->nullable()->constrained('perfumes')->nullOnDelete();
            // Salinan nama & harga saat transaksi agar perubahan katalog tidak mengubah riwayat pesanan.
            $table->string('perfume_name');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('subtotal');
            $table->timestamps();
        });

        // MR-09: Audit log siapa dan kapan admin mengubah status pembayaran atau status pesanan.
        Schema::create('order_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('field', 30); // payment_status atau order_status
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'created_at']);
        });

        // MR-09: Audit log siapa dan kapan stok parfum berubah.
        Schema::create('stock_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perfume_id')->constrained('perfumes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('change');
            $table->unsignedInteger('stock_before');
            $table->unsignedInteger('stock_after');
            $table->string('reason');
            $table->timestamp('created_at')->nullable();

            $table->index(['perfume_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_logs');
        Schema::dropIfExists('order_status_logs');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');

        Schema::table('perfumes', function (Blueprint $table) {
            $table->dropColumn('stock');
        });
    }
};
