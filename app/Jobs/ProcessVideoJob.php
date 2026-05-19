<?php

namespace App\Jobs;

use App\Models\MediaAsset;
use App\Models\VideoJob;
use App\Services\DubbingService;
use App\Services\MediaProcessingService;
use App\Services\TranscriptionService;
use App\Services\TranslationService;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;

class ProcessVideoJob implements ShouldQueue
{
    use Queueable;

    protected $videoJob;

    public function __construct(VideoJob $videoJob)
    {
        $this->videoJob = $videoJob;
    }

    public function handle(
        MediaProcessingService $mediaService,
        TranscriptionService $transcriptionService,
        TranslationService $translateService,
        DubbingService $dubbingService
    ): void {
        try {
            $this->videoJob->update(['status' => "processing"]);

            $tempId = "Job_" . $this->videoJob->id;
            
            // Path များအား Windows/Linux format မှန်စေရန် Public folder အောက်တွင် သိမ်းဆည်းခြင်း
            $tempDir = storage_path("app/public/temp");
            $mediaDir = storage_path("app/public/media");

            if (!File::exists($tempDir)) File::makeDirectory($tempDir, 0777, true);
            if (!File::exists($mediaDir)) File::makeDirectory($mediaDir, 0777, true);

            $videoPath = $tempDir . "/{$tempId}_video.mp4";
            $audioPath = $tempDir . "/{$tempId}_audio.mp3";
            $dubbedAudioPath = $tempDir . "/{$tempId}_dubbed.mp3";
            $transcriptPath = $mediaDir . "/{$tempId}_transcript.txt";
            $translationPath = $mediaDir . "/{$tempId}_translation.txt";
            $downloadedVideoPath = $mediaDir . "/source_{$tempId}.mp4";
            $outputPath = $mediaDir . "/final_{$tempId}.mp4";

            // ၁။ ဒေါင်းလုဒ်ဆွဲခြင်း
            $this->videoJob->update(['status' => "downloading"]);
            $mediaService->downloadVideo($this->videoJob->url, $videoPath);
            File::copy($videoPath, $downloadedVideoPath);

            // ၂။ အသံထုတ်ယူခြင်း
            $this->videoJob->update(['status' => "extracting_audio"]);
            $mediaService->extractAudio($videoPath, $audioPath);

            // ၃။ စာသားပြောင်းလဲခြင်း
            $this->videoJob->update(['status' => "transcribing"]);
            $transcription = $transcriptionService->transcribe($audioPath);
            $engText = $transcription['text'] ?? "";
            File::put($transcriptPath, $engText);

            if (empty($engText)) {
                throw new Exception("Transcription resulted in empty text. Video ထဲတွင် စကားပြောသံ မပါဝင်ခြင်း ဖြစ်နိုင်ပါသည်။");
            }

            // ၄။ ဘာသာပြန်ခြင်း
            $this->videoJob->update(['status' => "translating"]);
            $burmeseText = $translateService->translateToBurmese($engText);
            File::put($translationPath, $burmeseText);

            // ၅။ အသံအသစ်ဖန်တီးခြင်း (Dubbing)
            $this->videoJob->update(['status' => "dubbing"]);
            $dubbingService->generateBurmeseVoice($burmeseText, $dubbedAudioPath);

            // ၆။ ဗီဒီယိုနှင့် အသံအသစ် ပေါင်းစပ်ခြင်း
            $this->videoJob->update(['status' => "merging"]);
            $mediaService->replaceAudio($videoPath, $dubbedAudioPath, $outputPath);

            // ၇။ အောင်မြင်စွာ ပြီးဆုံးခြင်း
            $this->videoJob->update([
                'status' => "completed",
                'output_path' => "media/final_{$tempId}.mp4",
                'processed_at' => now()
            ]);

            MediaAsset::where('video_job_id', $this->videoJob->id)->delete();
            MediaAsset::insert([
                [
                    'video_job_id' => $this->videoJob->id,
                    'asset_type' => 'download',
                    'file_path' => "media/source_{$tempId}.mp4",
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'video_job_id' => $this->videoJob->id,
                    'asset_type' => 'transcription',
                    'file_path' => "media/{$tempId}_transcript.txt",
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'video_job_id' => $this->videoJob->id,
                    'asset_type' => 'translation',
                    'file_path' => "media/{$tempId}_translation.txt",
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'video_job_id' => $this->videoJob->id,
                    'asset_type' => 'voice-over',
                    'file_path' => "temp/{$tempId}_dubbed.mp3",
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            // Temp ဖိုင်များ ရှင်းလင်းခြင်း
            // $this->cleanupFiles([$videoPath, $audioPath, $dubbedAudioPath]);
            
            Log::info("Video Job Success: ID {$this->videoJob->id} completed.");

        } catch (Exception $e) {
            Log::error("Video Job error (ID: {$this->videoJob->id}): " . $e->getMessage());
            
            $this->videoJob->update([
                'status' => "fail",
                'error_log' => $e->getMessage()
            ]);
        }
    }

    private function cleanupFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if (File::exists($path)) {
                @unlink($path);
            }
        }
    }
}