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
            ['Lenovo ThinkPad X1 Carbon Gen 12', '14-inch business laptop · Intel Core Ultra 7 · 16GB RAM', 240000, 260000, 'photo-1496181133206-80ce9b88a853', null, 'Laptops', false, false],
            ['Dell XPS 13', '13-inch InfinityEdge display · Intel Core Ultra 7 · 16GB RAM', 225000, 245000, 'photo-1517336714731-489689fd1ca8', null, 'Laptops', false, false],
            ['ASUS ROG Zephyrus G14', '14-inch gaming laptop · Ryzen 9 · 32GB RAM · RTX graphics', 285000, 310000, 'photo-1588872657578-7efd1f1555ed', null, 'Laptops', false, false],
            ['Dell OptiPlex 7020 SFF', 'Small form factor desktop · Intel Core i5 · 16GB RAM', 145000, null, 'photo-1527443224154-c4a3942d3acf', null, 'Computers', false, false],
            ['HP OMEN 40L Gaming Desktop', 'Gaming desktop · Intel Core i7 · 32GB RAM', 310000, null, 'photo-1527443224154-c4a3942d3acf', null, 'Computers', false, false],
            ['AMD Ryzen 7 7800X3D Processor', '8-core desktop processor · AM5 socket', 72000, 82000, 'photo-1591799264318-7e6ef8ddb7ea', null, 'Components', false, false],
            ['Samsung 990 PRO 2TB SSD', 'NVMe M.2 solid state drive · PCIe 4.0', 45000, null, 'photo-1591799264318-7e6ef8ddb7ea', null, 'Components', false, false],
            ['Logitech MX Master 3S', 'Wireless ergonomic mouse · 8K DPI · Graphite', 14500, null, 'photo-1587829741301-dc798b83add3', null, 'Peripherals', false, false],
            ['Samsung Galaxy S24', '6.2-inch AMOLED display · 256GB storage', 109000, 125000, 'photo-1511707171634-5f897ff02aa9', null, 'Smartphones', false, false],
            ['Anker 737 Power Bank', '24,000mAh capacity · 140W USB-C fast charging', 25000, null, 'photo-1609091839311-d5365f9ff1c5', null, 'Power & charging', false, false],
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
