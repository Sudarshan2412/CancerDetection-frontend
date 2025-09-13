<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Image;
use App\Services\ImageUploadService;
use App\Services\ImageSearchService;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImageController extends Controller
{
    use AuthorizesRequests;

    protected ImageUploadService $uploadService;
    protected ImageSearchService $searchService;

    public function __construct(ImageUploadService $uploadService, ImageSearchService $searchService)
    {
        $this->uploadService = $uploadService;
        $this->searchService = $searchService;
    }

    /**
     * Display a listing of images with advanced search capabilities
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Image::class);

        try {
            // Build search query using the search service
            $query = $this->searchService->buildSearchQuery($request);

            // Get pagination parameters
            $perPage = min($request->get('per_page', 20), 100); // Max 100 items per page
            $page = $request->get('page', 1);

            // Execute query with pagination
            $images = $query->paginate($perPage, ['*'], 'page', $page);

            // Add like status and counts efficiently
            $this->addLikeDataToImages($images->getCollection(), $request->user());

            // Add search metadata to response
            $response = $images->toArray();
            $response['search_meta'] = [
                'total_results' => $images->total(),
                'current_page' => $images->currentPage(),
                'per_page' => $images->perPage(),
                'has_filters' => $this->hasSearchFilters($request),
                'applied_filters' => $this->getAppliedFilters($request)
            ];

            return response()->json($response);

        } catch (\Exception $e) {
            Log::error('Search failed: ' . $e->getMessage(), [
                'request_params' => $request->all(),
                'user_id' => $request->user()?->id
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Search failed',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Advanced search endpoint with detailed filtering
     */
    public function search(Request $request)
    {
        $this->authorize('viewAny', Image::class);

        try {
            // Validate search parameters
            $validated = $request->validate([
                'search' => 'nullable|string|max:255',
                'tags' => 'nullable|string|max:500',
                'album_id' => 'nullable|array',
                'album_id.*' => 'integer|exists:albums,id',
                'privacy' => 'nullable|in:public,unlisted,private',
                'license' => 'nullable|string|max:100',
                'camera_make' => 'nullable|string|max:100',
                'camera_model' => 'nullable|string|max:100',
                'uploaded_from' => 'nullable|date',
                'uploaded_to' => 'nullable|date|after_or_equal:uploaded_from',
                'taken_from' => 'nullable|date',
                'taken_to' => 'nullable|date|after_or_equal:taken_from',
                'date_range' => 'nullable|in:today,this_week,this_month,this_year,last_30_days',
                'iso_min' => 'nullable|integer|min:1',
                'iso_max' => 'nullable|integer|gte:iso_min',
                'size_min' => 'nullable|integer|min:1',
                'size_max' => 'nullable|integer|gte:size_min',
                'width_min' => 'nullable|integer|min:1',
                'width_max' => 'nullable|integer|gte:width_min',
                'height_min' => 'nullable|integer|min:1',
                'height_max' => 'nullable|integer|gte:height_min',
                'aspect_ratio' => 'nullable|in:square,landscape,portrait,panoramic',
                'has_gps' => 'nullable|boolean',
                'no_album' => 'nullable|boolean',
                'no_tags' => 'nullable|boolean',
                'sort_by' => 'nullable|in:uploaded_at,taken_at,title,size_bytes,width,height,view_count,like_count',
                'sort_order' => 'nullable|in:asc,desc',
                'per_page' => 'nullable|integer|min:1|max:100'
            ]);

            // Build and execute search query
            $query = $this->searchService->buildSearchQuery($request);
            $perPage = $validated['per_page'] ?? 20;
            $images = $query->paginate($perPage);

            // TODO: Add like data efficiently later
            // $this->addLikeDataToImages($images->getCollection(), $request->user());

            return response()->json([
                'status' => 'success',
                'data' => $images->items(),
                'pagination' => [
                    'current_page' => $images->currentPage(),
                    'last_page' => $images->lastPage(),
                    'per_page' => $images->perPage(),
                    'total' => $images->total(),
                    'has_more_pages' => $images->hasMorePages()
                ],
                'search_info' => [
                    'query' => $validated['search'] ?? null,
                    'filters_applied' => count(array_filter($validated)),
                    'total_results' => $images->total()
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid search parameters',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Advanced search failed: ' . $e->getMessage(), [
                'request_params' => $request->all()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Search failed'
            ], 500);
        }
    }

    /**
     * Get search suggestions for autocomplete
     */
    public function searchSuggestions(Request $request)
    {
        try {
            $term = $request->get('term', '');
            $limit = min($request->get('limit', 10), 20);

            if (strlen($term) < 2) {
                return response()->json([
                    'status' => 'success',
                    'suggestions' => [],
                    'popular_terms' => $this->searchService->getPopularSearchTerms()
                ]);
            }

            $suggestions = $this->searchService->getSearchSuggestions($term, $limit);

            return response()->json([
                'status' => 'success',
                'suggestions' => $suggestions,
                'term' => $term
            ]);

        } catch (\Exception $e) {
            Log::error('Search suggestions failed: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to get suggestions'
            ], 500);
        }
    }

    /**
     * Check if request has search filters applied
     */
    protected function hasSearchFilters(Request $request): bool
    {
        $filterParams = [
            'search', 'tags', 'album_id', 'privacy', 'license',
            'camera_make', 'camera_model', 'uploaded_from', 'uploaded_to',
            'taken_from', 'taken_to', 'date_range', 'iso_min', 'iso_max',
            'size_min', 'size_max', 'has_gps', 'no_album', 'no_tags'
        ];

        foreach ($filterParams as $param) {
            if ($request->filled($param)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get list of applied filters for response metadata
     */
    protected function getAppliedFilters(Request $request): array
    {
        $applied = [];

        if ($request->filled('search')) {
            $applied['search'] = $request->get('search');
        }

        if ($request->filled('tags')) {
            $applied['tags'] = $request->get('tags');
        }

        if ($request->filled('album_id')) {
            $applied['album_id'] = $request->get('album_id');
        }

        if ($request->filled('date_range')) {
            $applied['date_range'] = $request->get('date_range');
        }

        // Add other significant filters
        $otherFilters = ['privacy', 'license', 'camera_make', 'camera_model'];
        foreach ($otherFilters as $filter) {
            if ($request->filled($filter)) {
                $applied[$filter] = $request->get($filter);
            }
        }

        return $applied;
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('create', Image::class);

        $validated = $request->validate([
            'filename' => 'required|string|max:255',
            'storage_path' => 'required|string|max:255',
            'mime_type' => 'required|string|max:64',
            'privacy' => ['required', Rule::in(['public','unlisted','private'])],
        ]);

        // Set the uploaded_by to the authenticated user
        $validated['uploaded_by'] = $request->user()->id;

        $image = Image::create($validated + $request->only([
            'title','caption','alt_text','width','height','size_bytes','exif','license','attribution','uploaded_at','generation_meta'
        ]));
        return response()->json($image, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $image = Image::with(['albums','tags','comments','likes','views','uploader'])->findOrFail($id);
        $this->authorize('view', $image);

        // TODO: Add like data efficiently later
        // $this->addLikeDataToImages(collect([$image]), request()->user());

        return response()->json($image);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $image = Image::findOrFail($id);
        $this->authorize('update', $image);

        $validated = $request->validate([
            'filename' => 'sometimes|string|max:255',
            'storage_path' => 'sometimes|string|max:255',
            'mime_type' => 'sometimes|string|max:64',
            'privacy' => ['sometimes', Rule::in(['public','unlisted','private'])],
        ]);

        // Don't allow changing uploaded_by unless admin
        if (!$request->user()->isAdmin()) {
            unset($validated['uploaded_by']);
        }

        $image->update($validated + $request->only([
            'title','caption','alt_text','width','height','size_bytes','exif','license','attribution','uploaded_at','generation_meta'
        ]));
        return response()->json($image);
    }

    /**
     * Upload single or multiple image files
     */
    public function upload(Request $request)
    {
        $this->authorize('create', Image::class);

        try {
            $validated = $request->validate([
                'files' => 'required|array|min:1|max:10',
                'files.*' => 'required|file|mimes:jpeg,jpg,png,gif,webp|max:10240', // 10MB max
                'album_id' => 'nullable|exists:albums,id',
                'privacy' => ['nullable', Rule::in(['public','unlisted','private'])],
                'tags' => 'nullable|string', // Comma-separated tags
                'license' => 'nullable|string|max:100',
                'attribution' => 'nullable|string|max:500',
            ]);

            $results = [];
            $errors = [];

            foreach ($validated['files'] as $index => $file) {
                try {
                    Log::info("Starting upload for file: " . $file->getClientOriginalName());

                    // Prepare metadata for upload
                    $metadata = [
                        'album_id' => $validated['album_id'] ?? null,
                        'privacy' => $validated['privacy'] ?? 'public',
                        'tags' => $validated['tags'] ?? null,
                        'license' => $validated['license'] ?? null,
                        'attribution' => $validated['attribution'] ?? null,
                    ];

                    Log::info("Metadata prepared for upload", $metadata);

                    // Upload file and create image record
                    $image = $this->uploadService->uploadImage(
                        $file,
                        $metadata,
                        $request->user()->id
                    );

                    Log::info("Image created with ID: " . $image->id);

                    // Add to album if specified
                    if (isset($validated['album_id'])) {
                        Log::info("Attaching image to album: " . $validated['album_id']);
                        $image->albums()->attach($validated['album_id']);
                        Log::info("Album attachment completed");
                    }

                    // Add tags if specified
                    if (isset($validated['tags'])) {
                        Log::info("Processing tags: " . $validated['tags']);
                        $tagNames = array_map('trim', explode(',', $validated['tags']));
                        $this->uploadService->attachTags($image, $tagNames);
                        Log::info("Tags attachment completed");
                    }

                    Log::info("Upload processing completed, preparing response");

                    $results[] = [
                        'success' => true,
                        'image' => $image,
                        'filename' => $file->getClientOriginalName()
                    ];

                    Log::info("Upload completed successfully for: " . $file->getClientOriginalName());

                } catch (\Exception $e) {
                    Log::error('Failed to process upload for file ' . $file->getClientOriginalName() . ': ' . $e->getMessage());
                    $errors[] = [
                        'file_index' => $index,
                        'filename' => $file->getClientOriginalName(),
                        'error' => 'Processing failed: ' . $e->getMessage()
                    ];
                }
            }

            if (empty($results) && !empty($errors)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'All uploads failed',
                    'errors' => $errors
                ], 422);
            }

            return response()->json([
                'status' => 'success',
                'message' => count($results) . ' file(s) uploaded successfully',
                'images' => array_map(function($result) {
                    return $result['image'];
                }, $results),
                'errors' => $errors
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Upload failed: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Upload failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get upload progress (for future WebSocket implementation)
     */
    public function uploadProgress(Request $request, string $uploadId)
    {
        // This would be implemented with Redis/WebSocket for real-time progress
        // For now, return a simple response
        return response()->json([
            'status' => 'success',
            'upload_id' => $uploadId,
            'progress' => 100,
            'message' => 'Upload completed'
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $image = Image::findOrFail($id);
        $this->authorize('delete', $image);

        try {
            // Delete files from S3
            $this->uploadService->deleteImage($image);

            // Delete database record
            $image->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Image deleted successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to delete image: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete image'
            ], 500);
        }
    }

    /**
     * Generate and serve optimized thumbnail
     */
    public function thumbnail(Request $request, Image $image, string $size)
    {
        try {
            // Define allowed sizes
            $sizes = [
                'small' => [150, 150],
                'medium' => [400, 400],
                'large' => [800, 800]
            ];

            if (!isset($sizes[$size])) {
                return response()->json(['error' => 'Invalid size'], 400);
            }

            [$width, $height] = $sizes[$size];

            // Check if image is accessible
            $this->authorize('view', $image);

            // Get image from storage
            $disk = Storage::disk('s3');
            if (!$disk->exists($image->storage_path)) {
                return response()->json(['error' => 'Image not found'], 404);
            }

            // Create cache key
            $cacheKey = "thumbnail_{$image->id}_{$size}_{$width}x{$height}";

            // Check if cached version exists
            $cachedPath = "cache/thumbnails/{$cacheKey}.jpg";

            if ($disk->exists($cachedPath)) {
                // Return cached version
                $cachedContent = $disk->get($cachedPath);
                return response($cachedContent)
                    ->header('Content-Type', 'image/jpeg')
                    ->header('Cache-Control', 'public, max-age=31536000') // 1 year
                    ->header('ETag', md5($cachedContent));
            }

            // Generate thumbnail
            $imageContent = $disk->get($image->storage_path);

            $manager = new \Intervention\Image\ImageManager(
                new \Intervention\Image\Drivers\Gd\Driver()
            );

            $img = $manager->read($imageContent);
            $img->cover($width, $height);

            // Convert to JPEG with 85% quality for better compression
            $thumbnail = $img->toJpeg(85);

            // Cache the thumbnail
            $disk->put($cachedPath, $thumbnail);

            return response($thumbnail)
                ->header('Content-Type', 'image/jpeg')
                ->header('Cache-Control', 'public, max-age=31536000') // 1 year
                ->header('ETag', md5($thumbnail));

        } catch (\Exception $e) {
            Log::error('Thumbnail generation failed: ' . $e->getMessage(), [
                'image_id' => $image->id,
                'size' => $size,
                'error' => $e->getMessage()
            ]);

            // Fallback to original image
            $disk = Storage::disk('s3');
            $originalContent = $disk->get($image->storage_path);

            return response($originalContent)
                ->header('Content-Type', $image->mime_type)
                ->header('Cache-Control', 'public, max-age=3600'); // 1 hour for fallback
        }
    }

    /**
     * Add like data to images collection efficiently with single query
     */
    protected function addLikeDataToImages($images, $user = null)
    {
        if ($images->isEmpty()) {
            return;
        }

        $imageIds = $images->pluck('id')->toArray();

        // Get like counts for all images in single query
        $likeCounts = DB::table('likes')
            ->select('image_id', DB::raw('COUNT(*) as likes_count'))
            ->whereIn('image_id', $imageIds)
            ->groupBy('image_id')
            ->pluck('likes_count', 'image_id');

        // Get user's likes if authenticated
        $userLikes = [];
        if ($user) {
            $userLikes = DB::table('likes')
                ->whereIn('image_id', $imageIds)
                ->where('user_id', $user->id)
                ->pluck('image_id')
                ->toArray();
            $userLikes = array_flip($userLikes);
        }

        // Add data to each image
        foreach ($images as $image) {
            $image->likes_count = $likeCounts->get($image->id, 0);
            $image->is_liked_by_user = isset($userLikes[$image->id]);
        }
    }
}
