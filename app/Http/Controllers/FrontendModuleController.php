<?php

namespace App\Http\Controllers;

use App\Http\Requests\FrontendModuleJobRequest;
use App\Http\Resources\VideoJobResource;
use App\Models\VideoJob;
use App\Services\VideoAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class FrontendModuleController extends Controller
{
    private const MODULE_TO_ASSET = [
        'download' => 'download',
        'transcription' => 'transcription',
        'translation' => 'translation',
        'voice-over' => 'voice-over',
    ];

    private const MODULE_ALIASES = [
        'download' => 'download',
        'transcription' => 'transcription',
        'translation' => 'translation',
        'voice-over' => 'voice-over',
        'transcript' => 'transcription',
        'translate' => 'translation',
        'voiceover' => 'voice-over',
        'voice_over' => 'voice-over',
    ];

    public function __construct(protected VideoAiService $service)
    {
    }

    public function index(string $module): JsonResponse
    {
        $module = $this->validateModule($module);

        if ($module === null) {
            return $this->unsupportedModuleResponse();
        }

        $jobs = VideoJob::with('assets')
            ->where('type', $module)
            ->latest()
            ->get();

        return response()->json([
            'module' => $module,
            'asset_type' => self::MODULE_TO_ASSET[$module],
            'data' => VideoJobResource::collection($jobs),
        ]);
    }

    public function store(FrontendModuleJobRequest $request, string $module): JsonResponse
    {
        $module = $this->validateModule($module);

        if ($module === null) {
            return $this->unsupportedModuleResponse();
        }

        $payload = $request->validated();
        $payload['type'] = $module;

        $job = $this->service->initiateJob($payload, Auth::id() ?? 1);

        return response()->json([
            'status' => 'success',
            'module' => $module,
            'asset_type' => self::MODULE_TO_ASSET[$module],
            'data' => new VideoJobResource($job),
        ], 201);
    }

    public function show(string $module, string $id): JsonResponse
    {
        $module = $this->validateModule($module);

        if ($module === null) {
            return $this->unsupportedModuleResponse();
        }

        $job = $this->service->getJobDetails((int) $id);

        if (!$job || $job->type !== $module) {
            return response()->json([
                'message' => 'Job not found for this module.',
            ], 404);
        }

        return response()->json([
            'module' => $module,
            'asset_type' => self::MODULE_TO_ASSET[$module],
            'data' => new VideoJobResource($job),
            'result' => $this->resolveModuleResult($job, $module),
        ]);
    }

    private function validateModule(string $module): ?string
    {
        $normalized = strtolower(trim($module));
        if (isset(self::MODULE_TO_ASSET[$normalized])) {
            return $normalized;
        }

        $alias = self::MODULE_ALIASES[$normalized] ?? null;
        if (is_string($alias) && isset(self::MODULE_TO_ASSET[$alias])) {
            return $alias;
        }

        return null;
    }

    private function unsupportedModuleResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Unsupported module.',
            'supported_modules' => array_keys(self::MODULE_TO_ASSET),
        ], 422);
    }

    private function resolveModuleResult(VideoJob $job, string $module): ?array
    {
        $assetType = self::MODULE_TO_ASSET[$module] ?? null;
        if ($assetType === null) {
            return null;
        }

        $asset = $job->assets->firstWhere('asset_type', $assetType);

        if (!$asset) {
            return null;
        }

        return [
            'asset_type' => $asset->asset_type,
            'file_path' => $asset->file_path,
            'file_url' => asset('storage/' . $asset->file_path),
        ];
    }
}
