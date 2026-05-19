<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VideoJobResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'type' => strtoupper($this->type),
            'status' => $this->status,
            'output_path' => $this->output_path ? asset('storage/' . $this->output_path) : null,
            'assets' => $this->whenLoaded('assets', function () {
                return $this->assets->map(function ($asset) {
                    return [
                        'id' => $asset->id,
                        'asset_type' => $asset->asset_type,
                        'file_path' => $asset->file_path,
                        'file_url' => asset('storage/' . $asset->file_path),
                    ];
                });
            }),
            'created_at' => $this->created_at->toDateTimeString(),
        ];
    }
}
