<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImageResource extends JsonResource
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
            'filename' => $this->filename,
            'title' => $this->title,
            'caption' => $this->caption,
            'alt_text' => $this->alt_text,
            'mime_type' => $this->mime_type,
            'dimensions' => [
                'width' => $this->width,
                'height' => $this->height,
                'aspect_ratio' => $this->width > 0 ? round($this->width / $this->height, 2) : null,
            ],
            'size_bytes' => $this->size_bytes,
            'size_human' => $this->getSizeForHumans(),
            'privacy' => $this->privacy,
            'license' => $this->license,
            'attribution' => $this->attribution,
            'urls' => [
                'original' => $this->getOriginalUrl(),
                'thumbnails' => $this->getThumbnailUrls(),
                'optimized' => $this->getOptimizedUrl(),
            ],
            'metadata' => [
                'camera_make' => $this->camera_make,
                'camera_model' => $this->camera_model,
                'focal_length' => $this->focal_length,
                'aperture' => $this->aperture,
                'iso' => $this->iso,
                'shutter_speed' => $this->shutter_speed,
                'taken_at' => $this->taken_at?->format('Y-m-d H:i:s'),
                'location' => $this->gps_latitude && $this->gps_longitude ? [
                    'latitude' => $this->gps_latitude,
                    'longitude' => $this->gps_longitude,
                ] : null,
            ],
            'processing' => [
                'status' => $this->processing_status,
                'processed_at' => $this->processed_at?->format('Y-m-d H:i:s'),
                'batch_id' => $this->batch_id,
                'error' => $this->processing_error,
            ],
            'statistics' => [
                'view_count' => $this->view_count ?? 0,
                'like_count' => $this->like_count ?? 0,
            ],
            'relationships' => [
                'uploader' => new UserResource($this->whenLoaded('uploader')),
                'albums' => $this->whenLoaded('albums'),
                'tags' => $this->whenLoaded('tags'),
                'comments_count' => $this->whenCounted('comments'),
                'likes_count' => $this->whenCounted('likes'),
            ],
            'timestamps' => [
                'uploaded_at' => $this->uploaded_at?->format('Y-m-d H:i:s'),
                'created_at' => $this->created_at->format('Y-m-d H:i:s'),
                'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
            ],
        ];
    }

    /**
     * Get human readable file size
     */
    protected function getSizeForHumans(): string
    {
        $bytes = $this->size_bytes;
        $units = ['B', 'KB', 'MB', 'GB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }

    /**
     * Get original image URL
     */
    protected function getOriginalUrl(): ?string
    {
        if (!$this->storage_path) {
            return null;
        }

        return config('filesystems.disks.s3.url') . '/' . $this->storage_path;
    }

    /**
     * Get thumbnail URLs
     */
    protected function getThumbnailUrls(): array
    {
        if (!$this->thumbnails) {
            return [];
        }

        $urls = [];
        $baseUrl = config('filesystems.disks.s3.url');

        foreach ($this->thumbnails as $size => $path) {
            $urls[$size] = $baseUrl . '/' . $path;
        }

        return $urls;
    }

    /**
     * Get optimized image URL
     */
    protected function getOptimizedUrl(): ?string
    {
        if (!$this->optimized_path) {
            return null;
        }

        return config('filesystems.disks.s3.url') . '/' . $this->optimized_path;
    }
}
