<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MR-13 & MR-14: Tabel log pengiriman email dan percobaan kirim ulang.
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_email');
            $table->string('recipient_name')->nullable();
            $table->string('type', 60);
            $table->string('subject');
            $table->string('mailable_class');
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('sent'); // sent, failed, skipped
            $table->text('error_message')->nullable();
            $table->unsignedSmallInteger('attempts')->default(1);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('type');
            $table->index('created_at');
        });

        // Bagian 5.1: Indeks tambahan pada tabel chat_messages untuk performa saat data membesar.
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'sender', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropIndex(['user_id', 'sender', 'read_at']);
        });

        Schema::dropIfExists('email_logs');
    }
};
