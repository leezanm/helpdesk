<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Trim the `notifications` table (the in-app bell).
 *
 * Nothing ever deleted from it, so it only grows: a single production user was
 * sitting on 3,657 unread rows. Every row is also re-read by the bell's
 * 30-second poll, so the table is on the hot path, not just disk weight.
 *
 * Read notifications are pruned sooner than unread ones: an unread row may
 * still be something the user has not seen yet, so it is kept far longer and
 * can be switched off entirely with --unread-days=0.
 */
class PruneNotifications extends Command
{
    protected $signature = 'notifications:prune
        {--read-days=90 : Buang notifikasi yang SUDAH dibaca dan lebih lama daripada bilangan hari ini}
        {--unread-days=365 : Buang notifikasi BELUM dibaca yang lebih lama daripada bilangan hari ini (0 = kekalkan semua)}
        {--chunk=1000 : Bilangan baris dipadam setiap kitaran}
        {--dry-run : Kira sahaja, jangan padam apa-apa}';

    protected $description = 'Buang notifikasi lama daripada jadual notifications';

    public function handle(): int
    {
        $readDays = (int) $this->option('read-days');
        $unreadDays = (int) $this->option('unread-days');
        $chunk = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');

        if ($readDays < 1) {
            $this->error('--read-days mesti sekurang-kurangnya 1.');

            return self::FAILURE;
        }

        $read = $this->prune(
            fn ($q) => $q->whereNotNull('read_at')->where('created_at', '<', now()->subDays($readDays)),
            $chunk,
            $dryRun
        );
        $this->line(($dryRun ? 'Akan dibuang' : 'Dibuang').": {$read} notifikasi dibaca (> {$readDays} hari).");

        $unread = 0;
        if ($unreadDays > 0) {
            $unread = $this->prune(
                fn ($q) => $q->whereNull('read_at')->where('created_at', '<', now()->subDays($unreadDays)),
                $chunk,
                $dryRun
            );
            $this->line(($dryRun ? 'Akan dibuang' : 'Dibuang').": {$unread} notifikasi belum dibaca (> {$unreadDays} hari).");
        } else {
            $this->line('Notifikasi belum dibaca dikekalkan (--unread-days=0).');
        }

        $this->info('Baki dalam jadual: '.DB::table('notifications')->count().' notifikasi.');

        return self::SUCCESS;
    }

    /**
     * Delete in batches of primary keys. The ids are selected first and removed
     * with whereIn rather than "DELETE ... LIMIT", which SQLite does not support
     * in a default build — so the same code runs under MySQL and the test suite.
     */
    private function prune(callable $constrain, int $chunk, bool $dryRun): int
    {
        if ($dryRun) {
            return $constrain(DB::table('notifications'))->count();
        }

        $deleted = 0;

        do {
            $ids = $constrain(DB::table('notifications'))->limit($chunk)->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $deleted += DB::table('notifications')->whereIn('id', $ids)->delete();
        } while ($ids->count() === $chunk);

        return $deleted;
    }
}
