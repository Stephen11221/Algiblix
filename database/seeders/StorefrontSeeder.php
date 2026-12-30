<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class StorefrontSeeder extends Seeder
{
    public function run(): void
    {
        $image = static fn (string $photo): string => "https://images.unsplash.com/{$photo}?auto=format&fit=crop&w=700&q=85";

        $categories = [
            ['Laptops', 'For work & play', 'photo-1496181133206-80ce9b88a853', 1],
            ['Computers', 'Power up your setup', 'photo-1527443224154-c4a3942d3acf', 2],
            ['Components', 'Upgrade your build', 'photo-1591799264318-7e6ef8ddb7ea', 3],
            ['Peripherals', 'The finishing touches', 'photo-1587829741301-dc798b83add3', 4],
            ['Audio', 'Listen in', 'photo-1505740420928-5e560c06d30e', 5],
            ['Smartphones', 'Everyday, connected', 'photo-1511707171634-5f897ff02aa9', 6],
            ['Wearables', 'Life on the move', 'photo-1523275335684-37898b6baf30', 7],
            ['Power & charging', 'Stay powered up', 'photo-1609091839311-d5365f9ff1c5', 8],
        ];

        foreach ($categories as [$name, $description, $photo, $sortOrder]) {
            Category::query()->updateOrCreate(
                ['name' => $name],
                [
                    'slug' => Str::slug($name),
                    'description' => $description,
                    'image_url' => $image($photo),
                    'is_active' => true,
                    'sort_order' => $sortOrder,
                ],
            );
        }

        $products = [
            ['HP EliteBook 840 G11', 'Intel Core Ultra 5 · 32GB RAM · 512GB SSD', 158000, 168000, 'photo-1496181133206-80ce9b88a853', 'Top pick', 'Laptops', true, false],
            ['MacBook Air M3', '13-inch Liquid Retina · 16GB RAM · 512GB SSD', 150000, 182000, 'photo-1517336714731-489689fd1ca8', 'Popular', 'Laptops', true, false],
            ['Logitech MX Keys S', 'Wireless illuminated keyboard · Graphite', 18000, null, 'photo-1587829741301-dc798b83add3', null, 'Peripherals', true, false],
            ['Redmi Buds 6 Pro', 'Immersive audio · Active noise cancellation', 11160, null, 'photo-1606220945770-b5b6c2c55bf1', 'Just in', 'Audio', true, false],
            ['Xiaomi Watch S1 Pro', 'Premium smartwatch · Silver', 38980, null, 'photo-1523275335684-37898b6baf30', 'New', 'Wearables', false, true],
            ['HP ProBook 440 G10', 'Intel Core i5 · 16GB RAM · 512GB SSD', 125000, 145000, 'photo-1588872657578-7efd1f1555ed', 'Save KSh 20,000', 'Laptops', false, true],
            ['Logitech Brio 4K', 'Ultra HD webcam · Auto light correction', 22000, null, 'photo-1593359677879-a4bb92f829d1', null, 'Peripherals', false, true],
            ['Anker Prime Power Bank', '27,650mAh · 250W fast charging', 25699, null, 'photo-1609091839311-d5365f9ff1c5', 'Best seller', 'Power & charging', false, true],
        ];

        foreach ($products as [$name, $description, $price, $compareAtPrice, $photo, $badge, $categoryName, $featured, $new]) {
            Product::withTrashed()->updateOrCreate(
                ['name' => $name],
                [
                    'category_id' => Category::query()->where('name', $categoryName)->value('id'),
                    'description' => $description,
                    'price' => $price,
                    'compare_at_price' => $compareAtPrice,
                    'image_url' => $image($photo),
                    'badge' => $badge,
                    'stock_quantity' => 12,
                    'is_featured' => $featured,
                    'is_new' => $new,
                    'is_active' => true,
                ],
            );
        }
    }
}
