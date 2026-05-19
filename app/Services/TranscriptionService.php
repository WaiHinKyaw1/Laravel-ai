<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TranscriptionService
{
    /**
     * Groq Cloud (Whisper) ကိုသုံးပြီး Audio မှ Text သို့ ပြောင်းခြင်း
     */
    public function transcribe(string $audioPath): array
    {
        $apiKey = config('services.groq.key') ?? env("GROQ_API_KEY");
        
        if (!$apiKey) {
            throw new Exception("Groq API Key မရှိသေးပါ။ .env ဖိုင်ထဲတွင် GROQ_API_KEY ကို ထည့်ပေးပါ။");
        }

        if (!file_exists($audioPath)) {
            throw new Exception("အသံဖိုင်ကို ရှာမတွေ့ပါ: " . $audioPath);
        }

        try {
            // Groq API သို့ File ပေးပို့ခြင်း
            $response = Http::withToken($apiKey)
                ->attach(
                    'file', 
                    file_get_contents($audioPath), 
                    basename($audioPath)
                )
                ->post('https://api.groq.com/openai/v1/audio/transcriptions', [
                    'model' => 'whisper-large-v3', // Groq အတွက် အကောင်းဆုံး model
                    'language' => 'en',
                    'response_format' => 'json'
                ]);

            if (!$response->successful()) {
                Log::error("Groq Transcription Failed: " . $response->body());
                throw new Exception("Transcription Error: " . ($response->json()['error']['message'] ?? 'Unknown Error'));
            }

            return $response->json();

        } catch (Exception $e) {
            Log::error("Transcription Service Exception: " . $e->getMessage());
            throw $e;
        }
    }
}