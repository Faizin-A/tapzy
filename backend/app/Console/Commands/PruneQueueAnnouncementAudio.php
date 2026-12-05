<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneQueueAnnouncementAudio extends Command
{
    protected $signature = 'tts:prune-cache';

    protected $description = 'Remove expired private queue-announcement audio cache files';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('tts');
        $lock = fopen($disk->path('tts-retention.lock'), 'c');

        if ($lock === false) {
            $this->error('Unable to open the TTS retention lock.');

            return self::FAILURE;
        }

        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            $this->info('Skipped pruning because an audio response is in progress.');

            return self::SUCCESS;
        }

        try {
            $cacheCutoff = now()->subDays((int) config('services.tts.cache_retention_days', 30))->timestamp;
            $temporaryCutoff = now()->subDay()->timestamp;
            $pruned = 0;

            foreach ($disk->allFiles('tts') as $path) {
                $filename = basename($path);
                $isCache = preg_match('/^[a-f0-9]{64}\.mp3$/D', $filename) === 1;
                $isStaleTemporary = preg_match('/^tmp-[a-f0-9-]{36}\.mp3$/D', $filename) === 1;

                if (! $isCache && ! $isStaleTemporary) {
                    continue;
                }

                $cutoff = $isCache ? $cacheCutoff : $temporaryCutoff;
                if ($disk->lastModified($path) < $cutoff && $disk->delete($path)) {
                    $pruned++;
                }
            }

            $this->info("Removed {$pruned} expired TTS cache file(s).");

            return self::SUCCESS;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
