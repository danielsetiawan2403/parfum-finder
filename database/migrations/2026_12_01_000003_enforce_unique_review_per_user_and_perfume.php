<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MR-03: Rapikan ulasan ganda lama sebelum memasang batasan unik (user, parfum).
        // Untuk setiap pasangan (perfume_id, user_id) yang duplikat, simpan ulasan terbaru (MAX(id)).
        $duplicates = DB::table('reviews')
            ->select('perfume_id', 'user_id', DB::raw('MAX(id) as keep_id'))
            ->groupBy('perfume_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            DB::table('reviews')
                ->where('perfume_id', $dup->perfume_id)
                ->where('user_id', $dup->user_id)
                ->where('id', '!=', $dup->keep_id)
                ->delete();
        }

        Schema::table('reviews', function (Blueprint $table) {
            $table->unique(['perfume_id', 'user_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['perfume_id', 'user_id']);
            $table->dropIndex(['created_at']);
        });
    }
};
