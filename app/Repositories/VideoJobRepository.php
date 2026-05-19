<?php

namespace App\Repositories;

use App\Models\VideoJob;
use Illuminate\Support\Arr;

class VideoJobRepository
{
    public function create(array $data)
    {
        return VideoJob::create($data);
    }

    public function findWithAssets(int $id)
    {
        return VideoJob::with('assets')->find($id);
    }

    public function updateStatus(int $id, string $status, ?string $output_path = null)
    {
        $job = VideoJob::find($id);
        if ($job) {
            return $job->update([
                'status' => $status,
                'output_path' => $output_path ?? $job->output_path,
            ]);
        }
        return false;
    }

    public function logError(int $id, string $error)
    {
        VideoJob::where('id', $id)->update([
            'status' => "fail",
            'error_log' => $error
        ]);
    }

    public function getLatestByUser(int $userId, int $limit = 10)
    {
        return VideoJob::where('user_id', $userId)->latest()->limit($limit)->get();
    }
}
