<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('homepage_slides')->insert([
            'eyebrow' => 'GOOD TECH FOR EVERY DAY',
            'title' => 'Make room for more brilliant.',
            'description' => 'From focused workdays to the little things you love, find tech that fits your life.',
            'button_text' => 'Explore the collection',
            'button_url' => '#featured',
            'image_url' => 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=1200&q=90',
            'sort_order' => 2,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('homepage_slides')->where('title', 'Make room for more brilliant.')->delete();
    }
};
