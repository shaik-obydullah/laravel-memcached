<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            ['name' => 'Mechanical Keyboard', 'sku' => 'KB-001', 'price' => 129.00, 'popularity' => 98, 'is_featured' => true],
            ['name' => 'Noise Cancelling Headphones', 'sku' => 'HP-001', 'price' => 249.00, 'popularity' => 95, 'is_featured' => true],
            ['name' => '27-inch 4K Monitor', 'sku' => 'MN-001', 'price' => 399.00, 'popularity' => 91, 'is_featured' => true],
            ['name' => 'USB-C Hub', 'sku' => 'HB-001', 'price' => 59.00, 'popularity' => 88, 'is_featured' => true],
            ['name' => 'Ergonomic Mouse', 'sku' => 'MS-001', 'price' => 79.00, 'popularity' => 84, 'is_featured' => true],
            ['name' => 'Laptop Stand', 'sku' => 'LS-001', 'price' => 45.00, 'popularity' => 80, 'is_featured' => false],
            ['name' => 'Webcam 1080p', 'sku' => 'WC-001', 'price' => 89.00, 'popularity' => 76, 'is_featured' => false],
            ['name' => 'Desk Mat', 'sku' => 'DM-001', 'price' => 29.00, 'popularity' => 72, 'is_featured' => false],
            ['name' => 'Portable SSD 1TB', 'sku' => 'SS-001', 'price' => 119.00, 'popularity' => 69, 'is_featured' => true],
            ['name' => 'Smart Plug', 'sku' => 'SP-001', 'price' => 25.00, 'popularity' => 64, 'is_featured' => false],
            ['name' => 'Bluetooth Speaker', 'sku' => 'BS-001', 'price' => 99.00, 'popularity' => 61, 'is_featured' => false],
            ['name' => 'USB Microphone', 'sku' => 'MC-001', 'price' => 109.00, 'popularity' => 57, 'is_featured' => true],
        ];

        foreach ($products as $product) {
            Product::firstOrCreate(['sku' => $product['sku']], $product);
        }
    }
}
