<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class AlbumSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = \App\Models\User::all();
        $images = \App\Models\Image::all();
        $tags = \App\Models\Tag::all();
        \App\Models\Album::factory(5)->create()->each(function($album) use ($users, $images, $tags) {
            // Attach random images
            $album->images()->attach($images->random(rand(2,5))->pluck('id')->toArray());
            // Attach random tags
            $album->tags()->attach($tags->random(rand(1,3))->pluck('id')->toArray());
        });
    }
}
