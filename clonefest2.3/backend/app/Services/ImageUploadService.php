<?php

namespace App\Services;

use App\Models\Image;
use App\Jobs\ProcessImageUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Exception;

class ImageUploadService
{
    protected $imageManager;
    protected $allowedMimeTypes = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif'
    ];

    protected $maxFileSize = 10485760; // 10MB in bytes
    protected $thumbnailSizes = [
        'thumb' => [150, 150],
        'medium' => [500, 500],
        'large' => [1200, 1200]
    ];

    public function __construct()
    {
        $this->imageManager = new ImageManager(new Driver());
    }

    /**
     * Handle file upload and create image record
     */
    public function uploadImage(UploadedFile $file, array $metadata, int $userId, bool $queueProcessing = true): Image
    {
        // Validate the uploaded file
        $this->validateFile($file);

        // Generate unique filename
        $filename = $this->generateFilename($file);

        // Upload original image to S3/MinIO
        $originalPath = $this->uploadToStorage($file, 'images/' . $filename);

        if ($queueProcessing) {
            // Quick upload - just store basic info and queue processing
            $image = $this->createBasicImageRecord($file, $filename, $originalPath, $metadata, $userId);

            // Queue background processing
            ProcessImageUpload::dispatch($image, [
                'generate_thumbnails' => true,
                'optimize_image' => true,
                'extract_metadata' => true
            ])->onQueue('image-processing');

            Log::info("Queued processing for image {$image->id}");
            return $image;
        } else {
            // Synchronous processing (for testing or when queue is disabled)
            return $this->uploadImageSync($file, $filename, $originalPath, $metadata, $userId);
        }
    }

    /**
     * Create basic image record without heavy processing
     */
    protected function createBasicImageRecord(UploadedFile $file, string $filename, string $originalPath, array $metadata, int $userId): Image
    {
        // Just get basic image dimensions without full processing
        $imageSize = getimagesize($file->getRealPath());

        return Image::create([
            'filename' => $filename,
            'storage_path' => $originalPath,
            'title' => $metadata['title'] ?? null,
            'caption' => $metadata['caption'] ?? null,
            'alt_text' => $metadata['alt_text'] ?? null,
            'mime_type' => $file->getMimeType(),
            'width' => $imageSize[0] ?? 0,
            'height' => $imageSize[1] ?? 0,
            'size_bytes' => $file->getSize(),
            'license' => $metadata['license'] ?? null,
            'attribution' => $metadata['attribution'] ?? null,
            'uploaded_by' => $userId,
            'uploaded_at' => now(),
            'privacy' => $metadata['privacy'] ?? 'public',
            'processing_status' => 'pending'
        ]);
    }

    /**
     * Synchronous upload with full processing (renamed from uploadImage)
     */
    protected function uploadImageSync(UploadedFile $file, string $filename, string $originalPath, array $metadata, int $userId): Image
    {
        // Process image and extract metadata
        $imageData = $this->processImage($file);

        // Generate thumbnails
        $thumbnails = $this->generateThumbnails($file, $filename);

        // Extract EXIF data
        $exifData = $this->extractExifData($file);

        // Extract GPS coordinates and taken date from EXIF
        $gpsCoords = $this->extractGpsCoordinates($exifData);
        $takenAt = $this->extractTakenDate($exifData);

        // Create image record
        $image = Image::create([
            'filename' => $filename,
            'storage_path' => $originalPath,
            'title' => $metadata['title'] ?? null,
            'caption' => $metadata['caption'] ?? null,
            'alt_text' => $metadata['alt_text'] ?? null,
            'mime_type' => $file->getMimeType(),
            'width' => $imageData['width'],
            'height' => $imageData['height'],
            'size_bytes' => $file->getSize(),
            'exif' => $exifData,
            'taken_at' => $takenAt,
            'latitude' => $gpsCoords['latitude'],
            'longitude' => $gpsCoords['longitude'],
            'thumbnails' => $thumbnails,
            'license' => $metadata['license'] ?? null,
            'attribution' => $metadata['attribution'] ?? null,
            'uploaded_by' => $userId,
            'uploaded_at' => now(),
            'privacy' => $metadata['privacy'] ?? 'public',
            'processing_status' => 'completed',
            'processed_at' => now()
        ]);

        return $image;
    }

    /**
     * Validate uploaded file
     */
    protected function validateFile(UploadedFile $file): void
    {
        if (!$file->isValid()) {
            throw new Exception('Invalid file upload');
        }

        if (!in_array($file->getMimeType(), $this->allowedMimeTypes)) {
            throw new Exception('Unsupported file type. Allowed: JPEG, PNG, WebP, GIF');
        }

        if ($file->getSize() > $this->maxFileSize) {
            throw new Exception('File size exceeds maximum limit of 10MB');
        }
    }

    /**
     * Generate unique filename
     */
    protected function generateFilename(UploadedFile $file): string
    {
        $extension = $file->getClientOriginalExtension();
        return uniqid() . '_' . time() . '.' . $extension;
    }

    /**
     * Upload file to storage
     */
    protected function uploadToStorage(UploadedFile $file, string $path): string
    {
        $disk = Storage::disk('s3');
        $uploaded = $disk->putFileAs('', $file, $path);

        if (!$uploaded) {
            throw new Exception('Failed to upload file to storage');
        }

        return $path;
    }

    /**
     * Process image and get dimensions
     */
    protected function processImage(UploadedFile $file): array
    {
        try {
            $image = $this->imageManager->read($file->getPathname());

            return [
                'width' => $image->width(),
                'height' => $image->height(),
            ];
        } catch (Exception $e) {
            throw new Exception('Failed to process image: ' . $e->getMessage());
        }
    }

    /**
     * Generate thumbnails in different sizes
     */
    protected function generateThumbnails(UploadedFile $file, string $filename): array
    {
        $thumbnails = [];
        $disk = Storage::disk('s3');

        try {
            $image = $this->imageManager->read($file->getPathname());

            foreach ($this->thumbnailSizes as $size => [$width, $height]) {
                // Resize image maintaining aspect ratio
                $thumbnail = $image->scale(width: $width, height: $height);

                // Generate thumbnail filename
                $thumbFilename = pathinfo($filename, PATHINFO_FILENAME) . '_' . $size . '.' . pathinfo($filename, PATHINFO_EXTENSION);
                $thumbPath = 'thumbnails/' . $thumbFilename;

                // Convert to JPEG for thumbnails (smaller file size)
                $thumbnailData = $thumbnail->toJpeg(90);

                // Upload thumbnail
                $uploaded = $disk->put($thumbPath, $thumbnailData);

                if ($uploaded) {
                    $thumbnails[$size] = $thumbPath;
                }
            }
        } catch (Exception $e) {
            // Log error but don't fail upload if thumbnails fail
            \Log::warning('Failed to generate thumbnails: ' . $e->getMessage());
        }

        return $thumbnails;
    }

    /**
     * Extract EXIF data from image
     */
    protected function extractExifData(UploadedFile $file): ?array
    {
        try {
            if (function_exists('exif_read_data') && in_array($file->getMimeType(), ['image/jpeg', 'image/tiff'])) {
                $exifData = exif_read_data($file->getPathname());

                if ($exifData) {
                    // Filter and clean EXIF data
                    return $this->cleanExifData($exifData);
                }
            }
        } catch (Exception $e) {
            \Log::warning('Failed to extract EXIF data: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Clean and filter EXIF data
     */
    protected function cleanExifData(array $exifData): array
    {
        $cleanData = [];

        // Common EXIF fields to extract
        $fields = [
            'Camera' => $exifData['Model'] ?? null,
            'Make' => $exifData['Make'] ?? null,
            'DateTime' => $exifData['DateTime'] ?? null,
            'ExposureTime' => $exifData['ExposureTime'] ?? null,
            'FNumber' => $exifData['FNumber'] ?? null,
            'ISO' => $exifData['ISOSpeedRatings'] ?? null,
            'FocalLength' => $exifData['FocalLength'] ?? null,
            'Flash' => $exifData['Flash'] ?? null,
            'Orientation' => $exifData['Orientation'] ?? null,
            'WhiteBalance' => $exifData['WhiteBalance'] ?? null,
            'XResolution' => $exifData['XResolution'] ?? null,
            'YResolution' => $exifData['YResolution'] ?? null,
        ];

        // Filter out null values
        return array_filter($fields, function($value) {
            return $value !== null;
        });
    }

    /**
     * Handle batch upload
     */
    public function uploadBatch(array $files, array $sharedMetadata, int $userId): array
    {
        $results = [];

        foreach ($files as $file) {
            try {
                $results[] = [
                    'success' => true,
                    'image' => $this->uploadImage($file, $sharedMetadata, $userId),
                    'filename' => $file->getClientOriginalName()
                ];
            } catch (Exception $e) {
                $results[] = [
                    'success' => false,
                    'error' => $e->getMessage(),
                    'filename' => $file->getClientOriginalName()
                ];
            }
        }

        return $results;
    }

    /**
     * Attach tags to an image
     */
    public function attachTags(Image $image, array $tagNames): void
    {
        $tags = [];

        foreach ($tagNames as $tagName) {
            if (empty(trim($tagName))) continue;

            $tag = \App\Models\Tag::firstOrCreate([
                'name' => trim($tagName)
            ]);

            $tags[] = $tag->id;
        }

        if (!empty($tags)) {
            $image->tags()->attach($tags);
        }
    }

    /**
     * Extract GPS coordinates from EXIF data
     */
    protected function extractGpsCoordinates(?array $exifData): array
    {
        if (!$exifData || !isset($exifData['GPSLatitude']) || !isset($exifData['GPSLongitude'])) {
            return ['latitude' => null, 'longitude' => null];
        }

        $latitude = $this->convertDMSToDecimal(
            $exifData['GPSLatitude'],
            $exifData['GPSLatitudeRef'] ?? 'N'
        );

        $longitude = $this->convertDMSToDecimal(
            $exifData['GPSLongitude'],
            $exifData['GPSLongitudeRef'] ?? 'E'
        );

        return [
            'latitude' => $latitude,
            'longitude' => $longitude
        ];
    }

    /**
     * Convert GPS DMS (Degrees, Minutes, Seconds) to decimal
     */
    protected function convertDMSToDecimal(array $dms, string $ref): ?float
    {
        if (count($dms) < 3) {
            return null;
        }

        // Extract degrees, minutes, seconds
        $degrees = $this->fractionToFloat($dms[0]);
        $minutes = $this->fractionToFloat($dms[1]);
        $seconds = $this->fractionToFloat($dms[2]);

        $decimal = $degrees + ($minutes / 60) + ($seconds / 3600);

        // Apply negative for South latitude or West longitude
        if (in_array($ref, ['S', 'W'])) {
            $decimal *= -1;
        }

        return round($decimal, 8);
    }

    /**
     * Convert EXIF fraction to float
     */
    protected function fractionToFloat($fraction): float
    {
        if (is_string($fraction) && strpos($fraction, '/') !== false) {
            $parts = explode('/', $fraction);
            return count($parts) === 2 ? (float)$parts[0] / (float)$parts[1] : (float)$fraction;
        }

        return (float)$fraction;
    }

    /**
     * Extract photo taken date from EXIF data
     */
    protected function extractTakenDate(?array $exifData): ?string
    {
        if (!$exifData) {
            return null;
        }

        // Try different EXIF date fields in order of preference
        $dateFields = [
            'DateTimeOriginal',  // When photo was taken
            'DateTime',          // When file was last modified
            'DateTimeDigitized'  // When photo was digitized
        ];

        foreach ($dateFields as $field) {
            if (isset($exifData[$field])) {
                try {
                    $date = \DateTime::createFromFormat('Y:m:d H:i:s', $exifData[$field]);
                    if ($date) {
                        return $date->format('Y-m-d H:i:s');
                    }
                } catch (\Exception $e) {
                    // Try next field
                    continue;
                }
            }
        }

        return null;
    }

    /**
     * Delete image files from storage
     */
    public function deleteImage(Image $image): bool
    {
        try {
            $storage = Storage::disk('s3');

            // Delete original image
            if ($image->storage_path && $storage->exists($image->storage_path)) {
                $storage->delete($image->storage_path);
            }

            // Delete thumbnails
            if ($image->thumbnails) {
                $thumbnails = is_string($image->thumbnails) ?
                    json_decode($image->thumbnails, true) : $image->thumbnails;

                if (is_array($thumbnails)) {
                    foreach ($thumbnails as $thumbnail) {
                        if (isset($thumbnail['path']) && $storage->exists($thumbnail['path'])) {
                            $storage->delete($thumbnail['path']);
                        }
                    }
                }
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to delete image files: ' . $e->getMessage());
            return false;
        }
    }
}
