<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MediaAsset extends Model
{
    protected $fillable = [
        'video_job_id',
        'asset_type',
        'file_path',
    ];

    public function videoJob()
    {
        return $this->belongsTo(VideoJob::class);
    }
}
