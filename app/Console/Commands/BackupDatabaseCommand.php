<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'app:backup-database {--keep=7 : Jumlah berkas cadangan terbaru yang disimpan}';

    protected $description = 'MR-06: Membuat cadangan database terjadwal (format JSON portabel) dan merotasi cadangan lama.';

    /** @var array<int, string> */
    private const TABLES = [
        'users',
        'perfumes',
        'subscriptions',
        'reviews',
        'chat_messages',
        'carts',
        'cart_items',
        'orders',
        'order_items',
        'order_status_logs',
        'stock_logs',
        'email_logs',
        'password_reset_tokens',
    ];

    public function handle(): int
    {
        $backupDir = storage_path('app/backups');
        File::ensureDirectoryExists($backupDir);

        $snapshot = [
            'generated_at' => now()->toIso8601String(),
            'connection'   => config('database.default'),
            'tables'       => [],
        ];

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $snapshot['tables'][$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        }

        $filename = 'backup-' . now()->format('Y-m-d_H-i-s') . '.json';
        $fullPath = $backupDir . DIRECTORY_SEPARATOR . $filename;

        File::put($fullPath, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // Rotasi cadangan: hanya simpan N berkas terbaru agar disk tidak penuh.
        $keep = max(1, (int) $this->option('keep'));
        $files = collect(File::files($backupDir))
            ->filter(fn ($f) => str_starts_with($f->getFilename(), 'backup-') && $f->getExtension() === 'json')
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->values();

        foreach ($files->slice($keep) as $old) {
            File::delete($old->getPathname());
        }

        $this->info("Cadangan database tersimpan di {$fullPath} (" . count($snapshot['tables']) . ' tabel).');

        return self::SUCCESS;
    }
}
