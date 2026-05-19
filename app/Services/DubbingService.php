<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DubbingService
{
    /**
     * Edge-TTS ကို အသုံးပြု၍ မြန်မာအသံဖိုင် စနစ်တကျ ဖန်တီးရန်။
     * ဤ Code သည် မြန်မာစာသားများကို အင်္ဂလိပ်သံဖြင့် ဖတ်ခြင်းကို ကာကွယ်ပေးမည်ဖြစ်သည်။
     */
    public function generateBurmeseVoice(string $text, string $outputPath): void
    {
        // 1. Path format များကို Windows/Linux အလိုက် သန့်စင်ပါ
        $outputPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $outputPath);
        
        $directory = dirname($outputPath);
        if (!file_exists($directory)) {
            mkdir($directory, 0777, true);
        }

        $elevenLabsApiKey = $this->resolveElevenLabsKey();
        $elevenLabsVoiceId = trim((string) config('services.elevenlabs.voice_id', 'EXAVITQu4vr4xnSDxMaL'));
        if (!empty($elevenLabsApiKey) && $elevenLabsVoiceId !== '') {
            try {
                $elevenLabsResponse = Http::withHeaders([
                    'xi-api-key' => $elevenLabsApiKey,
                    'Accept' => 'audio/mpeg',
                    'Content-Type' => 'application/json',
                ])->timeout(90)->post("https://api.elevenlabs.io/v1/text-to-speech/{$elevenLabsVoiceId}", [
                    'text' => $text,
                    'model_id' => 'eleven_multilingual_v2',
                    'voice_settings' => [
                        'stability' => 0.45,
                        'similarity_boost' => 0.75,
                    ],
                ]);

                if ($elevenLabsResponse->successful() && !empty($elevenLabsResponse->body())) {
                    file_put_contents($outputPath, $elevenLabsResponse->body());
                    if (file_exists($outputPath) && filesize($outputPath) > 0) {
                        Log::info("Burmese Audio Generated Successfully via ElevenLabs: " . $outputPath);
                        return;
                    }
                }

                $elevenError = data_get($elevenLabsResponse->json(), 'detail.message')
                    ?? data_get($elevenLabsResponse->json(), 'detail')
                    ?? ('ElevenLabs failed with status ' . $elevenLabsResponse->status());
                Log::warning('ElevenLabs failed, falling back to TTSFree/OpenAI/Edge-TTS: ' . (is_string($elevenError) ? $elevenError : json_encode($elevenError)));
            } catch (Exception $e) {
                Log::warning('ElevenLabs exception, falling back to TTSFree/OpenAI/Edge-TTS: ' . $e->getMessage());
            }
        }

        $ttsFreeApiKey = $this->resolveTtsFreeKey();
        if (!empty($ttsFreeApiKey)) {
            try {
                $ttsFreeResponse = Http::withHeaders([
                    'Content-Type' => 'application/json',
                    'apikey' => $ttsFreeApiKey,
                ])->timeout(60)->post('https://ttsfree.com/api/v1/tts', [
                    'text' => $text,
                    'lang' => 'my-MM',
                    'voice' => 'my-MM-ThihaNeural',
                    'format' => 'mp3',
                ]);

                if ($ttsFreeResponse->successful()) {
                    if ($this->persistTtsAudioResponse($ttsFreeResponse, $outputPath)) {
                        Log::info("Burmese Audio Generated Successfully via TTSFree: " . $outputPath);
                        return;
                    }
                }

                $ttsFreeError = data_get($ttsFreeResponse->json(), 'error.message')
                    ?? data_get($ttsFreeResponse->json(), 'message')
                    ?? ('TTSFree failed with status ' . $ttsFreeResponse->status());
                Log::warning('TTSFree failed, falling back to OpenAI/Edge-TTS: ' . $ttsFreeError);
            } catch (Exception $e) {
                Log::warning('TTSFree exception, falling back to OpenAI/Edge-TTS: ' . $e->getMessage());
            }
        }

        $openApiKey = $this->resolveOpenAiKey();
        if (!empty($openApiKey)) {
            try {
                $ttsResponse = Http::withToken($openApiKey)
                    ->timeout(60)
                    ->post('https://api.openai.com/v1/audio/speech', [
                        'model' => 'gpt-4o-mini-tts',
                        'voice' => 'alloy',
                        'input' => $text,
                        'format' => 'mp3',
                        'instructions' => 'Speak in natural Burmese (Myanmar) voice with clear pronunciation.',
                    ]);

                if ($ttsResponse->successful()) {
                    file_put_contents($outputPath, $ttsResponse->body());
                    if (file_exists($outputPath) && filesize($outputPath) > 0) {
                        Log::info("Burmese Audio Generated Successfully via OpenAI TTS: " . $outputPath);
                        return;
                    }
                }

                $apiError = data_get($ttsResponse->json(), 'error.message', 'OpenAI TTS failed with status ' . $ttsResponse->status());
                Log::warning('OpenAI TTS failed, falling back to Edge-TTS: ' . $apiError);
            } catch (Exception $e) {
                Log::warning('OpenAI TTS exception, falling back to Edge-TTS: ' . $e->getMessage());
            }
        }

        // 2. ယာယီစာသားဖိုင် တည်ဆောက်ခြင်း (Edge-TTS fallback)
        $tempTextFile = $directory . DIRECTORY_SEPARATOR . uniqid('tts_text_') . '.txt';

        /**
         * အရေးကြီးဆုံးအချက် (Crucial Step):
         * UTF-8 BOM (\xEF\xBB\xBF) ကို စာသား၏ ရှေ့ဆုံးတွင် ထည့်ခြင်းဖြင့် 
         * edge-tts အား ဤသည်မှာ Unicode မြန်မာစာဖြစ်ကြောင်း အတိအလင်း ပြောပြသည်။
         */
        $bom = "\xEF\xBB\xBF";
        
        // PHP ၏ mb_convert_encoding ကို အသုံးပြု၍ စာသားသည် UTF-8 ဖြစ်ကြောင်း သေချာစေပါသည်
        $utf8_content = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        
        if (file_put_contents($tempTextFile, $bom . $utf8_content) === false) {
            throw new Exception("ယာယီစာသားဖိုင်ကို ရေးသား၍မရပါ။");
        }

        try {
            /**
             * 3. Command ခေါ်ဆိုခြင်း (Windows အထူးပြင်ဆင်ချက်)
             * 'chcp 65001' သည် Windows Terminal အား UTF-8 Encoding အဖြစ် ပြောင်းလဲစေသည်
             * ၎င်းသည် မြန်မာစာ (Non-ASCII) များကို အသံပြောင်းရာတွင် အရေးကြီးပါသည်။
             */
            $voice = "my-MM-ThihaNeural"; 
            $safeTempFile = escapeshellarg($tempTextFile);
            $safeOutput = escapeshellarg($outputPath);
            
            // Windows တွင် Unicode character များ Error မတက်စေရန် chcp 65001 ကို အရှေ့မှ ခံရပါမည်
            $command = "chcp 65001 > nul && edge-tts --voice {$voice} --file {$safeTempFile} --write-media {$safeOutput} 2>&1";
            
            Log::info("Executing Burmese TTS Command: " . $command);
            
            exec($command, $output, $returnVar);

            // 4. ဖိုင် တကယ်ထွက်လာခြင်း ရှိ/မရှိ စစ်ဆေးပါ (စက္ကန့်အနည်းငယ် စောင့်ခြင်း)
            $attempts = 0;
            while (!file_exists($outputPath) && $attempts < 10) {
                clearstatcache();
                usleep(500000); // 0.5 စက္ကန့် စောင့်ရန်
                $attempts++;
            }

            if (!file_exists($outputPath)) {
                $errorDetail = implode("\n", $output);
                Log::error("Burmese TTS Failed: " . $errorDetail);
                throw new Exception("မြန်မာအသံဖိုင် မထွက်လာပါ။ Error: " . $errorDetail);
            }

            if (filesize($outputPath) === 0) {
                unlink($outputPath);
                throw new Exception("အသံဖိုင်သည် ဗလာ (0 bytes) ဖြစ်နေပါသည်။");
            }

            Log::info("Burmese Audio Generated Successfully: " . $outputPath);

        } finally {
            // 5. အသုံးပြုပြီးသား ယာယီစာသားဖိုင်ကို ပြန်ဖျက်ပါ
            if (file_exists($tempTextFile)) {
                unlink($tempTextFile);
            }
        }
    }

    private function resolveOpenAiKey(): string
    {
        $key = config('services.openai.key')
            ?: getenv('OPEN_API_KEY')
            ?: getenv('OPENAI_API_KEY')
            ?: ($_ENV['OPEN_API_KEY'] ?? null)
            ?: ($_ENV['OPENAI_API_KEY'] ?? null)
            ?: ($_SERVER['OPEN_API_KEY'] ?? null)
            ?: ($_SERVER['OPENAI_API_KEY'] ?? null);

        return trim((string) $key);
    }

    private function resolveElevenLabsKey(): string
    {
        $key = config('services.elevenlabs.key')
            ?: getenv('ELEVENLABS_API_KEY')
            ?: ($_ENV['ELEVENLABS_API_KEY'] ?? null)
            ?: ($_SERVER['ELEVENLABS_API_KEY'] ?? null);

        return trim((string) $key);
    }

    private function resolveTtsFreeKey(): string
    {
        $key = config('services.ttsfree.key')
            ?: getenv('TTSFREE_API_KEY')
            ?: ($_ENV['TTSFREE_API_KEY'] ?? null)
            ?: ($_SERVER['TTSFREE_API_KEY'] ?? null);

        return trim((string) $key);
    }

    private function persistTtsAudioResponse($response, string $outputPath): bool
    {
        $rawBody = $response->body();
        if (!empty($rawBody) && str_starts_with($rawBody, 'ID3')) {
            file_put_contents($outputPath, $rawBody);
            return file_exists($outputPath) && filesize($outputPath) > 0;
        }

        $json = $response->json();
        $base64Audio = data_get($json, 'audio')
            ?? data_get($json, 'audio_base64')
            ?? data_get($json, 'data.audio')
            ?? data_get($json, 'result.audio');
        if (is_string($base64Audio) && $base64Audio !== '') {
            $decoded = base64_decode($base64Audio, true);
            if ($decoded !== false) {
                file_put_contents($outputPath, $decoded);
                if (file_exists($outputPath) && filesize($outputPath) > 0) {
                    return true;
                }
            }
        }

        $audioUrl = data_get($json, 'url')
            ?? data_get($json, 'audio_url')
            ?? data_get($json, 'result.url');
        if (is_string($audioUrl) && filter_var($audioUrl, FILTER_VALIDATE_URL)) {
            $download = Http::timeout(60)->get($audioUrl);
            if ($download->successful() && !empty($download->body())) {
                file_put_contents($outputPath, $download->body());
                return file_exists($outputPath) && filesize($outputPath) > 0;
            }
        }

        return false;
    }
}