<?php

namespace App\Services\Merchant;

use App\Models\Queue;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class QueueAnnouncementAudioService
{
    private const DIGIT_WORDS = [
        '0' => 'nol',
        '1' => 'satu',
        '2' => 'dua',
        '3' => 'tiga',
        '4' => 'empat',
        '5' => 'lima',
        '6' => 'enam',
        '7' => 'tujuh',
        '8' => 'delapan',
        '9' => 'sembilan',
    ];

    public function buildAnnouncementText(Queue $queue): string
    {
        $spokenNumber = $this->formatSpokenQueueNumber((string) $queue->formatted_number);
        if ($spokenNumber === '') {
            return '';
        }

        return "Nomor antrean {$spokenNumber}.";
    }

    public function audioResponse(Queue $queue): StreamedResponse
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('tts');
        $lock = fopen($disk->path('tts-retention.lock'), 'c');

        if ($lock === false || ! flock($lock, LOCK_SH)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('Tidak dapat mengakses cache audio antrean.');
        }

        try {
            $path = $this->getOrCreateAudioPath($queue);
            $audio = fopen($path, 'rb');

            if ($audio === false) {
                throw new RuntimeException('Audio pengumuman antrean tidak dapat dibaca.');
            }

            return response()->stream(function () use ($audio, $lock): void {
                try {
                    fpassthru($audio);
                } finally {
                    fclose($audio);
                    flock($lock, LOCK_UN);
                    fclose($lock);
                }
            }, 200, [
                'Content-Type' => 'audio/mpeg',
                'Cache-Control' => 'private, max-age=3600',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (Throwable $exception) {
            flock($lock, LOCK_UN);
            fclose($lock);
            throw $exception;
        }
    }

    public function getOrCreateAudioPath(Queue $queue): string
    {
        $text = $this->buildAnnouncementText($queue);
        if ($text === '') {
            throw new RuntimeException('Nomor antrean tidak valid untuk pengumuman suara.');
        }

        $voice = (string) config('services.tts.voice', 'id-ID-GadisNeural');
        $disk = Storage::disk('local');
        $cachePath = 'tts/'.hash('sha256', $voice.'|'.$text).'.mp3';

        if ($disk->exists($cachePath) && $disk->size($cachePath) > 0) {
            return $disk->path($cachePath);
        }

        $disk->makeDirectory('tts');
        $tempRelativePath = 'tts/tmp-'.Str::uuid().'.mp3';
        $tempAbsolutePath = $disk->path($tempRelativePath);

        try {
            $binary = (string) config('services.tts.binary', base_path('tts/.venv/bin/edge-tts'));
            if ($binary === '' || ! is_executable($binary)) {
                throw new RuntimeException('Binary TTS belum terpasang pada runtime.');
            }

            $result = Process::timeout(12)->run([
                $binary,
                '--voice',
                $voice,
                '--text',
                $text,
                '--write-media',
                $tempAbsolutePath,
            ]);

            if (! $result->successful() || ! is_file($tempAbsolutePath) || filesize($tempAbsolutePath) === 0) {
                throw new RuntimeException('Gagal menghasilkan audio pengumuman antrean.');
            }

            $contents = file_get_contents($tempAbsolutePath);
            if ($contents === false || $contents === '') {
                throw new RuntimeException('Audio pengumuman antrean kosong.');
            }

            $disk->put($cachePath, $contents);

            return $disk->path($cachePath);
        } finally {
            @unlink($tempAbsolutePath);
        }
    }

    private function formatSpokenQueueNumber(string $formattedNumber): string
    {
        $raw = trim($formattedNumber);
        if ($raw === '') {
            return '';
        }

        $parts = array_values(array_filter(array_map('trim', explode('-', $raw)), fn (string $part): bool => $part !== ''));

        $spokenParts = array_map(function (string $part): string {
            $chars = preg_split('//u', $part, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $mapped = array_map(fn (string $char): string => self::DIGIT_WORDS[$char] ?? $char, $chars);

            return trim((string) preg_replace('/\s+/', ' ', implode(' ', $mapped)));
        }, $parts);

        return implode(', ', $spokenParts);
    }
}
