<?php

namespace App\Services;

use App\Models\Image;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ImageSearchService
{
    /**
     * Build complex search query for images
     */
    public function buildSearchQuery(Request $request): Builder
    {
        // Temporarily remove 'albums' from eager loading to avoid PostgreSQL cached plan issues
        // TODO: Add albums data separately if needed
        $query = Image::with(['tags', 'uploader']);

        // Apply privacy filters based on user permissions
        $this->applyPrivacyFilters($query, $request->user());

        // Text search across multiple fields
        if ($request->filled('search')) {
            $this->applyTextSearch($query, $request->get('search'));
        }

        // Specific field filters
        $this->applyBasicFilters($query, $request);

        // Date range filters
        $this->applyDateFilters($query, $request);

        // EXIF/Camera filters
        $this->applyExifFilters($query, $request);

        // Relationship filters
        $this->applyRelationshipFilters($query, $request);

        // File type and technical filters
        $this->applyTechnicalFilters($query, $request);

        // Apply sorting
        $this->applySorting($query, $request);

        return $query;
    }

    /**
     * Apply privacy filters based on user role
     */
    protected function applyPrivacyFilters(Builder $query, $user): void
    {
        if ($user && $user->canEdit()) {
            // Editors and admins can see all images
            return;
        } elseif ($user) {
            // Authenticated users can see public images and their own
            $query->where(function($q) use ($user) {
                $q->where('privacy', 'public')
                  ->orWhere('uploaded_by', $user->id);
            });
        } else {
            // Unauthenticated users can only see public images
            $query->where('privacy', 'public');
        }
    }

    /**
     * Apply text search across multiple fields
     */
    protected function applyTextSearch(Builder $query, string $searchTerm): void
    {
        $searchTerm = trim($searchTerm);

        $query->where(function($q) use ($searchTerm) {
            // Search in basic text fields
            $q->where('title', 'ilike', "%{$searchTerm}%")
              ->orWhere('caption', 'ilike', "%{$searchTerm}%")
              ->orWhere('alt_text', 'ilike', "%{$searchTerm}%")
              ->orWhere('attribution', 'ilike', "%{$searchTerm}%");

            // Search in EXIF data (JSON field)
            $q->orWhereRaw("exif::text ilike ?", ["%{$searchTerm}%"]);

            // Search in related tags
            $q->orWhereHas('tags', function($tagQuery) use ($searchTerm) {
                $tagQuery->where('name', 'ilike', "%{$searchTerm}%");
            });

            // Search in related albums
            $q->orWhereHas('albums', function($albumQuery) use ($searchTerm) {
                $albumQuery->where('title', 'ilike', "%{$searchTerm}%")
                          ->orWhere('description', 'ilike', "%{$searchTerm}%");
            });
        });
    }

    /**
     * Apply basic field filters
     */
    protected function applyBasicFilters(Builder $query, Request $request): void
    {
        // Privacy filter
        if ($request->filled('privacy')) {
            $query->where('privacy', $request->get('privacy'));
        }

        // License filter
        if ($request->filled('license')) {
            $query->where('license', $request->get('license'));
        }

        // Uploader filter
        if ($request->filled('uploader_id')) {
            $query->where('uploaded_by', $request->get('uploader_id'));
        }

        // File type filter
        if ($request->filled('mime_type')) {
            $mimeTypes = is_array($request->get('mime_type'))
                ? $request->get('mime_type')
                : [$request->get('mime_type')];
            $query->whereIn('mime_type', $mimeTypes);
        }
    }

    /**
     * Apply date range filters
     */
    protected function applyDateFilters(Builder $query, Request $request): void
    {
        // Upload date range
        if ($request->filled('uploaded_from')) {
            $query->where('uploaded_at', '>=', Carbon::parse($request->get('uploaded_from')));
        }

        if ($request->filled('uploaded_to')) {
            $query->where('uploaded_at', '<=', Carbon::parse($request->get('uploaded_to'))->endOfDay());
        }

        // Photo taken date range (from EXIF)
        if ($request->filled('taken_from')) {
            $query->where('taken_at', '>=', Carbon::parse($request->get('taken_from')));
        }

        if ($request->filled('taken_to')) {
            $query->where('taken_at', '<=', Carbon::parse($request->get('taken_to'))->endOfDay());
        }

        // Date shortcuts
        if ($request->filled('date_range')) {
            $this->applyDateRangeShortcuts($query, $request->get('date_range'));
        }
    }

    /**
     * Apply date range shortcuts (today, this_week, this_month, this_year)
     */
    protected function applyDateRangeShortcuts(Builder $query, string $range): void
    {
        $now = Carbon::now();

        switch ($range) {
            case 'today':
                $query->whereDate('uploaded_at', $now->toDateString());
                break;
            case 'this_week':
                $query->whereBetween('uploaded_at', [$now->startOfWeek(), $now->endOfWeek()]);
                break;
            case 'this_month':
                $query->whereMonth('uploaded_at', $now->month)
                      ->whereYear('uploaded_at', $now->year);
                break;
            case 'this_year':
                $query->whereYear('uploaded_at', $now->year);
                break;
            case 'last_30_days':
                $query->where('uploaded_at', '>=', $now->subDays(30));
                break;
        }
    }

    /**
     * Apply EXIF and camera-related filters
     */
    protected function applyExifFilters(Builder $query, Request $request): void
    {
        // Camera make
        if ($request->filled('camera_make')) {
            $query->whereRaw("exif->>'Make' ilike ?", ["%{$request->get('camera_make')}%"]);
        }

        // Camera model
        if ($request->filled('camera_model')) {
            $query->whereRaw("exif->>'Model' ilike ?", ["%{$request->get('camera_model')}%"]);
        }

        // ISO range
        if ($request->filled('iso_min')) {
            $query->whereRaw("CAST(exif->>'ISOSpeedRatings' AS INTEGER) >= ?", [$request->get('iso_min')]);
        }

        if ($request->filled('iso_max')) {
            $query->whereRaw("CAST(exif->>'ISOSpeedRatings' AS INTEGER) <= ?", [$request->get('iso_max')]);
        }

        // Aperture range (f-stop)
        if ($request->filled('aperture_min')) {
            $query->whereRaw("CAST(exif->>'FNumber' AS DECIMAL) >= ?", [$request->get('aperture_min')]);
        }

        if ($request->filled('aperture_max')) {
            $query->whereRaw("CAST(exif->>'FNumber' AS DECIMAL) <= ?", [$request->get('aperture_max')]);
        }

        // Focal length range
        if ($request->filled('focal_length_min')) {
            $query->whereRaw("CAST(exif->>'FocalLength' AS DECIMAL) >= ?", [$request->get('focal_length_min')]);
        }

        if ($request->filled('focal_length_max')) {
            $query->whereRaw("CAST(exif->>'FocalLength' AS DECIMAL) <= ?", [$request->get('focal_length_max')]);
        }

        // GPS location filter
        if ($request->filled('has_gps')) {
            if ($request->boolean('has_gps')) {
                $query->whereNotNull('latitude')->whereNotNull('longitude');
            } else {
                $query->whereNull('latitude')->whereNull('longitude');
            }
        }
    }

    /**
     * Apply relationship-based filters
     */
    protected function applyRelationshipFilters(Builder $query, Request $request): void
    {
        // Album filters
        if ($request->filled('album_id')) {
            $albumIds = is_array($request->get('album_id'))
                ? $request->get('album_id')
                : [$request->get('album_id')];

            $query->whereHas('albums', function($albumQuery) use ($albumIds) {
                $albumQuery->whereIn('albums.id', $albumIds);
            });
        }

        // Tag filters (can search by tag name or tag ID)
        if ($request->filled('tags')) {
            $tags = is_array($request->get('tags'))
                ? $request->get('tags')
                : explode(',', $request->get('tags'));

            $query->whereHas('tags', function($tagQuery) use ($tags) {
                $tagQuery->where(function($q) use ($tags) {
                    foreach ($tags as $tag) {
                        if (is_numeric($tag)) {
                            $q->orWhere('tags.id', $tag);
                        } else {
                            $q->orWhere('tags.name', 'ilike', "%{$tag}%");
                        }
                    }
                });
            });
        }

        // Images without albums
        if ($request->boolean('no_album')) {
            $query->doesntHave('albums');
        }

        // Images without tags
        if ($request->boolean('no_tags')) {
            $query->doesntHave('tags');
        }
    }

    /**
     * Apply technical/file filters
     */
    protected function applyTechnicalFilters(Builder $query, Request $request): void
    {
        // File size range (in bytes)
        if ($request->filled('size_min')) {
            $query->where('size_bytes', '>=', $request->get('size_min'));
        }

        if ($request->filled('size_max')) {
            $query->where('size_bytes', '<=', $request->get('size_max'));
        }

        // Image dimensions
        if ($request->filled('width_min')) {
            $query->where('width', '>=', $request->get('width_min'));
        }

        if ($request->filled('width_max')) {
            $query->where('width', '<=', $request->get('width_max'));
        }

        if ($request->filled('height_min')) {
            $query->where('height', '>=', $request->get('height_min'));
        }

        if ($request->filled('height_max')) {
            $query->where('height', '<=', $request->get('height_max'));
        }

        // Aspect ratio filters
        if ($request->filled('aspect_ratio')) {
            $this->applyAspectRatioFilter($query, $request->get('aspect_ratio'));
        }
    }

    /**
     * Apply aspect ratio filters
     */
    protected function applyAspectRatioFilter(Builder $query, string $aspectRatio): void
    {
        switch ($aspectRatio) {
            case 'square':
                $query->whereRaw('ABS(width::decimal / height::decimal - 1) < 0.1');
                break;
            case 'landscape':
                $query->whereRaw('width::decimal / height::decimal > 1.2');
                break;
            case 'portrait':
                $query->whereRaw('width::decimal / height::decimal < 0.8');
                break;
            case 'panoramic':
                $query->whereRaw('width::decimal / height::decimal > 2');
                break;
        }
    }

    /**
     * Apply sorting options
     */
    protected function applySorting(Builder $query, Request $request): void
    {
        $sortBy = $request->get('sort_by', 'uploaded_at');
        $sortOrder = $request->get('sort_order', 'desc');

        $allowedSorts = [
            'uploaded_at', 'taken_at', 'title', 'size_bytes',
            'width', 'height', 'view_count', 'like_count',
            'created_at', 'updated_at'
        ];

        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortOrder);
        } else {
            $query->orderBy('uploaded_at', 'desc');
        }

        // Secondary sort for consistency
        if ($sortBy !== 'id') {
            $query->orderBy('id', 'desc');
        }
    }

    /**
     * Get search suggestions based on partial input
     */
    public function getSearchSuggestions(string $term, int $limit = 10): array
    {
        $suggestions = [];

        // Tag suggestions
        $tagSuggestions = DB::table('tags')
            ->where('name', 'ilike', "%{$term}%")
            ->limit($limit)
            ->pluck('name')
            ->map(function($name) {
                return ['type' => 'tag', 'value' => $name];
            });

        // Album suggestions
        $albumSuggestions = DB::table('albums')
            ->where('title', 'ilike', "%{$term}%")
            ->limit($limit)
            ->select('id', 'title')
            ->get()
            ->map(function($album) {
                return ['type' => 'album', 'value' => $album->title, 'id' => $album->id];
            });

        // Camera make suggestions from EXIF
        $cameraSuggestions = DB::table('images')
            ->whereRaw("exif->>'Make' ilike ?", ["%{$term}%"])
            ->limit($limit)
            ->select(DB::raw("DISTINCT exif->>'Make' as make"))
            ->whereNotNull(DB::raw("exif->>'Make'"))
            ->pluck('make')
            ->map(function($make) {
                return ['type' => 'camera_make', 'value' => $make];
            });

        return array_merge(
            $tagSuggestions->toArray(),
            $albumSuggestions->toArray(),
            $cameraSuggestions->toArray()
        );
    }

    /**
     * Get popular search terms
     */
    public function getPopularSearchTerms(int $limit = 10): array
    {
        // This would typically come from a search_logs table
        // For now, return common photography terms
        return [
            'landscape', 'portrait', 'nature', 'architecture',
            'street', 'wildlife', 'macro', 'night', 'sunset', 'urban'
        ];
    }
}
