<?php

namespace App\Http\Controllers;

use App\Http\Requests\VideoJobRequest;
use App\Http\Resources\VideoJobResource;
use App\Models\VideoJob;
use App\Services\VideoAiService;
use Illuminate\Http\Request;

class VideoJobController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function __construct(protected VideoAiService $service)
    {}
    public function index()
    {
        $jobs = VideoJob::with('assets')->get();
        return response()->json([
            'data' => VideoJobResource::collection($jobs),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(VideoJobRequest $request)
    {
        $job = $this->service->initiateJob($request->validated(), auth()->id() ?? 1);
        return response()->json(
            ['status' => 'success', 'data' => new VideoJobResource($job)],
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $job = $this->service->getJobDetails($id);
        if(!$job){
            return response()->json([
                'message' => 'Job not found',
            ], 404);
        }
        return response()->json([
            'data' => new VideoJobResource($job),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
