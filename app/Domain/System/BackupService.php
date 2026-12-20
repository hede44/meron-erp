<?php

namespace App\Domain\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class BackupService
{
    public function backupDirectory(): string
    {
        $dir = storage_path('app/erp-backups');
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * Create a portable JSON-in-ZIP database backup snapshot (works on MariaDB, MySQL, and SQLite test DBs).
     */
    public function createBackup(?int $userId = null): string
    {
        $timestamp = now()->format('Y-m-d_His');
        $zipPath = $this->backupDirectory()."/erp_backup_{$timestamp}.zip";

        $tables = [
            'branches', 'settings', 'chart_of_accounts', 'financial_accounts',
            'categories', 'units', 'products', 'suppliers', 'customers',
            'purchases', 'purchase_items', 'sales', 'sale_items',
            'inventory_batches', 'stock_movements', 'journal_entries', 'journal_entry_lines',
            'expenses', 'expense_categories', 'wastages',
        ];

        $snapshot = [
            'created_at' => now()->toIso8601String(),
            'app_name' => config('app.name'),
            'tables' => [],
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                $snapshot['tables'][$table] = DB::table($table)->get()->map(static fn ($row) => (array) $row)->all();
            }
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Unable to create backup archive at [{$zipPath}].");
        }

        $zip->addFromString('snapshot.json', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $zip->close();

        activity('system')
            ->causedBy($userId ?? auth()->id())
            ->event('backup_created')
            ->withProperties(['file' => basename($zipPath)])
            ->log('Database backup created');

        return $zipPath;
    }

    /**
     * Verify and parse a backup archive (for safe restore validation & restore execution).
     *
     * @return array<string, mixed>
     */
    public function inspectBackup(string $zipPath): array
    {
        if (! File::exists($zipPath)) {
            throw new \InvalidArgumentException("Backup file [{$zipPath}] does not exist.");
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException("Unable to open backup archive [{$zipPath}].");
        }

        $content = $zip->getFromName('snapshot.json');
        $zip->close();

        if ($content === false) {
            throw new \RuntimeException('Backup archive is missing snapshot.json.');
        }

        return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Restore a verified table snapshot in a test/recovery environment.
     */
    public function restoreTableFromBackup(string $zipPath, string $tableName): int
    {
        $snapshot = $this->inspectBackup($zipPath);
        $rows = $snapshot['tables'][$tableName] ?? [];

        if (! Schema::hasTable($tableName)) {
            throw new \InvalidArgumentException("Table [{$tableName}] does not exist.");
        }

        DB::transaction(function () use ($tableName, $rows): void {
            foreach ($rows as $row) {
                DB::table($tableName)->updateOrInsert(['id' => $row['id']], $row);
            }
        });

        return count($rows);
    }

    /**
     * @return array<int, array{name: string, size: int, modified_at: string, path: string}>
     */
    public function listBackups(): array
    {
        $files = File::files($this->backupDirectory());

        return collect($files)
            ->filter(static fn ($file): bool => $file->getExtension() === 'zip')
            ->sortByDesc(static fn ($file): int => $file->getMTime())
            ->map(static fn ($file): array => [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'modified_at' => \App\Support\LocaleHelper::formatDateTime(\Carbon\Carbon::createFromTimestamp($file->getMTime()), true),
                'path' => $file->getPathname(),
            ])
            ->values()
            ->all();
    }
}
