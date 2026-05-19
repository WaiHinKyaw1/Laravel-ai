<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;

class MediaProcessingService
{
    protected string $ffmpegPath;
    protected string $ytdlpPath;
    protected string $ffprobePath;

    public function __construct()
    {
        $this->ffmpegPath = config('services.ffmpeg.path', env('FFMPEG_PATH', 'ffmpeg'));
        $this->ytdlpPath = config('services.ytdlp.path', env('YTDLP_PATH', 'yt-dlp'));
        $this->ffprobePath = config('services.ffprobe.path', env('FFPROBE_PATH', 'ffprobe'));
    }

    public function getDuration(string $filePath): float
    {
        $command = [
            $this->ffprobePath,
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $filePath
        ];

        $process = new Process($command);
        $process->run();

        if (!$process->isSuccessful()) {
            Log::error("Duration measurement failed for: $filePath");
            return 0;
        }

        return (float) trim($process->getOutput());
    }

    /**
     * အသံနှင့် ဗီဒီယိုကို အချိန်ကိုက်ညှိ၍ ပေါင်းစပ်ခြင်း (၂ ဆင့်ခွဲထားသော နည်းလမ်းသစ်)
     */
    public function replaceAudio(string $videoPath, string $audioPath, string $outputPath): void
    {
        $this->validateFile($videoPath, "Input Video");
        $this->validateFile($audioPath, "Input Audio");

        $vDuration = $this->getDuration($videoPath);
        $aDuration = $this->getDuration($audioPath);

        if ($vDuration <= 0 || $aDuration <= 0) {
            throw new Exception("ဖိုင်ကြာချိန် တိုင်းတာ၍မရပါ။ V: $vDuration, A: $aDuration");
        }

        // Speed Ratio တွက်ချက်ခြင်း
        $ratio = $aDuration / $vDuration;
        Log::info("Syncing - Video({$vDuration}s), Audio({$aDuration}s), Ratio: {$ratio}");

        // ယာယီ Sync လုပ်ထားသော အသံဖိုင်အတွက် Path
        $syncedAudioPath = dirname($audioPath) . '/' . uniqid('synced_audio_') . '.mp3';

        try {
            // ==========================================
            // အဆင့် ၁: အသံဖိုင်ကို Speed အရင်ညှိခြင်း (Separate Step)
            // ==========================================
            $audioFilter = $this->buildAtempoFilter($ratio);
            
            $syncAudioCommand = [
                $this->ffmpegPath,
                '-y',
                '-i', $audioPath,
                '-filter:a', $audioFilter,
                '-ar', '44100', // Sample rate ကို standard ပြန်ထားသည်
                '-c:a', 'libmp3lame',
                '-q:a', '2',
                $syncedAudioPath
            ];
            
            $this->runProcess($syncAudioCommand, "Audio Speed Sync Process");
            $this->validateFile($syncedAudioPath, "Synced Temp Audio");

            // ==========================================
            // အဆင့် ၂: Speed ညှိပြီးသား အသံနှင့် ဗီဒီယိုကို ပေါင်းစပ်ခြင်း
            // ==========================================
            $mergeCommand = [
                $this->ffmpegPath,
                '-y',
                '-i', $videoPath,           // Input 0 (Video)
                '-i', $syncedAudioPath,     // Input 1 (Synced Audio)
                '-map', '0:v:0',            // Video ရဲ့ ပထမဆုံး Stream ကိုပဲ ယူမည် (Cover image များ မပါစေရန်)
                '-map', '1:a:0',            // Audio ရဲ့ ပထမဆုံး Stream ကိုပဲ ယူမည်
                '-c:v', 'copy',             // Video ကို မူရင်းအတိုင်း ထားမည်
                '-c:a', 'aac',              // Audio ကို aac ဖြင့် ဗီဒီယိုထဲ ထည့်မည်
                '-b:a', '192k',
                '-shortest',                // အတိုဆုံးဖိုင်အတိုင်း ဖြတ်မည်
                $outputPath
            ];

            $this->runProcess($mergeCommand, "Final Video Audio Merge Process");
            $this->validateFile($outputPath, "Output Final Video");

        } finally {
            // အသုံးပြုပြီးသော Temp Audio ကို ပြန်ဖျက်ပါ
            if (File::exists($syncedAudioPath)) {
                File::delete($syncedAudioPath);
            }
        }
    }

    private function buildAtempoFilter(float $ratio): string
    {
        $filters = [];
        $tempRatio = $ratio;

        while ($tempRatio > 2.0) {
            $filters[] = "atempo=2.0";
            $tempRatio /= 2.0;
        }
        while ($tempRatio < 0.5) {
            $filters[] = "atempo=0.5";
            $tempRatio /= 0.5;
        }
        $filters[] = "atempo=" . number_format($tempRatio, 4);

        return implode(',', $filters);
    }

    public function downloadVideo(string $url, string $savePath): void
    {
        $downloadCommands = [
            // Default strategy
            [
                $this->ytdlpPath,
                '--no-check-certificate',
                '--format', 'mp4/bestvideo+bestaudio/best',
                '--output', $savePath,
                '--quiet',
                '--no-warnings',
                '--retries', '5',
                '--extractor-retries', '3',
                '--socket-timeout', '30',
                $url
            ],
            // Fallback for TLS / handshake issues (common on TikTok in some networks)
            [
                $this->ytdlpPath,
                '--no-check-certificate',
                '--force-ipv4',
                '--impersonate', 'chrome',
                '--format', 'mp4/bestvideo+bestaudio/best',
                '--output', $savePath,
                '--quiet',
                '--no-warnings',
                '--retries', '8',
                '--extractor-retries', '5',
                '--socket-timeout', '45',
                $url
            ],
        ];

        try {
            Log::info("Starting download: $url");
            $lastError = null;

            foreach ($downloadCommands as $index => $command) {
                $strategy = $index === 0 ? 'default' : 'tls_fallback';
                $process = new Process($command);
                $process->setTimeout(1200);
                $process->run();

                if ($process->isSuccessful()) {
                    Log::info("Download completed successfully. Strategy: {$strategy}");
                    $lastError = null;
                    break;
                }

                $lastError = trim($process->getErrorOutput()) ?: trim($process->getOutput()) ?: 'Unknown download error';
                Log::warning("Download attempt failed. Strategy: {$strategy}. Error: {$lastError}");
            }

            if ($lastError !== null) {
                throw new Exception("Download error: {$lastError}");
            }

            $this->validateFile($savePath, "Downloaded Video");
        } catch (Exception $e) {
            if (file_exists($savePath)) @unlink($savePath);
            throw $e;
        }
    }

    public function extractAudio(string $videoPath, string $audioPath): void
    {
        $this->validateFile($videoPath, "Input Video");
        $command = [
            $this->ffmpegPath, '-y', '-i', $videoPath,
            '-vn', '-ar', '44100', '-ac', '2', '-b:a', '192k', '-f', 'mp3',
            $audioPath
        ];
        $this->runProcess($command, "Audio Extraction");
    }

    private function runProcess(array $command, string $actionName): void
    {
        $process = new Process($command);
        $process->setTimeout(1200); 

        try {
            $process->mustRun();
            Log::info("$actionName completed successfully.");
        } catch (ProcessFailedException $e) {
            $error = $process->getErrorOutput() ?: $e->getMessage();
            Log::error("$actionName failed: " . $error);
            throw new Exception("$actionName error: " . $error);
        }
    }

    private function validateFile(string $path, string $label): void
    {
        if (!file_exists($path) || filesize($path) === 0) {
            throw new Exception("$label file is missing or empty: $path");
        }
    }
}