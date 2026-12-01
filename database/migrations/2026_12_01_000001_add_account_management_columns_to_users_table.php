<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // MR-12: Penonaktifan akun sementara oleh admin.
            $table->boolean('is_active')->default(true)->after('role');
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
            $table->text('deactivation_reason')->nullable()->after('deactivated_at');

            // MR-14: Deteksi aktivitas terakhir user untuk notifikasi email balasan chat.
            $table->timestamp('last_seen_at')->nullable()->after('deletion_reason');
            $table->timestamp('last_chat_email_notified_at')->nullable()->after('last_seen_at');

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropColumn([
                'is_active',
                'deactivated_at',
                'deactivation_reason',
                'last_seen_at',
                'last_chat_email_notified_at',
            ]);
        });
    }
};
