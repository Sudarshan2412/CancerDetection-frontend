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
        // Tags table indexes
        DB::statement('CREATE INDEX IF NOT EXISTS tags_name_idx ON tags (name)');
        DB::statement('CREATE INDEX IF NOT EXISTS tags_created_at_idx ON tags (created_at)');

        // Albums table indexes
        DB::statement('CREATE INDEX IF NOT EXISTS albums_title_idx ON albums (title)');
        DB::statement('CREATE INDEX IF NOT EXISTS albums_created_at_idx ON albums (created_at)');

        // Image-Tag junction table indexes
        DB::statement('CREATE INDEX IF NOT EXISTS image_tag_image_idx ON image_tag (image_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS image_tag_tag_idx ON image_tag (tag_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS image_tag_composite_idx ON image_tag (image_id, tag_id)');

        // Album-Image junction table indexes
        DB::statement('CREATE INDEX IF NOT EXISTS album_image_album_idx ON album_image (album_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS album_image_image_idx ON album_image (image_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS album_image_composite_idx ON album_image (album_id, image_id)');

        // Comments table indexes (for search performance when filtering by engagement)
        DB::statement('CREATE INDEX IF NOT EXISTS comments_image_idx ON comments (image_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS comments_user_idx ON comments (user_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS comments_created_at_idx ON comments (created_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS comments_image_date_idx ON comments (image_id, created_at)');

        // Likes table indexes
        DB::statement('CREATE INDEX IF NOT EXISTS likes_image_idx ON likes (image_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS likes_user_idx ON likes (user_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS likes_composite_idx ON likes (image_id, user_id)');

        // Views table indexes
        DB::statement('CREATE INDEX IF NOT EXISTS views_image_idx ON views (image_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS views_user_idx ON views (user_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS views_viewed_at_idx ON views (viewed_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS views_image_date_idx ON views (image_id, viewed_at)');

        // Create trigram indexes for better text search on PostgreSQL
        try {
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS tags_name_trgm_idx ON tags USING GIN (name gin_trgm_ops)');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS albums_title_trgm_idx ON albums USING GIN (title gin_trgm_ops)');
            DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS albums_description_trgm_idx ON albums USING GIN (description gin_trgm_ops)');
        } catch (\Exception $e) {
            // Ignore if trigram extension is not available
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Tags table indexes
        Schema::table('tags', function (Blueprint $table) {
            $table->dropIndex('tags_name_idx');
            $table->dropIndex('tags_created_at_idx');
        });

        // Albums table indexes
        Schema::table('albums', function (Blueprint $table) {
            $table->dropIndex('albums_title_idx');
            $table->dropIndex('albums_created_at_idx');
        });

        // Image-Tag junction table indexes
        Schema::table('image_tag', function (Blueprint $table) {
            $table->dropIndex('image_tag_image_idx');
            $table->dropIndex('image_tag_tag_idx');
            $table->dropIndex('image_tag_composite_idx');
        });

        // Album-Image junction table indexes
        Schema::table('album_image', function (Blueprint $table) {
            $table->dropIndex('album_image_album_idx');
            $table->dropIndex('album_image_image_idx');
            $table->dropIndex('album_image_composite_idx');
        });

        // Comments table indexes
        Schema::table('comments', function (Blueprint $table) {
            $table->dropIndex('comments_image_idx');
            $table->dropIndex('comments_user_idx');
            $table->dropIndex('comments_created_at_idx');
            $table->dropIndex('comments_image_date_idx');
        });

        // Likes table indexes
        Schema::table('likes', function (Blueprint $table) {
            $table->dropIndex('likes_image_idx');
            $table->dropIndex('likes_user_idx');
            $table->dropIndex('likes_composite_idx');
        });

        // Views table indexes
        Schema::table('views', function (Blueprint $table) {
            $table->dropIndex('views_image_idx');
            $table->dropIndex('views_user_idx');
            $table->dropIndex('views_viewed_at_idx');
            $table->dropIndex('views_image_date_idx');
        });

        // Drop PostgreSQL specific indexes
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS tags_name_trgm_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS albums_title_trgm_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS albums_description_trgm_idx');
    }
};
