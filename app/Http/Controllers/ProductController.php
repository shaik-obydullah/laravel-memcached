<?php

namespace App\Http\Controllers;

use App\Services\ProductCatalog;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function __construct(private readonly ProductCatalog $catalog)
    {
    }

    public function featured(): JsonResponse
    {
        return response()->json($this->catalog->featured());
    }

    public function show(int $id): JsonResponse
    {
        $product = $this->catalog->find($id);

        abort_if($product === null, 404);

        return response()->json($product);
    }
}
