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
            // Only add columns that don't already exist
            if (!Schema::hasColumn('images', 'optimized_path')) {
                $table->string('optimized_path')->nullable()->after('thumbnails');
            }
            if (!Schema::hasColumn('images', 'optimized_size')) {
                $table->integer('optimized_size')->nullable()->after('optimized_path');
            }
            if (!Schema::hasColumn('images', 'compression_ratio')) {
                $table->decimal('compression_ratio', 5, 2)->nullable()->after('optimized_size');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('images', function (Blueprint $table) {
            $table->dropColumn([
                'optimized_path',
                'optimized_size',
                'compression_ratio'
            ]);
        });
    }
};
