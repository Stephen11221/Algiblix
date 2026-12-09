<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_slides', function (Blueprint $table) {
            $table->id();
            $table->string('eyebrow', 120);
            $table->string('title');
            $table->string('description', 500)->nullable();
            $table->string('button_text', 80);
            $table->string('button_url', 2048);
            $table->string('image_url', 2048)->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        DB::table('homepage_slides')->insert([
            'eyebrow' => 'YOUR NEXT UPGRADE STARTS HERE',
            'title' => 'A little more brilliant.',
            'description' => 'Meet the tech that makes work flow, music hit different, and everyday feel a little easier.',
            'button_text' => 'Find your tech',
            'button_url' => '#categories',
            'image_url' => 'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?auto=format&fit=crop&w=1200&q=90',
            'sort_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_slides');
    }
};
