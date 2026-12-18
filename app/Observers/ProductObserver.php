<?php

namespace App\Observers;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;

class ProductObserver
{
    public function saved(Product $product): void
    {
        $this->forget($product);
    }

    public function deleted(Product $product): void
    {
        $this->forget($product);
    }

    /**
     * Forget the entries this product can affect.
     */
    private function forget(Product $product): void
    {
        Cache::tags(['products'])->forget("catalog:product:{$product->id}");
        Cache::tags(['products'])->forget('catalog:featured');

        // If you have many derived keys (search pages, category listings, ...)
        // it is safer to invalidate the whole tag instead:
        //
        // Cache::tags(['products'])->flush();
    }
}
