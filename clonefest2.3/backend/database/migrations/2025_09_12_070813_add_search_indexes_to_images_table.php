<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Use raw SQL to create indexes with IF NOT EXISTS
        DB::statement('CREATE INDEX IF NOT EXISTS images_text_search_idx ON images (title, caption)');
        DB::statement('CREATE INDEX IF NOT EXISTS images_privacy_idx ON images (privacy)');
        DB::statement('CREATE INDEX IF NOT EXISTS images_uploader_idx ON images (uploaded_by)');
        DB::statement('CREATE INDEX IF NOT EXISTS images_mime_type_idx ON images (mime_type)');
        DB::statement('CREATE INDEX IF NOT EXISTS images_license_idx ON images (license)');

        // Date indexes for filtering
        DB::statement('CREATE INDEX IF NOT EXISTS images_uploaded_at_idx ON images (uploaded_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS images_taken_at_idx ON images (taken_at)');

        // Technical specs indexes
        DB::statement('CREATE INDEX IF NOT EXISTS images_size_bytes_idx ON images (size_bytes)');
        DB::statement('CREATE INDEX IF NOT EXISTS images_dimensions_idx ON images (width, height)');

        // GPS location indexes
        DB::statement('CREATE INDEX IF NOT EXISTS images_location_idx ON images (latitude, longitude)');

        // Composite indexes for common queries
        DB::statement('CREATE INDEX IF NOT EXISTS images_privacy_date_idx ON images (privacy, uploaded_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS images_user_date_idx ON images (uploaded_by, uploaded_at)');

        // Create GIN index for EXIF JSON data (PostgreSQL specific)
        try {
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS images_exif_gin_idx ON images USING GIN (exif)');
        } catch (\Exception $e) {
            // Skip JSON index if GIN is not available
            \Log::info('Skipping EXIF GIN index: ' . $e->getMessage());
        }

        // Create full-text search indexes for better text searching (PostgreSQL specific)
        try {
            // Only create if pg_trgm extension is available
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS images_title_trgm_idx ON images USING GIN (title gin_trgm_ops)');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS images_caption_trgm_idx ON images USING GIN (caption gin_trgm_ops)');
        } catch (\Exception $e) {
            // Ignore if trigram extension is not available
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('images', function (Blueprint $table) {
            // Drop indexes
            $table->dropIndex('images_text_search_idx');
            $table->dropIndex('images_privacy_idx');
            $table->dropIndex('images_uploader_idx');
            $table->dropIndex('images_mime_type_idx');
            $table->dropIndex('images_license_idx');
            $table->dropIndex('images_uploaded_at_idx');
            $table->dropIndex('images_taken_at_idx');
            $table->dropIndex('images_size_bytes_idx');
            $table->dropIndex('images_dimensions_idx');
            $table->dropIndex('images_location_idx');
            $table->dropIndex('images_privacy_date_idx');
            $table->dropIndex('images_user_date_idx');
        });

        // Drop PostgreSQL specific indexes
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS images_exif_gin_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS images_title_trgm_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS images_caption_trgm_idx');
    }
};
