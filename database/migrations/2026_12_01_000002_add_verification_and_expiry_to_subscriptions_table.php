<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            // MR-01: Bukti pembayaran, status menunggu verifikasi, dan pencatatan admin pemverifikasi.
            $table->string('payment_proof')->nullable()->after('status');
            // MR-04: Batas waktu tagihan pending.
            $table->timestamp('expires_at')->nullable()->after('payment_proof');
            $table->foreignId('verified_by')->nullable()->after('expires_at')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->after('verified_by');
            $table->text('verification_note')->nullable()->after('verified_at');
            // MR-04: Penanda email pengingat masa berlaku telah dikirim.
            $table->timestamp('expiry_reminded_at')->nullable()->after('ends_at');

            $table->index('status');
            $table->index('expires_at');
            $table->index('ends_at');
        });

        // Langganan lama yang sudah berstatus paid sebelum MR-01 dianggap sudah terverifikasi.
        DB::table('subscriptions')
            ->where('status', 'paid')
            ->whereNull('verified_at')
            ->update([
                'verified_at' => DB::raw('COALESCE(paid_at, starts_at, created_at)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['expires_at']);
            $table->dropIndex(['ends_at']);
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn([
                'payment_proof',
                'expires_at',
                'verified_at',
                'verification_note',
                'expiry_reminded_at',
            ]);
        });
    }
};
