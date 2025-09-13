<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('images', function (Blueprint $table) {
            // Add taken_at timestamp for when photo was actually taken (from EXIF)
            $table->timestamp('taken_at')->nullable()->after('uploaded_at');

            // Add GPS coordinates (extracted from EXIF)
            $table->decimal('latitude', 10, 8)->nullable()->after('generation_meta');
            $table->decimal('longitude', 11, 8)->nullable()->after('latitude');

            // Add view and like counters for sorting
            $table->integer('view_count')->default(0)->after('longitude');
            $table->integer('like_count')->default(0)->after('view_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('images', function (Blueprint $table) {
            $table->dropColumn(['taken_at', 'latitude', 'longitude', 'view_count', 'like_count']);
        });
    }
};
