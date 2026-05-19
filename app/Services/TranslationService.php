<?php
namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TranslationService
{
    public function translateToBurmese(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            throw new Exception('Empty source text for translation.');
        }

        $openApiKey = $this->resolveOpenAiKey();
        $errors = [];
        try {
            if (empty($openApiKey)) {
                $errors[] = 'OPEN_API_KEY missing';
                throw new Exception('OPEN_API_KEY missing');
            }

            $fallbackResponse = Http::withToken($openApiKey)
                ->timeout(30)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => 'gpt-4o-mini',
                    'temperature' => 0.2,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'You are a professional movie recap translator. Translate English text into natural, engaging Burmese movie-recap style. Keep names and numbers accurate. Return only Burmese text.',
                        ],
                        [
                            'role' => 'user',
                            'content' => $text,
                        ],
                    ],
                ]);

            if ($fallbackResponse->successful()) {
                $translated = trim((string) data_get($fallbackResponse->json(), 'choices.0.message.content', ''));
                if ($translated !== '') {
                    Log::info('Translation completed via OpenAI fallback.');
                    return $translated;
                }
            }

            $errorMessage = (string) (data_get($fallbackResponse->json(), 'error.message') ?? ('Status: ' . $fallbackResponse->status()));
            $errors[] = 'OpenAI fallback failed: ' . str_replace(["\r", "\n"], ' ', $errorMessage);
        } catch (Exception $e) {
            $errors[] = 'OpenAI fallback exception: ' . str_replace(["\r", "\n"], ' ', $e->getMessage());
        }

        // Free fallback 1: LibreTranslate
        try {
            $libre = Http::timeout(20)->asForm()->post('https://libretranslate.de/translate', [
                'q' => $text,
                'source' => 'en',
                'target' => 'my',
                'format' => 'text',
            ]);

            if ($libre->successful()) {
                $translated = trim((string) data_get($libre->json(), 'translatedText', ''));
                if ($translated !== '') {
                    Log::info('Translation completed via LibreTranslate fallback.');
                    return $translated;
                }
            }

            $errors[] = 'LibreTranslate failed: Status ' . $libre->status();
        } catch (Exception $e) {
            $errors[] = 'LibreTranslate exception: ' . str_replace(["\r", "\n"], ' ', $e->getMessage());
        }

        // Free fallback 2: MyMemory
        try {
            $memory = Http::timeout(20)->get('https://api.mymemory.translated.net/get', [
                'q' => $text,
                'langpair' => 'en|my',
            ]);

            if ($memory->successful()) {
                $translated = trim((string) data_get($memory->json(), 'responseData.translatedText', ''));
                if ($translated !== '') {
                    Log::info('Translation completed via MyMemory fallback.');
                    return $translated;
                }
            }

            $errors[] = 'MyMemory failed: Status ' . $memory->status();
        } catch (Exception $e) {
            $errors[] = 'MyMemory exception: ' . str_replace(["\r", "\n"], ' ', $e->getMessage());
        }

        throw new Exception('Translation failed. ' . implode(' | ', $errors));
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

        if (empty($key)) {
            $key = $this->readEnvValue('OPEN_API_KEY') ?: $this->readEnvValue('OPENAI_API_KEY');
        }

        return trim((string) $key);
    }

    private function readEnvValue(string $name): ?string
    {
        $envPath = base_path('.env');
        if (!is_file($envPath)) {
            return null;
        }

        $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return null;
        }

        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '#')) {
                continue;
            }
            if (!str_starts_with($line, $name . '=')) {
                continue;
            }
            $value = substr($line, strlen($name) + 1);
            return trim($value, " \t\n\r\0\x0B\"'");
        }

        return null;
    }
}