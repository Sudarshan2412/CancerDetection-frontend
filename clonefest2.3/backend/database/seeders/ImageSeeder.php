<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ImageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = \App\Models\User::all();
        $tags = \App\Models\Tag::all();
        \App\Models\Image::factory(20)->create()->each(function($image) use ($users, $tags) {
            // Assign a random user as uploader
            $image->uploaded_by = $users->random()->id;
            $image->save();
            // Attach random tags
            $image->tags()->attach($tags->random(rand(1,3))->pluck('id')->toArray());
        });
    }
}
