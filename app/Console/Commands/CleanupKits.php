<?php

namespace App\Console\Commands;

use App\Models\Generation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('kit:cleanup')]
#[Description('Supprime les kits temporaires de plus d\'une heure (TTL 1h).')]
class CleanupKits extends Command
{
    public function handle(): int
    {
        $base = storage_path('app/tmp');
        if (! is_dir($base)) {
            $this->info('Rien à nettoyer.');

            return self::SUCCESS;
        }

        $cutoff = Carbon::now()->subHour()->getTimestamp();
        $removed = 0;

        foreach (glob("{$base}/*", GLOB_ONLYDIR) ?: [] as $dir) {
            if (filemtime($dir) < $cutoff) {
                $this->deleteDirectory($dir);
                $removed++;
            }
        }

        Generation::where('created_at', '<', Carbon::now()->subHour())->delete();

        $this->info("Kits nettoyés : {$removed}.");

        return self::SUCCESS;
    }

    private function deleteDirectory(string $dir): void
    {
        foreach (glob("{$dir}/*") ?: [] as $item) {
            is_dir($item) ? $this->deleteDirectory($item) : @unlink($item);
        }
        @rmdir($dir);
    }
}
